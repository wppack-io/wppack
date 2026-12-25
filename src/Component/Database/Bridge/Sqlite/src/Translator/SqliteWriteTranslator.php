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

use PhpMyAdmin\SqlParser\Lexer;
use PhpMyAdmin\SqlParser\TokenType;
use WPPack\Component\Database\Bridge\Sqlite\SqliteDriver;
use WPPack\Component\Database\Exception\UnsupportedFeatureException;
use WPPack\Component\Database\Translator\StatementSplitter;

/**
 * Translates the UPDATE and DELETE statements that SQLite has no form for:
 * those that join tables, delete from several tables, number rows with a
 * user variable or are ordered without LIMIT.
 *
 * Where a rewrite moves a placeholder ahead of one that MySQL binds before
 * it, the placeholders are numbered (?1, ?2, ...), which SQLite binds by
 * their number.
 *
 * @internal
 */
final class SqliteWriteTranslator
{
    private const IDENTIFIER = '(?:`[^`]+`|"[^"]+"|[A-Za-z_$][\w$]*)';

    private const MODIFIERS = '(?:(?:LOW_PRIORITY|HIGH_PRIORITY|DELAYED|QUICK|IGNORE)\s+)*';

    public function __construct(
        private readonly SqliteQueryTranslator $expressions,
    ) {}

    /**
     * @return list<string>|null null when $sql is not a statement this class handles
     */
    public function translate(string $sql): ?array
    {
        $sql = rtrim(trim($sql), "; \t\r\n");

        return match (true) {
            preg_match('/^UPDATE\b/i', $sql) === 1 => $this->update($sql),
            preg_match('/^DELETE\b/i', $sql) === 1 => $this->delete($sql),
            default => null,
        };
    }

    // ── UPDATE ──

    /**
     * @return list<string>|null
     */
    private function update(string $sql): ?array
    {
        $clauses = StatementSplitter::clauses(
            (string) preg_replace('/^UPDATE\s+' . self::MODIFIERS . '/i', '', $sql),
            ['SET', 'WHERE', 'ORDER BY', 'LIMIT'],
        );
        $references = $clauses[''];
        $set = $clauses['SET'] ?? '';
        if ($set === '') {
            return null;
        }

        $isJoin = \count(StatementSplitter::list($references)) > 1
            || preg_match('/\bJOIN\b/i', (string) preg_replace('/\((?:[^()]++|(?0))*\)/', '', $references)) === 1;
        if ($isJoin) {
            return [$this->updateJoin($sql, $references, $set, $clauses['WHERE'] ?? null)];
        }

        $id = self::IDENTIFIER;
        $tables = $this->tables($references);
        $alias = (string) array_key_first($tables);
        $assignments = array_map(
            static fn(string $assignment): string => (string) preg_replace("/^(?:$id\s*\.\s*){1,2}($id\s*=)/", '$1', $assignment),
            StatementSplitter::list($set),
        );

        // UPDATE t SET position = (@n := @n + 1) WHERE ... ORDER BY position
        if (\count($assignments) === 1 && preg_match("/^($id)\s*=\s*\(?\s*@(\w+)\s*:=\s*@\\2\s*\+\s*(\d+)\s*\)?$/", $assignments[0], $m) && !isset($clauses['LIMIT']) && $tables !== []) {
            $numbered = self::numberPlaceholders($sql);
            $clauses = StatementSplitter::clauses(
                (string) preg_replace('/^UPDATE\s+' . self::MODIFIERS . '/i', '', $numbered),
                ['SET', 'WHERE', 'ORDER BY', 'LIMIT'],
            );

            return [\sprintf(
                'UPDATE %s SET %s = "_counted"."_number" FROM (SELECT %s.rowid AS "_row", ROW_NUMBER() OVER (%s) * %d AS "_number" FROM %s%s) AS "_counted" WHERE %s.rowid = "_counted"."_row"',
                $this->expressions->translateFragment($clauses['']),
                $this->expressions->translateFragment($m[1]),
                $this->quote($alias),
                isset($clauses['ORDER BY']) ? 'ORDER BY ' . $this->expressions->translateFragment($clauses['ORDER BY']) : '',
                (int) $m[3],
                $this->expressions->translateFragment($clauses['']),
                isset($clauses['WHERE']) ? ' WHERE ' . $this->expressions->translateFragment($clauses['WHERE']) : '',
                $this->quote($alias),
            )];
        }

        $where = isset($clauses['WHERE']) ? $this->expressions->translateFragment($clauses['WHERE']) : null;
        if (isset($clauses['LIMIT'])) {
            $where = \sprintf(
                'rowid IN (SELECT rowid FROM %s%s%s LIMIT %s)',
                $this->expressions->translateFragment($references),
                $where !== null ? ' WHERE ' . $where : '',
                isset($clauses['ORDER BY']) ? ' ORDER BY ' . $this->expressions->translateFragment($clauses['ORDER BY']) : '',
                $this->expressions->translateFragment($clauses['LIMIT']),
            );
        }

        // ORDER BY without LIMIT changes nothing, but the order of a counter.
        return [\sprintf(
            'UPDATE %s SET %s%s',
            $this->expressions->translateFragment($references),
            $this->expressions->translateAssignments($assignments, \count($tables) === 1 ? reset($tables) : null),
            $where !== null ? ' WHERE ' . $where : '',
        )];
    }

    /**
     * The new values are computed next to the joined rows, where every name
     * means what it means in MySQL.
     */
    private function updateJoin(string $sql, string $references, string $set, ?string $where): string
    {
        $numbered = self::numberPlaceholders($sql);
        if ($numbered !== $sql) {
            $clauses = StatementSplitter::clauses(
                (string) preg_replace('/^UPDATE\s+' . self::MODIFIERS . '/i', '', $numbered),
                ['SET', 'WHERE', 'ORDER BY', 'LIMIT'],
            );
            $references = $clauses[''];
            $set = $clauses['SET'] ?? '';
            $where = $clauses['WHERE'] ?? null;
        }

        $tables = $this->tables($references);
        $id = self::IDENTIFIER;
        $target = null;
        $assignments = [];

        foreach (StatementSplitter::list($set) as $assignment) {
            if (!preg_match("/^(?:(?:$id\s*\.\s*)?($id)\s*\.\s*)?($id)\s*=(.+)$/s", $assignment, $m)) {
                throw $this->unsupported($sql, \sprintf('The assignment "%s" could not be parsed.', $assignment));
            }

            $name = $m[1] !== '' ? $this->unquote($m[1]) : $this->ownerOf($this->unquote($m[2]), $tables) ?? $target;
            $target ??= $name ?? array_key_first($tables);
            if ($name !== null && strcasecmp($name, (string) $target) !== 0) {
                throw $this->unsupported($sql, 'Only one of the joined tables can be updated. Use one UPDATE for each.');
            }
            $assignments[$this->unquote($m[2])] = trim($m[3]);
        }

        $table = null;
        foreach ($tables as $alias => $name) {
            if (strcasecmp($alias, (string) $target) === 0) {
                $target = $alias;
                $table = $name;
            }
        }
        if ($table === null) {
            throw $this->unsupported($sql, 'The table to update is not among the joined tables.');
        }

        $values = $setters = [];
        foreach ($assignments as $column => $value) {
            $values[] = \sprintf('%s AS "_v%d"', $this->expressions->translateFragment($value), \count($values));
            $setters[] = \sprintf('%s = "_source"."_v%d"', $this->quote($column), \count($setters));
        }

        return \sprintf(
            'UPDATE %s AS "_target" SET %s FROM (SELECT %s.rowid AS "_row", %s FROM %s%s) AS "_source" WHERE "_target".rowid = "_source"."_row"',
            $this->quote($table),
            implode(', ', $setters),
            $this->quote($target),
            implode(', ', $values),
            $this->expressions->translateFragment($references),
            $where !== null ? ' WHERE ' . $this->expressions->translateFragment($where) : '',
        );
    }

    /**
     * @param array<string, string> $tables
     */
    private function ownerOf(string $column, array $tables): ?string
    {
        foreach ($tables as $alias => $table) {
            if (isset($this->expressions->inspector()->columns($table)[strtolower($column)])) {
                return $alias;
            }
        }

        return null;
    }

    // ── DELETE ──

    /**
     * @return list<string>|null
     */
    private function delete(string $sql): ?array
    {
        $clauses = StatementSplitter::clauses(
            (string) preg_replace('/^DELETE\s+' . self::MODIFIERS . '/i', '', $sql),
            ['FROM', 'WHERE', 'ORDER BY', 'LIMIT'],
        );
        $targets = $clauses[''];
        $references = $clauses['FROM'] ?? '';

        if ($targets === '') {
            $using = StatementSplitter::clauses($references, ['USING']);
            if (isset($using['USING'])) {
                $targets = $using[''];
                $references = $using['USING'];
            }
        }

        if ($targets === '') {
            if (preg_match('/\bJOIN\b/i', $references) === 1 || \count(StatementSplitter::list($references)) > 1) {
                return null;
            }

            $where = isset($clauses['WHERE']) ? $this->expressions->translateFragment($clauses['WHERE']) : null;
            if (isset($clauses['LIMIT'])) {
                $where = \sprintf(
                    'rowid IN (SELECT rowid FROM %s%s%s LIMIT %s)',
                    $this->expressions->translateFragment($references),
                    $where !== null ? ' WHERE ' . $where : '',
                    isset($clauses['ORDER BY']) ? ' ORDER BY ' . $this->expressions->translateFragment($clauses['ORDER BY']) : '',
                    $this->expressions->translateFragment($clauses['LIMIT']),
                );
            }

            return ['DELETE FROM ' . $this->expressions->translateFragment($references) . ($where !== null ? ' WHERE ' . $where : '')];
        }

        $tables = $this->tables($references);
        $names = [];
        foreach (StatementSplitter::list($targets) as $target) {
            $name = $this->targetName($target);
            $found = null;
            foreach (array_keys($tables) as $alias) {
                if (strcasecmp($alias, $name) === 0) {
                    $found = $alias;
                }
            }
            if ($found === null) {
                throw $this->unsupported($sql, \sprintf('"%s" is not among the tables of this DELETE.', $name));
            }
            $names[] = $found;
        }

        $from = ' FROM ' . $this->expressions->translateFragment($references)
            . (isset($clauses['WHERE']) ? ' WHERE ' . $this->expressions->translateFragment($clauses['WHERE']) : '');

        if (\count($names) === 1) {
            return [\sprintf('DELETE FROM %s WHERE rowid IN (SELECT %s.rowid%s)', $this->quote($tables[$names[0]]), $this->quote($names[0]), $from)];
        }

        $columns = $byTable = [];
        foreach ($names as $i => $name) {
            $columns[] = \sprintf('%s.rowid AS "_r%d"', $this->quote($name), $i);
            $byTable[strtolower($tables[$name])][] = $i;
        }

        // The rows of one table: a single DELETE counts them all.
        if (\count($byTable) === 1) {
            return [\sprintf(
                'WITH "_targets" AS (SELECT %s%s) DELETE FROM %s WHERE rowid IN (%s)',
                implode(', ', $columns),
                $from,
                $this->quote($tables[$names[0]]),
                implode(' UNION ', array_map(static fn(int $i): string => \sprintf('SELECT "_r%d" FROM "_targets"', $i), array_merge(...array_values($byTable)))),
            )];
        }

        // The rows are found once, before any of them is gone. The driver
        // runs the statements as one and counts the rows deleted from all
        // the tables, as MySQL does.
        $temporary = '"_wppack_targets_' . bin2hex(random_bytes(4)) . '"';
        $statements = [\sprintf('CREATE TEMP TABLE %s AS SELECT %s%s', $temporary, implode(', ', $columns), $from)];
        foreach ($byTable as $positions) {
            $statements[] = \sprintf(
                'DELETE FROM %s WHERE rowid IN (%s)',
                $this->quote($tables[$names[$positions[0]]]),
                implode(' UNION ', array_map(static fn(int $i): string => \sprintf('SELECT "_r%d" FROM temp.%s', $i, $temporary), $positions)),
            );
        }
        $statements[] = 'DROP TABLE IF EXISTS temp.' . $temporary;

        return [SqliteDriver::scriptMarker() . ' ' . implode(";\n", $statements)];
    }

    // ── Helpers ──

    /**
     * Numbers the placeholders in the order MySQL binds them.
     */
    public static function numberPlaceholders(string $sql): string
    {
        if (!str_contains($sql, '?')) {
            return $sql;
        }

        $result = '';
        $number = 0;
        foreach ((new Lexer($sql))->list->tokens as $token) {
            $result .= $token->token === '?' && $token->type !== TokenType::String ? '?' . ++$number : $token->token;
        }

        return $result;
    }

    /**
     * Reads the tables of a FROM clause.
     *
     * @return array<string, string> tables by the name they go by in the statement
     */
    private function tables(string $references): array
    {
        $parts = [''];
        $depth = 0;
        foreach ((new Lexer($references))->list->tokens as $token) {
            if ($token->type === TokenType::Operator) {
                $depth += match ($token->token) {
                    '(' => 1,
                    ')' => -1,
                    default => 0,
                };
            }

            if ($depth === 0 && ($token->token === ',' || str_contains((string) $token->keyword, 'JOIN'))) {
                $parts[] = '';
            } elseif ($token->type !== TokenType::Comment && $token->type !== TokenType::Delimiter) {
                $parts[array_key_last($parts)] .= $token->token;
            }
        }

        $id = self::IDENTIFIER;
        $tables = [];
        foreach ($parts as $part) {
            $part = trim((string) preg_replace('/\s+(?:INNER|CROSS|LEFT|RIGHT|NATURAL|OUTER)\s*$/i', '', trim($part)));
            if (preg_match("/^(?:$id\s*\.\s*)?($id)(?:\s+(?:AS\s+)?(?!(?:ON|USING|USE|FORCE|IGNORE|INNER|CROSS|LEFT|RIGHT|NATURAL|STRAIGHT_JOIN|JOIN)\b)($id))?(?=\s|$)/i", $part, $m)) {
                $tables[$this->unquote($m[2] ?? $m[1])] = $this->unquote($m[1]);
            }
        }

        return $tables;
    }

    /**
     * `t`, `t.*` or `db.t`
     */
    private function targetName(string $target): string
    {
        $parts = explode('.', (string) preg_replace('/\s*\.\s*\*$/', '', $target));

        return $this->unquote(trim($parts[array_key_last($parts)]));
    }

    private function quote(string $identifier): string
    {
        return '"' . str_replace('"', '""', $identifier) . '"';
    }

    private function unquote(string $identifier): string
    {
        return trim($identifier, '`"');
    }

    private function unsupported(string $sql, string $reason): UnsupportedFeatureException
    {
        return new UnsupportedFeatureException($sql, 'sqlite', [$reason]);
    }
}
