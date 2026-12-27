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

namespace WPPack\Component\Database\Bridge\PostgreSQL\Translator;

use Psr\Log\LoggerInterface;
use WPPack\Component\Database\Driver\DriverInterface;

/**
 * Reads the columns and unique keys that a translation depends on.
 *
 * Tables are found as an unqualified name in a query is: along search_path,
 * temporary tables first. The queries return no rows for a table that does
 * not exist, rather than fail and with it abort the transaction.
 *
 * @internal
 *
 * @phpstan-type Column array{type: string, default: ?string, notNull: bool, identity: bool, serial: bool, generated: bool}
 * @phpstan-type Key array{primary: bool, columns: list<string>, targets: list<string>}
 */
final class TableInspector
{
    /**
     * The table that a name means. The condition on pg_class.relname reads all
     * of pg_attribute on Aurora DSQL, which takes 25 ms for each table.
     */
    private const TABLE = 'to_regclass(quote_ident(?))';

    /** @var array<string, array<string, Column>> */
    private array $columns = [];

    /** @var array<string, array<string, Key>> */
    private array $uniqueKeys = [];

    public function __construct(
        private readonly ?DriverInterface $driver = null,
        private readonly ?LoggerInterface $logger = null,
        /** The condition for the unique indexes "i" that ON CONFLICT can use. */
        private readonly string $usableIndex = 'i.indisvalid',
    ) {}

    public function isAvailable(): bool
    {
        return $this->driver !== null;
    }

    public function forget(?string $table = null): void
    {
        if ($table === null) {
            $this->columns = $this->uniqueKeys = [];

            return;
        }

        unset($this->columns[$table], $this->uniqueKeys[$table]);
    }

    /**
     * @return array<string, Column> by name, in the order of the table; empty when it is not known
     */
    public function columns(string $table): array
    {
        if (isset($this->columns[$table])) {
            return $this->columns[$table];
        }

        $columns = [];
        foreach ($this->rows(
            'SELECT a.attname::text AS name, format_type(a.atttypid, a.atttypmod) AS type, pg_get_expr(d.adbin, d.adrelid) AS "default", '
            . 'a.attnotnull::int AS not_null, (a.attidentity <> \'\')::int AS identity, (a.attgenerated <> \'\')::int AS generated '
            . 'FROM pg_attribute a JOIN pg_class t ON t.oid = a.attrelid '
            . 'LEFT JOIN pg_attrdef d ON d.adrelid = a.attrelid AND d.adnum = a.attnum '
            . 'WHERE t.oid = ' . self::TABLE . ' AND a.attnum > 0 AND NOT a.attisdropped ORDER BY a.attnum',
            $table,
        ) as $row) {
            $default = $row['default'] === null ? null : (string) $row['default'];
            $columns[(string) $row['name']] = [
                'type' => (string) $row['type'],
                'default' => $default,
                'notNull' => (bool) (int) $row['not_null'],
                'identity' => (bool) (int) $row['identity'],
                'serial' => str_starts_with((string) $default, 'nextval('),
                'generated' => (bool) (int) $row['generated'],
            ];
        }

        // Not kept when empty: the table may be created later on.
        return $columns === [] ? [] : $this->columns[$table] = $columns;
    }

    /**
     * What MySQL stores in the columns that an INSERT leaves out although they
     * are NOT NULL and have no default. It only refuses in strict mode, which
     * WordPress turns off.
     *
     * @param list<string> $names the columns that are given
     *
     * @return array<string, string> literals by column
     */
    public function implicitValues(string $table, array $names): array
    {
        $values = [];
        $names = array_map('strtolower', $names);
        foreach ($this->columns($table) as $name => $column) {
            if (!$column['notNull'] || $column['default'] !== null || $column['identity'] || $column['generated'] || \in_array(strtolower($name), $names, true)) {
                continue;
            }

            $value = self::zeroOf($column['type']);
            if ($value !== null) {
                $values[$name] = $value;
            }
        }

        return $values;
    }

    /**
     * What stands for NULL in a NOT NULL column of a type.
     */
    public static function zeroOf(string $type): ?string
    {
        return match ((string) preg_replace('/\(.*?\)/', '', $type)) {
            'smallint', 'integer', 'bigint', 'numeric', 'real', 'double precision' => '0',
            'text', 'character varying', 'character', 'bytea' => "''",
            'timestamp without time zone', 'timestamp with time zone' => "'0001-01-01 00:00:00'",
            'date' => "'0001-01-01'",
            'time without time zone' => "'00:00:00'",
            'jsonb' => "'null'",
            'boolean' => "'0'",
            default => null,
        };
    }

    public function autoIncrementColumn(string $table): ?string
    {
        foreach ($this->columns($table) as $name => $column) {
            if ($column['identity'] || $column['serial']) {
                return $name;
            }
        }

        return null;
    }

    /**
     * Unique keys, the primary key last. One may be on the hexadecimal form or
     * the start of a column, where the column itself cannot be a key.
     *
     * @return array<string, Key>
     */
    public function uniqueKeys(string $table): array
    {
        if (isset($this->uniqueKeys[$table])) {
            return $this->uniqueKeys[$table];
        }

        $keys = [];
        foreach ($this->rows(
            'SELECT c.relname::text AS name, (i.indisprimary OR c.relname::text = t.relname::text || \'_PRIMARY\')::int AS is_primary, '
            . 'COALESCE(a.attname::text, substring(pg_get_indexdef(i.indexrelid, k.ord, true) from \'^(?:encode|"left")\\({1,2}"{0,1}([^",)]+)"{0,1}(?:\\)::text){0,1}, \')) AS column_name, '
            . 'CASE WHEN a.attname IS NULL THEN pg_get_indexdef(i.indexrelid, k.ord, true) END AS expression '
            . 'FROM pg_index i JOIN pg_class t ON t.oid = i.indrelid JOIN pg_class c ON c.oid = i.indexrelid '
            . 'CROSS JOIN LATERAL generate_series(1, i.indnkeyatts::int) AS k(ord) '
            . 'LEFT JOIN pg_attribute a ON a.attrelid = t.oid AND a.attnum = i.indkey[k.ord - 1] '
            . 'WHERE t.oid = ' . self::TABLE . ' AND i.indisunique AND (' . $this->usableIndex . ') '
            . 'AND i.indpred IS NULL ORDER BY i.indisprimary, c.relname, k.ord',
            $table,
        ) as $row) {
            $name = (string) $row['name'];
            $keys[$name] ??= ['primary' => (bool) (int) $row['is_primary'], 'columns' => [], 'targets' => []];
            $keys[$name]['columns'][] = (string) $row['column_name'];
            $keys[$name]['targets'][] = (string) ($row['expression'] ?? '"' . str_replace('"', '""', (string) $row['column_name']) . '"');
        }
        // Of any other expression than encode(column, 'hex') and left(column, n) the column is not known
        $keys = array_filter($keys, static fn(array $key): bool => !\in_array('', $key['columns'], true));

        return $keys === [] ? [] : $this->uniqueKeys[$table] = $keys;
    }

    /**
     * Columns that tell the rows of a table apart.
     *
     * @return list<string> the primary key, or ctid for a table without one
     */
    public function rowKey(string $table): array
    {
        return $this->primaryKey($table) ?: ['ctid'];
    }

    /**
     * @return list<string> empty for a table without one, or when it is not known
     */
    public function primaryKey(string $table): array
    {
        foreach ($this->uniqueKeys($table) as $key) {
            if ($key['primary']) {
                return $key['columns'];
            }
        }

        return [];
    }

    /**
     * Indexes and constraints named `<table>_...`, as the schema translator
     * names them. The name of a primary key does not matter.
     *
     * @return array<string, bool> whether each one belongs to a constraint
     */
    public function prefixedIndexes(string $table): array
    {
        $indexes = [];
        foreach ($this->rows(
            'SELECT c.relname::text AS name, EXISTS (SELECT 1 FROM pg_constraint o WHERE o.conindid = i.indexrelid AND o.conrelid = t.oid)::int AS is_constraint '
            . 'FROM pg_index i JOIN pg_class t ON t.oid = i.indrelid JOIN pg_class c ON c.oid = i.indexrelid '
            . 'WHERE t.oid = ' . self::TABLE . " AND NOT i.indisprimary AND starts_with(c.relname::text, t.relname::text || '_') ORDER BY c.relname",
            $table,
        ) as $row) {
            $indexes[(string) $row['name']] = (bool) (int) $row['is_constraint'];
        }

        return $indexes;
    }

    /**
     * Whether the table holds more rows than the limit; null when that cannot
     * be read. Only an existing table is counted, and at most limit + 1 rows.
     */
    public function hasMoreRowsThan(string $table, int $limit): ?bool
    {
        if ($this->driver === null || $this->columns($table) === []) {
            return null;
        }

        try {
            $count = $this->driver->executeQuery(\sprintf(
                'SELECT COUNT(*) AS n FROM (SELECT 1 FROM "%s" LIMIT %d) AS r',
                str_replace('"', '""', $table),
                $limit + 1,
            ))->fetchOne();
        } catch (\Throwable $e) {
            $this->logger?->warning('PostgreSQL translator: failed to count the rows of a table', [
                'table' => $table,
                'error' => $e->getMessage(),
                'exception' => $e,
            ]);

            return null;
        }

        return (int) $count > $limit;
    }

    /**
     * What ON CONFLICT names a unique key by.
     *
     * @param list<string> $columns
     *
     * @return list<string>
     */
    public function conflictTarget(string $table, array $columns): array
    {
        foreach ($this->uniqueKeys($table) as $key) {
            if ($key['columns'] === $columns) {
                return $key['targets'];
            }
        }

        return array_map(static fn(string $column): string => '"' . str_replace('"', '""', $column) . '"', $columns);
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function rows(string $sql, string $table): array
    {
        if ($this->driver === null) {
            return [];
        }

        try {
            return $this->driver->executeQuery($sql, [$table])->fetchAllAssociative();
        } catch (\Throwable $e) {
            // A translation without this is still worth trying, but may then
            // be refused by the server.
            $this->logger?->warning('PostgreSQL translator: failed to read the definition of a table', [
                'table' => $table,
                'error' => $e->getMessage(),
                'exception' => $e,
            ]);

            return [];
        }
    }
}
