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

namespace WPPack\Component\Database\Bridge\Sqlite;

use WPPack\Component\Database\Exception\DriverException;
use WPPack\Component\Database\Translator\DriverInstruction;
use WPPack\Component\Database\Translator\StatementSplitter;

/**
 * Changes the definition of a column, for which SQLite has no statement: the
 * table is made again with its rows, indexes and triggers. Nothing is done
 * when the definition stays the same, as dbDelta() sends columns that only
 * look different to it.
 *
 * It is a value that the translator writes into a statement and the driver
 * carries out, as the definition is known only when the statements before it
 * have run.
 *
 * @internal
 *
 * @see https://www.sqlite.org/lang_altertable.html#otheralter
 */
final readonly class SqliteColumnChange
{
    private const KEY = '/\bPRIMARY\s+KEY\b/i';

    private const DEFAULT = "/\\s+DEFAULT\\s+(?:'(?:[^']|'')*'|\\((?:[^()]++|\\((?:[^()]++)*\\))*\\)|[^\\s,()]+)/i";

    /**
     * @param string|null $definition the whole new definition, or null to change only the default
     * @param string|null $default    the new default when $definition is null, or null for none
     * @param string|null $from       the name that the column has until now, when it changes too
     * @param string|null $fill       what the rows get that have NULL in a column that becomes NOT NULL
     */
    public function __construct(
        private string $table,
        private string $column,
        private ?string $definition = null,
        private ?string $default = null,
        private ?string $fill = null,
        private ?string $from = null,
    ) {}

    public function toStatement(): string
    {
        return DriverInstruction::encode('column', get_object_vars($this));
    }

    public static function fromStatement(string $sql): ?self
    {
        $arguments = DriverInstruction::decode('column', $sql);

        return $arguments !== null ? new self(...$arguments) : null;
    }

    public function apply(\PDO $pdo, bool $inTransaction): void
    {
        if ($this->from === null) {
            $this->change($pdo, $inTransaction);

            return;
        }

        $rename = fn(string $from, string $to): string => \sprintf('ALTER TABLE %s RENAME COLUMN %s TO %s', ...array_map(SqliteTableDefinition::quote(...), [$this->table, $from, $to]));
        $pdo->exec($rename($this->from, $this->column));
        try {
            $this->change($pdo, $inTransaction);
        } catch (\Throwable $e) {
            $pdo->exec($rename($this->column, $this->from));

            throw $e;
        }
    }

    private function change(\PDO $pdo, bool $inTransaction): void
    {
        $table = SqliteTableDefinition::of($pdo, $this->table);
        $position = null;
        foreach ($table->definitions as $i => $definition) {
            if (strcasecmp((string) SqliteTableDefinition::columnOf($definition), $this->column) === 0) {
                $position = $i;
            }
        }
        if ($position === null) {
            throw new DriverException(\sprintf('no such column: %s.%s', $this->table, $this->column));
        }

        $definitions = $table->definitions;
        $current = $definitions[$position];
        // The key keeps its definition: it is the row ID
        if (preg_match(self::KEY, (string) preg_replace("/'(?:[^']|'')*'/", '', $current)) === 1) {
            return;
        }

        $new = $this->definition ?? preg_replace(self::DEFAULT, '', $current, 1) . ($this->default !== null ? ' DEFAULT ' . $this->default : '');
        if (preg_match(self::KEY, $new) === 1) {
            // AUTO_INCREMENT makes the column the row ID, which has the key within it
            $others = array_filter($definitions, static fn(string $definition): bool => preg_match('/^(?:CONSTRAINT\s+\S+\s+)?PRIMARY\s+KEY\b/i', $definition) !== 1);
            if (\count($others) === \count($definitions)) {
                throw new DriverException('Incorrect table definition; there can be only one auto column and it must be defined as a key');
            }
            // Another key stays as a unique one, as in CREATE TABLE
            $key = preg_match('/\((.+)\)/s', implode('', array_diff_key($definitions, $others)), $m) === 1 ? StatementSplitter::list($m[1]) : [];
            $key = array_map(SqliteTableDefinition::unquote(...), $key);
            $definitions = $others;
        }
        $definitions[$position] = $new;
        $table->definitions = array_values($definitions);

        $table->save($inTransaction, $this->fill !== null ? [strtolower($this->column) => $this->fill] : []);
        if (($key ?? []) !== [] && $key !== [$this->column]) {
            $quote = SqliteTableDefinition::quote(...);
            $pdo->exec(\sprintf('CREATE UNIQUE INDEX %s ON %s (%s)', $quote($table->table . '__primary_' . implode('_', $key)), $quote($table->table), implode(', ', array_map($quote, $key))));
        }
    }
}
