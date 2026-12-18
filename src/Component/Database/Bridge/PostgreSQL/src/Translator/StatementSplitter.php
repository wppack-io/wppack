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

use PhpMyAdmin\SqlParser\Lexer;
use PhpMyAdmin\SqlParser\TokenType;

/**
 * Cuts MySQL statements at keywords and commas outside parentheses, for the
 * statements phpmyadmin/sql-parser reads only in part.
 *
 * @internal
 */
final class StatementSplitter
{
    /**
     * Splits at the commas, dropping comments.
     *
     * @return list<string>
     */
    public static function list(string $sql): array
    {
        $parts = [''];
        $depth = 0;

        foreach ((new Lexer($sql))->list->tokens as $token) {
            if ($token->type === TokenType::Comment || $token->type === TokenType::Delimiter) {
                continue;
            }

            if ($token->type === TokenType::Operator) {
                $depth += match ($token->token) {
                    '(' => 1,
                    ')' => -1,
                    default => 0,
                };

                if ($token->token === ',' && $depth === 0) {
                    $parts[] = '';

                    continue;
                }
            }

            $parts[array_key_last($parts)] .= $token->token;
        }

        return array_values(array_filter(array_map('trim', $parts), static fn(string $part): bool => $part !== ''));
    }

    /**
     * `a JOIN b WHERE a.id = b.id`: the condition may be left out in MySQL.
     */
    public static function completeJoins(string $sql): string
    {
        $sql = self::unwrapTables($sql);
        if (!preg_match('/\bJOIN\b/i', $sql)) {
            return $sql;
        }

        $result = '';
        // At each depth, whether a join still waits for its condition.
        $open = [false];
        $depth = 0;
        foreach ((new Lexer($sql))->list->tokens as $token) {
            $keyword = $token->type === TokenType::Keyword ? (string) preg_replace('/\s+/', ' ', strtoupper($token->token)) : '';
            $isJoin = preg_match('/^(?:INNER |CROSS |STRAIGHT_)?JOIN$/', $keyword) === 1;
            $ends = $isJoin || $token->token === ')' || $token->token === ',' || $token->token === ';'
                || preg_match('/^(?:WHERE|SET|GROUP BY|ORDER BY|HAVING|LIMIT|FOR UPDATE|UNION.*|(?:LEFT|RIGHT|NATURAL)\b.*)$/', $keyword) === 1;

            if ($ends && ($open[$depth] ?? false)) {
                $result = self::closeJoin($result);
                $open[$depth] = false;
            }

            if ($token->token === '(') {
                $open[++$depth] = false;
            } elseif ($token->token === ')') {
                --$depth;
            } elseif ($isJoin && $keyword !== 'CROSS JOIN' && !str_ends_with(rtrim($result), 'NATURAL')) {
                $open[$depth] = true;
            } elseif ($keyword === 'ON' || $keyword === 'USING') {
                $open[$depth] = false;
            }

            $result .= $token->token;
        }

        return ($open[$depth] ?? false) ? self::closeJoin($result) : $result;
    }

    /**
     * `FROM ((SELECT ...) AS a, (SELECT ...) AS b)`: MySQL takes tables in
     * parentheses, PostgreSQL only joins.
     */
    private static function unwrapTables(string $sql): string
    {
        if (!preg_match_all('/\bFROM\s*\(\s*\(/i', $sql, $matches, \PREG_OFFSET_CAPTURE)) {
            return $sql;
        }

        foreach (array_reverse($matches[0]) as [$from, $at]) {
            $open = $at + strrpos($from, '(', -2);
            $close = self::closing($sql, $open);
            if ($close === null) {
                continue;
            }

            $inner = substr($sql, $open + 1, $close - $open - 1);
            $after = substr($sql, $close + 1);
            if (\count(self::list($inner)) > 1 && !preg_match('/^\s*SELECT\b/i', $inner)
                && preg_match('/^\s*(?:$|[);]|(?:WHERE|GROUP|HAVING|ORDER|LIMIT|UNION|FOR|LOCK|(?:INNER|CROSS|LEFT|RIGHT|NATURAL|STRAIGHT_JOIN|JOIN))\b)/i', $after)) {
                $sql = substr($sql, 0, $open) . $inner . $after;
            }
        }

        return $sql;
    }

    /**
     * The offset of the parenthesis that closes the one at $open.
     */
    private static function closing(string $sql, int $open): ?int
    {
        $depth = 0;
        $length = \strlen($sql);
        for ($i = $open; $i < $length; ++$i) {
            $char = $sql[$i];
            if ($char === "'" || $char === '"' || $char === '`') {
                while (++$i < $length && $sql[$i] !== $char) {
                    $i += $sql[$i] === '\\' ? 1 : 0;
                }
            } elseif ($char === '(') {
                ++$depth;
            } elseif ($char === ')' && --$depth === 0) {
                return $i;
            }
        }

        return null;
    }

    private static function closeJoin(string $sql): string
    {
        $end = rtrim($sql);

        return $end . ' ON 1=1' . (substr($sql, \strlen($end)) ?: ' ');
    }

    /**
     * Splits at the first occurrence of each keyword.
     *
     * @param list<string> $keywords upper case, such as 'WHERE' or 'ORDER BY'
     *
     * @return array<string, string> what follows each keyword found; '' holds what precedes the first
     */
    public static function clauses(string $sql, array $keywords): array
    {
        $clauses = ['' => ''];
        $current = '';
        $depth = 0;

        foreach ((new Lexer($sql))->list->tokens as $token) {
            if ($token->type === TokenType::Comment || $token->type === TokenType::Delimiter) {
                continue;
            }

            if ($token->type === TokenType::Operator) {
                $depth += match ($token->token) {
                    '(' => 1,
                    ')' => -1,
                    default => 0,
                };
            }

            $keyword = $token->type === TokenType::Keyword ? (string) preg_replace('/\s+/', ' ', (string) $token->keyword) : null;
            if ($depth === 0 && $keyword !== null && \in_array($keyword, $keywords, true) && !isset($clauses[$keyword])) {
                $current = $keyword;
                $clauses[$current] = '';

                continue;
            }

            $clauses[$current] .= $token->token;
        }

        return array_map('trim', $clauses);
    }
}
