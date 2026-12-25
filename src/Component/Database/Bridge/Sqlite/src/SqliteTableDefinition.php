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
use WPPack\Component\Database\Translator\StatementSplitter;

/**
 * The CREATE TABLE statement of a table, and making the table again by
 * another one, with its rows, indexes, triggers and next ID. SQLite has no
 * statement for most changes of a table.
 *
 * @internal
 *
 * @see https://www.sqlite.org/lang_altertable.html#otheralter
 */
final class SqliteTableDefinition
{
    private const NAME = '(?:"(?:[^"]|"")+"|`[^`]+`|[\w$]+)';

    /**
     * @param list<string> $definitions of the columns and constraints
     */
    private function __construct(
        private readonly \PDO $pdo,
        public readonly string $table,
        private readonly string $create,
        private readonly string $head,
        public array $definitions,
        private readonly string $tail,
    ) {}

    public static function of(\PDO $pdo, string $table): self
    {
        $row = self::rows($pdo, "SELECT name, sql FROM sqlite_master WHERE type = 'table' AND name = ? COLLATE NOCASE", [$table])[0] ?? null;
        if ($row === null) {
            throw new DriverException(\sprintf('no such table: %s', $table));
        }

        [$head, $definitions, $tail] = self::parts((string) $row['sql']);

        return new self($pdo, (string) $row['name'], (string) $row['sql'], $head, $definitions, $tail);
    }

    /**
     * @return array{string, list<string>, string} what comes before the definitions, they, and what comes after
     */
    private static function parts(string $create): array
    {
        $start = (int) strpos($create, '(');
        $end = (int) strrpos($create, ')');

        return [substr($create, 0, $start + 1), StatementSplitter::list(substr($create, $start + 1, $end - $start - 1)), substr($create, $end)];
    }

    /**
     * The name of the column that a definition is of; null for a constraint.
     */
    public static function columnOf(string $definition): ?string
    {
        return preg_match('/^(?!(?:CONSTRAINT|PRIMARY\s+KEY|UNIQUE|CHECK|FOREIGN\s+KEY)\b)(' . self::NAME . ')(?=\s|$)/i', $definition, $m) === 1 ? self::unquote($m[1]) : null;
    }

    /**
     * The foreign keys and checks that a CREATE TABLE statement gives a table.
     *
     * @return list<array{name: string, type: 'FOREIGN KEY'|'CHECK', columns: list<string>, table: ?string, referenced: list<string>, on_update: string, on_delete: string, clause: string}>
     */
    public static function constraints(string $create): array
    {
        $constraints = [];
        foreach (self::parts($create)[1] as $definition) {
            if (preg_match('/^CONSTRAINT\s+(' . self::NAME . ')\s+(.+)$/is', $definition, $m) !== 1) {
                continue;
            }
            [$name, $body] = [self::unquote($m[1]), $m[2]];

            if (preg_match('/^CHECK\s*\((.+)\)$/is', $body, $check) === 1) {
                $constraints[] = ['name' => $name, 'type' => 'CHECK', 'columns' => [], 'table' => null, 'referenced' => [], 'on_update' => '', 'on_delete' => '', 'clause' => $check[1]];
            } elseif (preg_match('/^FOREIGN\s+KEY\s*\((.+?)\)\s*REFERENCES\s+(' . self::NAME . ')\s*\((.+?)\)\s*(.*)$/is', $body, $key) === 1) {
                $action = static fn(string $event): string => preg_match('/\bON\s+' . $event . '\s+(CASCADE|SET\s+NULL|SET\s+DEFAULT|RESTRICT|NO\s+ACTION)/i', $key[4], $a) === 1
                    ? strtoupper((string) preg_replace('/\s+/', ' ', $a[1]))
                    : 'NO ACTION';
                $constraints[] = [
                    'name' => $name,
                    'type' => 'FOREIGN KEY',
                    'columns' => array_map(self::unquote(...), StatementSplitter::list($key[1])),
                    'table' => self::unquote($key[2]),
                    'referenced' => array_map(self::unquote(...), StatementSplitter::list($key[3])),
                    'on_update' => $action('UPDATE'),
                    'on_delete' => $action('DELETE'),
                    'clause' => '',
                ];
            }
        }

        return $constraints;
    }

    /**
     * Makes the table again when its definitions have changed.
     *
     * @param array<string, string> $fill what takes the place of NULL, by the column in lower case
     */
    public function save(bool $inTransaction, array $fill = []): void
    {
        $create = $this->head . implode(', ', $this->definitions) . $this->tail;
        if ($create === $this->create || $this->definitions === self::parts($this->create)[1]) {
            return;
        }

        // Dropping a table deletes the rows that refer to it
        $isReferenced = self::rows($this->pdo, "SELECT 1 FROM sqlite_master m JOIN pragma_foreign_key_list(m.name) f WHERE m.type = 'table' AND f.\"table\" = ? COLLATE NOCASE LIMIT 1", [$this->table]) !== [];
        $isEnforced = $isReferenced && self::rows($this->pdo, 'PRAGMA foreign_keys') === [['foreign_keys' => '1']];
        if ($isEnforced && $inTransaction) {
            throw new DriverException(\sprintf('"%s" cannot be changed within a transaction: a foreign key refers to the table.', $this->table));
        }
        if ($isEnforced) {
            $this->pdo->exec('PRAGMA foreign_keys=OFF');
        }

        try {
            $this->remake($create, $fill);
        } finally {
            if ($isEnforced) {
                $this->pdo->exec('PRAGMA foreign_keys=ON');
            }
        }
    }

    /**
     * @param array<string, string> $fill
     */
    private function remake(string $create, array $fill): void
    {
        $name = self::quote($this->table);
        $copy = self::quote('_wppack_copy_' . bin2hex(random_bytes(4)));
        $dependents = array_column(self::rows($this->pdo, "SELECT sql FROM sqlite_master WHERE type IN ('index', 'trigger') AND tbl_name = ? AND sql IS NOT NULL", [$this->table]), 'sql');
        $sequence = $this->hasSequence() ? self::rows($this->pdo, 'SELECT seq FROM sqlite_sequence WHERE name = ?', [$this->table])[0]['seq'] ?? null : null;

        $columns = $values = [];
        foreach (self::rows($this->pdo, 'SELECT name FROM pragma_table_info(?)', [$this->table]) as $row) {
            $columns[] = $column = self::quote((string) $row['name']);
            $value = $fill[strtolower((string) $row['name'])] ?? null;
            $values[] = $value !== null ? \sprintf('COALESCE(%s, %s)', $column, $value) : $column;
        }
        $columns = implode(', ', $columns);

        $this->pdo->exec('SAVEPOINT _wppack_table');
        try {
            $this->pdo->exec("CREATE TEMP TABLE $copy AS SELECT $columns FROM $name");
            $this->pdo->exec("DROP TABLE $name");
            $this->pdo->exec($create);
            $this->pdo->exec("INSERT INTO $name ($columns) SELECT " . implode(', ', $values) . " FROM temp.$copy ORDER BY rowid");
            $this->pdo->exec("DROP TABLE temp.$copy");
            foreach ($dependents as $statement) {
                $this->pdo->exec((string) $statement);
            }
            if ($sequence !== null) {
                $this->pdo->prepare('DELETE FROM sqlite_sequence WHERE name = ?')->execute([$this->table]);
                $this->pdo->prepare('INSERT INTO sqlite_sequence (name, seq) VALUES (?, ?)')->execute([$this->table, (int) $sequence]);
            }
            $this->pdo->exec('RELEASE _wppack_table');
        } catch (\PDOException $e) {
            $this->pdo->exec('ROLLBACK TO _wppack_table');
            $this->pdo->exec('RELEASE _wppack_table');

            throw $e;
        }
    }

    private function hasSequence(): bool
    {
        return self::rows($this->pdo, "SELECT 1 FROM sqlite_master WHERE name = 'sqlite_sequence'") !== [];
    }

    /**
     * @param list<string> $params
     *
     * @return list<array<string, mixed>>
     */
    private static function rows(\PDO $pdo, string $sql, array $params = []): array
    {
        $statement = $pdo->prepare($sql);
        $statement->execute($params);

        /** @var list<array<string, mixed>> */
        return $statement->fetchAll(\PDO::FETCH_ASSOC);
    }

    public static function quote(string $identifier): string
    {
        return '"' . str_replace('"', '""', $identifier) . '"';
    }

    public static function unquote(string $name): string
    {
        $name = trim($name);

        return str_starts_with($name, '"') ? str_replace('""', '"', substr($name, 1, -1)) : trim($name, '`');
    }
}
