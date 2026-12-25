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

namespace WPPack\Component\Database\Compatibility;

use WPPack\Component\Database\Translator\LiteralMasker;
use WPPack\Component\Database\Translator\StatementSplitter;

/**
 * Matomo keeps values in user variables while it builds its reports, which
 * PostgreSQL does not have and SQLite cannot do within an expression. Its
 * statements are rewritten without them.
 *
 * @internal
 */
final class Matomo
{
    /** An expression whose parentheses are balanced, as group 1. */
    private const EXPRESSION = '((?:[^()]++|(\((?:[^()]++|(?-1))*+\)))*+)';

    /** The variables in the names of records. The first is within the expression of the second. */
    private const NAME_VARIABLES = ['@secondunderscore', '@idsubtable'];

    public static function register(): void
    {
        add_filter('query', self::withoutVariables(...));

        if ($GLOBALS['wpdb']->db_server_info() === 'dsql') {
            add_filter('query', self::withoutSegmentTables(...));
        }
    }

    /**
     * Matomo keeps the visits that a report covers in a temporary table unless
     * its setting enable_segments_cache is off. On Aurora DSQL each one is an
     * ordinary table to create and to drop, which takes longer than it saves. It looks for the report in its archives before it makes one.
     */
    private static function withoutSegmentTables(string $sql): string
    {
        $instance = ['Piwik\Config', 'getInstance'];
        if (str_contains($sql, 'matomo_archive_') && class_exists($instance[0], false) && \is_callable($instance)) {
            $config = $instance();
            // Changed as a whole: the property is read through __get()
            $config->General = ['enable_segments_cache' => 0] + $config->General;
        }

        return $sql;
    }

    private static function withoutVariables(string $sql): string
    {
        if (!str_contains($sql, ':=')) {
            return $sql;
        }

        // The other engines have subtotals of their own
        $isSqlite = $GLOBALS['wpdb']->db_server_info() === 'sqlite';

        return LiteralMasker::apply($sql, static function (string $masked) use ($isSqlite): string {
            $masked = self::withoutNameVariables(self::withoutCounters($masked));

            return $isSqlite ? self::withoutRollup($masked) : $masked;
        });
    }

    /**
     * To add up the days of a week, month or year, the records are sorted by a
     * number within their names. Each variable is used right after it is set,
     * and is replaced by its expression.
     */
    private static function withoutNameVariables(string $sql): string
    {
        // The number is taken from text: what stands in for a missing one is text as well
        $sql = str_replace(', -1, @idsubtable )', ", '-1', @idsubtable )", $sql);

        foreach (self::NAME_VARIABLES as $variable) {
            while (preg_match('/\(' . $variable . '\s*:=\s*' . self::EXPRESSION . '\)/', $sql, $m, \PREG_OFFSET_CAPTURE) === 1) {
                $value = '(' . $m[1][0] . ')';
                $after = substr($sql, $m[0][1] + \strlen($m[0][0]));
                // The variable has this value until it is set again
                $next = strpos($after, '(' . $variable . ' :=');
                $scope = $next === false ? $after : substr($after, 0, $next);
                $sql = substr($sql, 0, $m[0][1]) . $value . str_replace($variable, $value, $scope) . substr($after, \strlen($scope));
            }
        }

        return $sql;
    }

    /**
     * To keep the first rows of a report and add up the others, the rows of a
     * sorted subquery are counted up to a limit:
     *
     *     SELECT ..., CASE WHEN @counter = 9 THEN 9 ELSE @counter:=@counter+1 END AS counter
     *     FROM ( SELECT @counter:=0 ) initCounter, ( ... ORDER BY ... ) actualQuery
     */
    private static function withoutCounters(string $sql): string
    {
        $sql = preg_replace_callback(
            '/\bFROM\s+(?:\(\s*SELECT @counter\w*\s*:=\s*0\s*\)\s*initCounter\w*\s*,\s*)+\(' . self::EXPRESSION . '\)\s*actualQuery\b/',
            static fn(array $m): string => 'FROM (SELECT sorted.*, ROW_NUMBER() OVER () AS row_position FROM (' . self::sortedByAction($m[1]) . ') AS sorted) AS actualQuery',
            $sql,
            -1,
            $count,
        );

        return $count === 0 || $sql === null ? (string) $sql : (string) preg_replace_callback(
            '/\bCASE\b((?:(?!\b(?:CASE|END)\b).)*@counter(?:(?!\b(?:CASE|END)\b).)*)\bEND(?=\s+AS\s+counter)/s',
            static fn(array $m): string => self::counted($m[1]),
            $sql,
        );
    }

    /**
     * The actions are sorted by a "name" that they select, and that is in
     * another table of the query as well.
     */
    private static function sortedByAction(string $query): string
    {
        return str_contains($query, 'log_action.name')
            ? (string) preg_replace('/(\bORDER BY\s[^()]*,\s*)(name\b[^(),]*)$/', '$1log_action.$2', $query)
            : $query;
    }

    /**
     * @param string $branches those of the CASE that counts
     */
    private static function counted(string $branches): string
    {
        preg_match_all('/\b(WHEN\b.*?\bTHEN|ELSE)\b(.*?)(?=\bWHEN\b|\bELSE\b|$)/s', $branches, $all, \PREG_SET_ORDER);

        $limit = null;
        $case = '';
        // The branches so far, none of which counts
        $others = '';
        foreach ($all as [, $condition, $result]) {
            if (preg_match('/@counter\w*\s*=\s*(\d+)/', $condition, $m) === 1) {
                $limit = $m[1];

                continue;
            }

            if (str_contains($result, ':=')) {
                $condition = $condition === 'ELSE' ? 'WHEN TRUE THEN' : $condition;
                $result = \sprintf(' LEAST(%s, SUM(CASE %s%s 1 ELSE 0 END) OVER (ORDER BY row_position)) ', $limit, $others, $condition);
            }

            $case .= $condition . $result;
            $others .= $condition . ' 0 ';
        }

        return 'CASE ' . $case . 'END';
    }

    /**
     * Subtotals are groups of fewer columns, in which the others are NULL:
     *
     *     SELECT * FROM ( SELECT a, b, SUM(c) ... GROUP BY a, b WITH ROLLUP ) AS rollupQuery
     */
    private static function withoutRollup(string $sql): string
    {
        return (string) preg_replace_callback(
            '/\(\s*(SELECT\b(?:[^()]|(\((?:[^()]++|(?2))*+\)))*?)\bWITH\s+ROLLUP\s*\)(?=\s*AS\s+rollupQuery\b)/',
            static function (array $m): string {
                $clauses = StatementSplitter::clauses($m[1], ['FROM', 'WHERE', 'GROUP BY']);
                $columns = StatementSplitter::list((string) preg_replace('/^\s*SELECT\s/', '', $clauses['']));
                $groups = StatementSplitter::list($clauses['GROUP BY']);
                $source = ' FROM ' . $clauses['FROM'] . (isset($clauses['WHERE']) ? ' WHERE ' . $clauses['WHERE'] : '');

                $selects = [];
                for ($count = \count($groups); $count >= 0; --$count) {
                    $selects[] = 'SELECT ' . implode(', ', $columns) . $source
                        . ($count > 0 ? ' GROUP BY ' . implode(', ', \array_slice($groups, 0, $count)) : '');

                    // The last group is left out of the next one
                    $name = $count > 0 ? self::columnName($groups[$count - 1]) : null;
                    $columns = array_map(static fn(string $column): string => self::columnName($column) === $name ? 'NULL AS ' . $name : $column, $columns);
                }

                return '(' . implode(' UNION ALL ', $selects) . ')';
            },
            $sql,
        );
    }

    /**
     * @param string $column "name", "table.name" or "expression AS name"
     */
    private static function columnName(string $column): string
    {
        return trim((string) preg_replace('/^.*[\s.]/s', '', trim($column)), '`');
    }
}
