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
