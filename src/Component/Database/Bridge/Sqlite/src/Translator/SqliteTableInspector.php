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
     * The CREATE TABLE statement of a table, and those of its indexes and
     * triggers, as SQLite keeps them; null if the table is unknown.
     *
     * @return array{string, list<string>}|null
     */
    public function schema(string $table): ?array
    {
        $create = null;
        $dependents = [];
        foreach ($this->rows('SELECT type, sql FROM sqlite_master WHERE tbl_name = ? AND sql IS NOT NULL', [$this->table($table) ?? $table]) as $row) {
            if ($row['type'] === 'table') {
                $create = (string) $row['sql'];
            } else {
                $dependents[] = (string) $row['sql'];
            }
        }

        return $create === null ? null : [$create, $dependents];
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
