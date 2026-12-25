<?php

/*
 * This file is part of the WPPack package.
 *
 * (c) Tsuyoshi Tsurushima
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

declare(strict_types=1);

namespace WPPack\Component\Database\Bridge\AuroraDSQL;

use WPPack\Component\Database\Exception\DriverException;
use WPPack\Component\Database\Translator\DriverInstruction;

/**
 * Changes the type of a column, for which Aurora DSQL has no statement: the
 * values move to a new column that takes the place of the old one.
 *
 * The translator writes it into a statement and the driver carries it out, as
 * the indexes to make again are known only when the statements before it have
 * run. The new column is the last of the table and takes NULL, as DSQL cannot
 * add NOT NULL.
 *
 * @internal
 */
final readonly class ColumnTypeChange
{
    private const NEW_COLUMN = '_wppack_new_column';

    private const OLD_COLUMN = '_wppack_old_column';

    private const MAX_COPIES = 5;

    /**
     * @param string       $type    the new type
     * @param string       $value   the value of the column as the new type, as an expression
     * @param list<string> $key     the columns of the primary key, empty for a table without one
     * @param string|null  $default the new default, as an expression
     * @param string|null  $fill    what takes the place of NULL, when the new definition is NOT NULL
     */
    public function __construct(
        private string $table,
        private string $column,
        private string $type,
        private string $value,
        private array $key,
        private ?string $default = null,
        private ?string $fill = null,
    ) {}

    public function toStatement(): string
    {
        return DriverInstruction::encode('type', get_object_vars($this));
    }

    public static function fromStatement(string $sql): ?self
    {
        $arguments = DriverInstruction::decode('type', $sql);

        return $arguments !== null ? new self(...$arguments) : null;
    }

    /**
     * @param \Closure(string): int $inBatches runs an UPDATE, with %d for the number of rows, until it finds none
     */
    public function apply(AuroraDSQLDriver $driver, \Closure $inBatches): void
    {
        $table = self::quote($this->table);
        $column = self::quote($this->column);
        $new = self::quote(self::NEW_COLUMN);
        $old = self::quote(self::OLD_COLUMN);
        $alter = 'ALTER TABLE ' . $table . ' ';

        $this->assertNotInterrupted($driver);
        $this->assertNoConstraints($driver);
        $indexes = $this->indexes($driver);
        $triggers = $this->updateTriggers($driver);

        // A value that does not convert is found before anything has changed
        $driver->executeQuery(\sprintf('SELECT COUNT(%s) FROM %s', $this->value, $table));
        $value = $this->fill !== null ? \sprintf('COALESCE(%s, %s)', $this->value, $this->fill) : $this->value;

        // Rows that others have written since are found as well
        $changed = \sprintf('%s::text IS DISTINCT FROM (%s)::text', $new, $value);
        $update = \sprintf('UPDATE %s SET %s = %s WHERE ', $table, $new, $value);
        $key = implode(', ', array_map(self::quote(...), $this->key));
        $copy = $key === ''
            ? static fn(): int => $driver->executeStatement($update . $changed)
            : static fn(): int => $inBatches(str_replace('%', '%%', \sprintf('%s(%2$s) IN (SELECT %2$s FROM %3$s WHERE %4$s LIMIT ', $update, $key, $table, $changed)) . '%d)');

        $disabled = [];
        $isRenamed = false;
        try {
            $driver->executeStatement($alter . 'DROP COLUMN IF EXISTS ' . $new);
            $driver->executeStatement($alter . 'DROP COLUMN IF EXISTS ' . $old);
            $driver->executeStatement($alter . 'ADD COLUMN ' . $new . ' ' . $this->type
                . ($this->default !== null ? ', ALTER COLUMN ' . $new . ' SET DEFAULT ' . $this->default : ''));

            foreach ($triggers as $trigger) {
                $driver->executeStatement($alter . 'DISABLE TRIGGER ' . self::quote($trigger));
                $disabled[] = $trigger;
            }

            // Until no other session has changed a row
            for ($i = 0; $copy() > 0; ++$i) {
                if ($i === self::MAX_COPIES) {
                    throw new DriverException(\sprintf('The type of "%s"."%s" was not changed: other sessions kept writing to the table.', $this->table, $this->column));
                }
            }

            // The old column is dropped last, so that the values are there at any time
            $driver->executeStatement(\sprintf('%sRENAME COLUMN %s TO %s', $alter, $column, $old));
            $isRenamed = true;
            $driver->executeStatement(\sprintf('%sRENAME COLUMN %s TO %s', $alter, $new, $column));
        } catch (\Throwable $e) {
            if ($isRenamed) {
                $driver->executeStatement(\sprintf('%sRENAME COLUMN %s TO %s', $alter, $old, $column));
            }
            $this->enable($driver, $disabled);
            $driver->executeStatement($alter . 'DROP COLUMN IF EXISTS ' . $new);

            throw $e;
        }

        $driver->executeStatement($alter . 'DROP COLUMN ' . $old);
        $this->enable($driver, $disabled);

        foreach ($indexes as $index) {
            $driver->executeStatement($index);
        }
    }

    /**
     * A change that was interrupted leaves its new column, or else the old one
     * with the values already in the new one: both can go. Both are there only
     * when it was interrupted between the renames, and then the old one may be
     * the only one with the values.
     */
    private function assertNotInterrupted(AuroraDSQLDriver $driver): void
    {
        $left = $driver->executeQuery(
            'SELECT COUNT(*) FROM pg_attribute a JOIN pg_class t ON t.oid = a.attrelid '
            . 'WHERE t.relname = ? AND pg_table_is_visible(t.oid) AND NOT a.attisdropped AND a.attname IN (?, ?)',
            [$this->table, self::NEW_COLUMN, self::OLD_COLUMN],
        )->fetchOne();

        if ((int) $left === 2) {
            throw new DriverException(\sprintf(
                'The type of "%s"."%s" was not changed: an earlier change was interrupted, and "%s" holds the values of the column it was for. Rename or drop it first.',
                $this->table,
                $this->column,
                self::OLD_COLUMN,
            ));
        }
    }

    /**
     * @param list<string> $triggers
     */
    private function enable(AuroraDSQLDriver $driver, array $triggers): void
    {
        foreach ($triggers as $trigger) {
            $driver->executeStatement(\sprintf('ALTER TABLE %s ENABLE TRIGGER %s', self::quote($this->table), self::quote($trigger)));
        }
    }

    /**
     * They would go along with the old column.
     */
    private function assertNoConstraints(AuroraDSQLDriver $driver): void
    {
        $name = $driver->executeQuery(
            'SELECT o.conname::text FROM pg_constraint o JOIN pg_attribute a ON a.attname = ? '
            . 'AND ((a.attrelid = o.conrelid AND a.attnum = ANY(o.conkey)) OR (a.attrelid = o.confrelid AND a.attnum = ANY(o.confkey))) '
            . "JOIN pg_class t ON t.oid = a.attrelid WHERE t.relname = ? AND pg_table_is_visible(t.oid) AND o.contype IN ('c', 'f') LIMIT 1",
            [$this->column, $this->table],
        )->fetchOne();

        if (\is_string($name)) {
            throw new DriverException(\sprintf('The type of "%s"."%s" cannot be changed on Aurora DSQL while the constraint "%s" uses the column.', $this->table, $this->column, $name));
        }
    }

    /**
     * @return list<string> the statements that make the indexes of the column
     */
    private function indexes(AuroraDSQLDriver $driver): array
    {
        $rows = $driver->executeQuery(
            'SELECT pg_get_indexdef(i.indexrelid) AS definition FROM pg_index i JOIN pg_class t ON t.oid = i.indrelid '
            . 'JOIN pg_attribute a ON a.attrelid = t.oid AND (a.attnum = ANY(i.indkey) '
            // One of an expression, such as the start of a text
            . "OR EXISTS (SELECT 1 FROM pg_depend d WHERE d.classid = 'pg_class'::regclass AND d.objid = i.indexrelid AND d.refobjid = t.oid AND d.refobjsubid = a.attnum)) "
            . 'WHERE t.relname = ? AND pg_table_is_visible(t.oid) AND a.attname = ? AND NOT i.indisprimary ORDER BY i.indexrelid',
            [$this->table, $this->column],
        )->fetchAllAssociative();

        return array_map(
            static fn(array $row): string => (string) preg_replace('/^(CREATE (?:UNIQUE )?INDEX) (.+?) USING \w+ /', '$1 ASYNC $2 ', (string) $row['definition']),
            $rows,
        );
    }

    /**
     * The triggers of ON UPDATE CURRENT_TIMESTAMP, for which copying the
     * values would be a change of the row.
     *
     * @return list<string>
     */
    private function updateTriggers(AuroraDSQLDriver $driver): array
    {
        return array_map(static fn(array $row): string => (string) $row['name'], $driver->executeQuery(
            'SELECT g.tgname::text AS name FROM pg_trigger g JOIN pg_class t ON t.oid = g.tgrelid '
            . "WHERE t.relname = ? AND pg_table_is_visible(t.oid) AND NOT g.tgisinternal AND starts_with(g.tgname::text, '_wppack_')",
            [$this->table],
        )->fetchAllAssociative());
    }

    private static function quote(string $identifier): string
    {
        return '"' . str_replace('"', '""', $identifier) . '"';
    }
}
