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

namespace WPPack\Component\Database\Sql;

/**
 * Turns the values written into a MySQL statement into bound ones, so that
 * SQL from wpdb::prepare(), which is a string, runs as a prepared statement.
 *
 * Only strings that stand for a value are taken: compared with something, in
 * an IN list, assigned, or in VALUES. The others stay in the SQL, since they
 * may be part of it for an engine (a date format, a JSON path) or name a
 * column (the list of a SELECT). So does '', which the translators read as 0
 * beside a number. Nothing depends on a string being taken.
 */
final class LiteralBinder
{
    /** More would exceed what the engines bind (SQLite: 32,766). */
    private const MAX_PARAMS = 30000;

    private const TOKENS = <<<'REGEX'
        ~(?<skip>\s++|/\*(?!!).*?\*/|(?:\#|--(?=\s|$))[^\n]*+)
        |(?<string>'(?:[^'\\]++|''|\\.)*+'|"(?:[^"\\]++|""|\\.)*+")
        |`(?:[^`]++|``)*+`
        |(?<word>[\w$@.]++)
        |<=>|<=|>=|<>|!=|:=|.~xs
        REGEX;

    private const COMPARISONS = ['=' => true, '<=>' => true, '<>' => true, '!=' => true, '<' => true, '>' => true, '<=' => true, '>=' => true, 'LIKE' => true];

    /**
     * @return array{string, list<string>} the SQL with ? for the values, and
     *                                     the values
     */
    public static function bind(string $sql): array
    {
        if (preg_match('/^\s*(SELECT|INSERT|REPLACE|UPDATE|DELETE)\b/i', $sql, $m) !== 1
            || preg_match_all(self::TOKENS, $sql, $matches, \PREG_SET_ORDER | \PREG_UNMATCHED_AS_NULL) === false) {
            return [$sql, []];
        }

        $isSelect = strtoupper($m[1]) === 'SELECT';
        // In a SELECT: from FROM to GROUP BY, HAVING, ORDER BY or LIMIT
        $takes = !$isSelect;
        $inValues = false;
        /** @var list<bool> $lists for each open parenthesis, whether it holds values */
        $lists = [];
        $previous = '';
        $params = [];
        $out = '';
        // A string that is a value if what follows it does not make it part
        // of an expression
        $pending = null;

        foreach ($matches as $match) {
            $text = $match[0];

            if ($match['skip'] !== null) {
                if ($pending === null) {
                    $out .= $text;
                } else {
                    $pending[1] .= $text;
                }

                continue;
            }

            $token = $match['word'] !== null ? strtoupper($text) : $text;

            if ($pending !== null) {
                [$literal, $space] = $pending;
                $ends = $token === ')' || $token === ',' || $token === ';'
                    || ($match['word'] !== null && !\in_array($token, ['COLLATE', 'DIV', 'MOD'], true));
                if ($ends) {
                    $params[] = MySQLStringLiteral::decode($literal);
                }
                $out .= ($ends ? '?' : $literal) . $space;
                $pending = null;
            }

            // A placeholder of the caller's, which the values would not match,
            // or a user variable, for which the translators need the values
            if ($token === '?' || $token[0] === '@') {
                return [$sql, []];
            }

            if ($match['string'] !== null) {
                $isValue = isset(self::COMPARISONS[$previous])
                    || (($previous === '(' || $previous === ',') && ($lists[\count($lists) - 1] ?? false));
                if ($takes && $isValue && \strlen($text) > 2) {
                    $pending = [$text, ''];
                } else {
                    $out .= $text;
                }
                $previous = "'";

                continue;
            }

            if ($token === '(') {
                $lists[] = $previous === 'IN' || ($inValues && $lists === []);
            } elseif ($token === ')') {
                array_pop($lists);
            } elseif ($lists === [] && $match['word'] !== null) {
                if ($token === 'VALUES' || $token === 'VALUE') {
                    $inValues = true;
                } elseif ($token !== 'ROW') {
                    $inValues = false;
                }
                if ($isSelect) {
                    $takes = match ($token) {
                        'FROM' => true,
                        'GROUP', 'HAVING', 'ORDER', 'LIMIT', 'UNION' => false,
                        default => $takes,
                    };
                }
            }

            $out .= $text;
            $previous = $token;
        }

        if ($pending !== null) {
            $params[] = MySQLStringLiteral::decode($pending[0]);
            $out .= '?' . $pending[1];
        }

        return $params === [] || \count($params) > self::MAX_PARAMS ? [$sql, []] : [$out, $params];
    }
}
