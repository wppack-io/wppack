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

namespace WPPack\Component\Database\Bridge\PostgreSQLDataApi;

/**
 * Finds the column that each placeholder of a statement is a value of, and
 * its type.
 *
 * The value alone does not tell: '2026-12-24 00:00:00' may be written to a
 * timestamp or, as the value of a meta, to a text.
 *
 * @internal
 */
final class ParameterTypes
{
    private const NAME = '(?:"(?:[^"]|"")+"|[A-Za-z_]\w*)';

    /** Strings and comments, which may hold a "?" that is no placeholder. */
    private const OPAQUE = '/(?<![\w"])E\'(?:[^\'\\\\]|\\\\.|\'\')*\'|\'(?:[^\']|\'\')*\'|--[^\n]*|\/\*.*?\*\//is';

    /**
     * @param \Closure(string): array<string, string> $columns the types of the columns of a table
     */
    public function __construct(
        private readonly \Closure $columns,
    ) {}

    /**
     * @return array<int, string> by the number of the placeholder, without those that are no value of a column
     */
    public function of(string $sql): array
    {
        if (!preg_match('/^\s*(?:INSERT|UPDATE|DELETE|SELECT|WITH)\b/i', $sql)) {
            return [];
        }

        // Of the same length, so that positions hold for both
        $sql = (string) preg_replace_callback(self::OPAQUE, static fn(array $m): string => str_repeat('_', \strlen($m[0])), $sql);
        $found = $this->insertedValues($sql) + $this->comparedValues($sql, $this->tables($sql));

        $types = [];
        preg_match_all('/\?/', $sql, $placeholders, \PREG_OFFSET_CAPTURE);
        foreach ($placeholders[0] as $number => [, $position]) {
            if (isset($found[$position])) {
                $types[$number] = $found[$position];
            }
        }

        return $types;
    }

    /**
     * `INSERT INTO t (a, b) VALUES (?, ?), (?, ?)`
     *
     * @return array<int, string>
     */
    private function insertedValues(string $sql): array
    {
        if (!preg_match('/^\s*INSERT\s+INTO\s+(' . self::NAME . ')\s*\(([^()]*)\)\s*VALUES\s*/i', $sql, $m)) {
            return [];
        }

        $columns = ($this->columns)($this->unquote($m[1]));
        $names = array_map(fn(string $name): string => $this->unquote(trim($name)), explode(',', $m[2]));
        $types = [];
        $depth = $column = 0;

        for ($i = \strlen($m[0]), $length = \strlen($sql); $i < $length; ++$i) {
            switch ($sql[$i]) {
                case '(':
                    $column = $depth++ === 0 ? 0 : $column;
                    break;
                case ')':
                    --$depth;
                    break;
                case ',':
                    $column += $depth === 1 ? 1 : 0;
                    break;
                case '?':
                    // The whole value, not a part of an expression
                    if ($depth === 1 && preg_match('/[(,]\s*$/', substr($sql, 0, $i)) && preg_match('/\G\?\s*[,)]/', $sql, offset: $i)) {
                        $type = $columns[$names[$column] ?? ''] ?? null;
                        if ($type !== null) {
                            $types[$i] = $type;
                        }
                    }
                    break;
                default:
                    // ON CONFLICT, RETURNING
                    if ($depth === 0 && ctype_alpha($sql[$i])) {
                        break 2;
                    }
            }
        }

        return $types;
    }

    /**
     * `a = ?`, `t.a IN (?, ?)` and `a BETWEEN ? AND ?`, which includes the
     * assignments of an UPDATE.
     *
     * @param array<string, string> $tables
     *
     * @return array<int, string>
     */
    private function comparedValues(string $sql, array $tables): array
    {
        $column = '(?<![\w".:])(?:(?<table>' . self::NAME . ')\s*\.\s*)?(?<column>' . self::NAME . ')';
        $types = [];

        foreach ([
            '\s*(?:=|<>|!=|<=|>=|<|>|IS\s+(?:NOT\s+)?DISTINCT\s+FROM\b)\s*(?<values>\?)',
            '\s+(?:NOT\s+)?IN\s*(?<values>\([^()]*\))',
            '\s+(?:NOT\s+)?BETWEEN\s+(?<values>\?\s+AND\s+\?|\?)',
        ] as $values) {
            preg_match_all('/' . $column . $values . '/i', $sql, $matches, \PREG_SET_ORDER | \PREG_OFFSET_CAPTURE | \PREG_UNMATCHED_AS_NULL);

            foreach ($matches as $match) {
                $type = $this->typeOf((string) $match['column'][0], $match['table'][0], $tables);
                if ($type === null) {
                    continue;
                }

                preg_match_all('/(?<=[(,]|^|\bAND)\s*\K\?(?=\s*(?:[,)]|$|AND\b))/i', (string) $match['values'][0], $placeholders, \PREG_OFFSET_CAPTURE);
                foreach ($placeholders[0] as [, $offset]) {
                    $types[$match['values'][1] + $offset] = $type;
                }
            }
        }

        return $types;
    }

    /**
     * @param array<string, string> $tables
     */
    private function typeOf(string $column, ?string $table, array $tables): ?string
    {
        $column = $this->unquote($column);
        $candidates = $table !== null
            ? array_filter([$tables[$this->unquote($table)] ?? null])
            : array_unique(array_values($tables));

        $types = [];
        foreach ($candidates as $candidate) {
            $type = ($this->columns)($candidate)[$column] ?? null;
            if ($type !== null) {
                $types[$type] = true;
            }
        }

        // Of two tables that have the column with different types, either may be meant
        return \count($types) === 1 ? array_key_first($types) : null;
    }

    /**
     * @return array<string, string> tables by their name in the statement
     */
    private function tables(string $sql): array
    {
        $reference = '\s+(?:ONLY\s+)?(?<table>' . self::NAME . ')(?:\s+(?:AS\s+)?(?<alias>(?!(?:SET|WHERE|ON|USING|JOIN|INNER|LEFT|RIGHT|FULL|CROSS|NATURAL|GROUP|ORDER|HAVING|LIMIT|OFFSET|UNION|VALUES|SELECT|FOR|RETURNING|AS)\b)' . self::NAME . '))?';
        preg_match_all('/\b(?:FROM|JOIN|UPDATE|INTO)\b(?=' . $reference . ')/i', $sql, $keywords, \PREG_OFFSET_CAPTURE);

        $tables = [];
        foreach ($keywords[0] as [$keyword, $offset]) {
            $offset += \strlen($keyword);

            // FROM a, b AS c
            while (preg_match('/\G' . $reference . '/i', $sql, $match, \PREG_UNMATCHED_AS_NULL, $offset)) {
                $table = $this->unquote((string) $match['table']);
                $tables[isset($match['alias']) ? $this->unquote($match['alias']) : $table] = $table;
                $offset += \strlen($match[0]);

                if (!preg_match('/\G\s*,/', $sql, $comma, 0, $offset)) {
                    break;
                }
                $offset += \strlen($comma[0]);
            }
        }

        return $tables;
    }

    private function unquote(string $name): string
    {
        // PostgreSQL folds a name without quotes
        return str_starts_with($name, '"') ? str_replace('""', '"', substr($name, 1, -1)) : strtolower($name);
    }
}
