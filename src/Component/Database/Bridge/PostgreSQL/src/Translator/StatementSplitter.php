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
