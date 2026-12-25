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

namespace WPPack\Component\Database\Bridge\Sqlite\Translator;

use WPPack\Component\Database\Bridge\Sqlite\SqliteTableDefinition;
use WPPack\Component\Database\Driver\DriverInterface;

/**
 * Reads the tables and columns that a translation depends on, with the MySQL
 * types that CREATE TABLE recorded. Without a driver nothing is known.
 *
 * @internal
 *
 * @phpstan-type Column array{name: string, type: string, notNull: bool, default: ?string, primary: bool, autoIncrement: bool}
 */
final class SqliteTableInspector
{
    /** @var array<string, string>|null tables by their name in lower case */
    private ?array $tables = null;

    /** @var array<string, true> names in lower case that no table had when they were looked for */
    private array $absent = [];

    /** @var array<string, array<string, Column>> */
    private array $columns = [];

    public function __construct(
        private readonly ?DriverInterface $driver = null,
    ) {}

    public function isAvailable(): bool
    {
        return $this->driver !== null;
    }

    public function forget(): void
    {
        $this->tables = null;
        $this->absent = [];
        $this->columns = [];
    }

    /**
     * The name of a table as it was created, found regardless of case.
     */
    public function table(string $name): ?string
    {
        $key = strtolower($name);

        // Another connection may have made the table since.
        if ($this->tables === null || (!isset($this->tables[$key]) && !isset($this->absent[$key]))) {
            $this->tables = [];
            foreach ($this->rows("SELECT name FROM sqlite_master WHERE type IN ('table', 'view')") as $row) {
                $this->tables[strtolower((string) $row['name'])] = (string) $row['name'];
            }
            if (!isset($this->tables[$key])) {
                $this->absent[$key] = true;
            }
        }

        return $this->tables[$key] ?? null;
    }

    /**
     * @return array<string, Column> by the name in lower case, in the order of the table
     */
    public function columns(string $table): array
    {
        $table = $this->table($table) ?? $table;
        if (isset($this->columns[$table])) {
            return $this->columns[$table];
        }

        $columns = [];
        $rows = $this->rows(
            "SELECT p.name, COALESCE(c.mysql_type, lower(p.type)) AS type, p.\"notnull\" AS not_null, p.dflt_value, p.pk,
                (p.pk = 1 AND m.sql LIKE '%AUTOINCREMENT%') AS auto_increment
            FROM sqlite_master m JOIN pragma_table_info(m.name) p
            LEFT JOIN _mysql_data_types_cache c ON c.\"table\" = m.name AND c.column_or_index = p.name
            WHERE m.name = ? ORDER BY p.cid",
            [$table],
        );
        foreach ($rows as $row) {
            $columns[strtolower((string) $row['name'])] = [
                'name' => (string) $row['name'],
                'type' => (string) $row['type'],
                'notNull' => (bool) $row['not_null'],
                'default' => $row['dflt_value'] === null ? null : (string) $row['dflt_value'],
                'primary' => (int) $row['pk'] > 0,
                'autoIncrement' => (bool) $row['auto_increment'],
            ];
        }

        return $this->columns[$table] = $columns;
    }

    /**
     * @param string $query the translation of SHOW CREATE TABLE
     */
    public function createStatement(string $table, string $query): ?string
    {
        return $this->table($table) !== null && isset(($row = $this->rows($query)[0] ?? [])['Create Table']) ? (string) $row['Create Table'] : null;
    }

    /**
     * The indexes that a column is part of.
     *
     * @return array<string, string|null> by name, the statement that makes the index without the column; null when none is left
     */
    public function indexesOf(string $table, string $column): array
    {
        $table = $this->table($table) ?? $table;
        $columns = $unique = [];
        foreach ($this->rows(
            "SELECT il.name AS name, il.\"unique\" AS is_unique, ii.name AS column_name FROM pragma_index_list(?) il JOIN pragma_index_info(il.name) ii WHERE il.origin = 'c' ORDER BY il.name, ii.seqno",
            [$table],
        ) as $row) {
            $columns[(string) $row['name']][] = (string) $row['column_name'];
            $unique[(string) $row['name']] = (bool) (int) $row['is_unique'];
        }

        $quote = static fn(string $name): string => '"' . str_replace('"', '""', $name) . '"';
        $indexes = [];
        foreach ($columns as $index => $names) {
            $left = array_filter($names, static fn(string $name): bool => strcasecmp($name, $column) !== 0);
            if (\count($left) < \count($names)) {
                $indexes[$index] = $left === [] ? null : \sprintf('CREATE %sINDEX %s ON %s (%s)', $unique[$index] ? 'UNIQUE ' : '', $quote($index), $quote($table), implode(', ', array_map($quote, $left)));
            }
        }

        return $indexes;
    }

    /**
     * @return list<list<string>> the columns of each unique key
     */
    public function uniqueKeys(string $table): array
    {
        $table = $this->table($table) ?? $table;
        $keys = [];
        foreach ($this->rows(
            "SELECT 'PRIMARY' AS key, name FROM pragma_table_info(?) WHERE pk > 0
            UNION ALL SELECT il.name, ii.name FROM pragma_index_list(?) il JOIN pragma_index_info(il.name) ii WHERE il.\"unique\" = 1 AND il.origin <> 'pk' AND il.partial = 0 AND ii.name IS NOT NULL",
            [$table, $table],
        ) as $row) {
            $keys[(string) $row['key']][] = (string) $row['name'];
        }

        return array_values($keys);
    }

    /**
     * The other tables with a foreign key to a table, while foreign keys are
     * checked.
     *
     * @return list<string> in lower case
     */
    public function referencedBy(string $table): array
    {
        if ((int) ($this->rows('PRAGMA foreign_keys')[0]['foreign_keys'] ?? 0) === 0) {
            return [];
        }

        return array_column($this->rows(
            "SELECT DISTINCT lower(m.name) AS name FROM sqlite_master m JOIN pragma_foreign_key_list(m.name) f "
            . "WHERE m.type = 'table' AND f.\"table\" = ? COLLATE NOCASE AND m.name <> ? COLLATE NOCASE",
            [$table, $table],
        ), 'name');
    }

    public function hasTrigger(string $name): bool
    {
        return $this->rows("SELECT 1 FROM sqlite_master WHERE type = 'trigger' AND name = ?", [$name]) !== [];
    }

    /**
     * Whether a foreign key or check has that name.
     */
    public function hasConstraint(string $table, string $name): bool
    {
        $create = (string) ($this->rows("SELECT sql FROM sqlite_master WHERE type = 'table' AND name = ? COLLATE NOCASE", [$table])[0]['sql'] ?? '');

        return $create !== '' && preg_grep('/^' . preg_quote($name, '/') . '$/i', array_column(SqliteTableDefinition::constraints($create), 'name')) !== [];
    }

    /**
     * The SQLite name of an index that MySQL knows by $name.
     */
    public function indexName(string $table, string $name): ?string
    {
        $rows = $this->rows(
            "SELECT il.name FROM pragma_index_list(?) il
            LEFT JOIN _mysql_data_types_cache c ON c.\"table\" = '#index' AND c.column_or_index = il.name
            WHERE lower(COALESCE(json_extract(c.mysql_type, '$.name'), il.name)) = lower(?) OR lower(il.name) = lower(?)",
            [$this->table($table) ?? $table, $name, $table . '__' . $name],
        );

        return isset($rows[0]) ? (string) $rows[0]['name'] : null;
    }

    /**
     * @param list<mixed> $params
     *
     * @return list<array<string, mixed>>
     */
    private function rows(string $sql, array $params = []): array
    {
        if ($this->driver === null) {
            return [];
        }

        try {
            return $this->driver->executeQuery($sql, $params)->fetchAllAssociative();
        } catch (\Throwable) {
            return [];
        }
    }
}
