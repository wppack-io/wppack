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

/**
 * Rewrites a user variable that counts rows to ROW_NUMBER(), still in MySQL's
 * SQL:
 *
 *     SELECT @n := @n + 1 AS number, t.* FROM (SELECT @n := 0) AS init, t ORDER BY a
 *
 * This is how the sitemaps of the large SEO plugins find the first row of each
 * page. No other use of user variables is supported.
 */
final class RowCounter
{
    private const CLAUSES = ['FROM', 'WHERE', 'GROUP BY', 'HAVING', 'ORDER BY', 'LIMIT'];

    public static function rewrite(string $sql): string
    {
        $init = '\(\s*SELECT\s+@(\w+)\s*:=\s*0\s*\)\s*(?:AS\s+)?\w+';
        if (!str_contains($sql, ':=') || preg_match_all("/$init/i", $sql, $m) !== 1) {
            return $sql;
        }

        $step = '@' . $m[1][0] . '\s*:=\s*@' . $m[1][0] . '\b(\s*\+\s*1\b)?';
        $join = '(?:,|(?:(?:CROSS|INNER)\s+)?JOIN\b)';
        $counted = (string) preg_replace("/$init\s*$join\s*|\s*$join\s*$init/i", ' ', $sql, 1, $removed);
        if ($removed !== 1 || preg_match_all("/$step/i", $counted, $m, \PREG_OFFSET_CAPTURE) !== 1) {
            return $sql;
        }

        [$text, $at] = $m[0][0];
        $before = substr($counted, 0, $at);
        $after = substr($counted, $at + \strlen($text));

        if (!str_contains($text, '+')) {
            // It is never raised.
            return $before . '0' . $after;
        }

        if (preg_match('/\bSELECT\s+$/i', $before)) {
            $clauses = StatementSplitter::clauses(self::level($after), self::CLAUSES);

            return isset($clauses['GROUP BY']) || str_contains($clauses['ORDER BY'] ?? '', '?')
                ? $sql
                : $before . self::number($clauses['ORDER BY'] ?? null) . $after;
        }

        // ... WHERE a = 1 AND (@n := @n + 1) % 1000 = 0: counts the rows that
        // meet the other conditions.
        $clauses = StatementSplitter::clauses($counted, self::CLAUSES);
        if (!preg_match("/^(.+)\bAND\s*\(\s*$step\s*\)(.+)$/is", $clauses['WHERE'] ?? '', $m)
            || isset($clauses['GROUP BY']) || isset($clauses['HAVING']) || str_contains($clauses['ORDER BY'] ?? '', '?')
            || preg_match('/\b(?:AND|OR)\b/i', $m[3]) || preg_match('/\bJOIN\b/i', $clauses['FROM'] ?? 'JOIN')) {
            return $sql;
        }

        return \sprintf(
            '%s FROM (SELECT *, %s AS _number FROM %s WHERE %s) AS _counted WHERE _number %s%s%s',
            $clauses[''],
            self::number($clauses['ORDER BY'] ?? null),
            $clauses['FROM'],
            $m[1],
            $m[3],
            isset($clauses['ORDER BY']) ? ' ORDER BY ' . $clauses['ORDER BY'] : '',
            isset($clauses['LIMIT']) ? ' LIMIT ' . $clauses['LIMIT'] : '',
        );
    }

    private static function number(?string $order): string
    {
        return 'ROW_NUMBER() OVER (' . ($order !== null ? 'ORDER BY ' . $order : '') . ')';
    }

    /**
     * What is left of a query, up to the parenthesis that closes it.
     */
    private static function level(string $sql): string
    {
        return preg_match("/^(?:[^()']++|'(?:[^'\\\\\\\\]++|\\\\\\\\.)*+'|(\((?:[^()']++|'(?:[^'\\\\\\\\]++|\\\\\\\\.)*+'|(?1))*+\)))*+/s", $sql, $m) === 1 ? $m[0] : $sql;
    }
}
