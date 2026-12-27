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
use PhpMyAdmin\SqlParser\Token;
use PhpMyAdmin\SqlParser\TokenType;
use WPPack\Component\Database\Translator\StatementSplitter;

/**
 * Rewrites what MySQL allows in a SELECT and PostgreSQL does not. The result
 * is MySQL's SQL still, and is translated afterwards.
 *
 * - Columns that are neither grouped nor aggregated. WordPress turns
 *   ONLY_FULL_GROUP_BY off, and its archives and meta queries order groups by
 *   such columns. A selected one becomes ANY_VALUE(); groups are ordered by
 *   the highest value for DESC, or else the lowest.
 * - Aliases within HAVING and within the expressions of ORDER BY.
 * - HAVING as a second WHERE, without groups.
 * - DISTINCT with ORDER BY on something that is not selected, which becomes
 *   GROUP BY.
 * - GROUP BY ... WITH ROLLUP, which is GROUP BY ROLLUP (...).
 *
 * Each subquery is rewritten on its own, before the SELECT around it. A
 * UNION is left as it is.
 */
final class SelectNormalizer
{
    private const CLAUSES = [
        'FROM', 'WHERE', 'GROUP BY', 'HAVING', 'ORDER BY', 'LIMIT', 'UNION', 'UNION ALL', 'UNION DISTINCT', 'INTERSECT', 'EXCEPT', 'WINDOW',
        'INTO', 'FOR', 'FOR UPDATE', 'LOCK', 'LOCK IN SHARE MODE', 'PROCEDURE', 'OFFSET',
    ];

    private const REWRITABLE = ['', 'FROM', 'WHERE', 'GROUP BY', 'HAVING', 'ORDER BY', 'LIMIT', 'OFFSET'];

    private const AGGREGATES = [
        'COUNT', 'SUM', 'AVG', 'MIN', 'MAX', 'GROUP_CONCAT', 'ANY_VALUE', 'STD', 'STDDEV', 'STDDEV_POP', 'STDDEV_SAMP', 'VARIANCE', 'VAR_POP',
        'VAR_SAMP', 'BIT_AND', 'BIT_OR', 'BIT_XOR', 'JSON_ARRAYAGG', 'JSON_OBJECTAGG', 'STRING_AGG', 'ARRAY_AGG', 'BOOL_OR', 'BOOL_AND',
    ];

    public function __construct(
        private readonly PostgreSQLQueryTranslator $expressions,
        private readonly TableInspector $inspector,
    ) {}

    public function normalize(string $sql): string
    {
        if (!preg_match('/^\s*SELECT\b/i', $sql)) {
            return $sql;
        }

        return $this->normalizeOne(preg_match('/\(\s*SELECT\b/i', $sql) ? $this->normalizeSubqueries($sql) : $sql);
    }

    /**
     * The subqueries of a statement, each normalized.
     */
    private function normalizeSubqueries(string $sql): string
    {
        $tokens = $this->tokens($sql);
        $result = '';
        for ($i = 0, $count = \count($tokens); $i < $count; ++$i) {
            $next = $i + 1;
            while ($next < $count && $tokens[$next]->type === TokenType::Whitespace) {
                ++$next;
            }
            if ($tokens[$i]->token !== '(' || ($tokens[$next]->keyword ?? null) !== 'SELECT') {
                $result .= $tokens[$i]->token;

                continue;
            }

            $inner = '';
            $depth = 1;
            for ($j = $i + 1; $j < $count; ++$j) {
                $depth += match ($tokens[$j]->token) {
                    '(' => 1,
                    ')' => -1,
                    default => 0,
                };
                if ($depth === 0) {
                    break;
                }
                $inner .= $tokens[$j]->token;
            }
            if ($depth !== 0) {
                return $sql;
            }

            $result .= '(' . $this->withNumbers($this->normalize(trim($inner))) . ')';
            $i = $j;
        }

        return $result;
    }

    /**
     * `SELECT EXISTS (...) AS a`: a condition is a number to the query around
     * the subquery.
     */
    private function withNumbers(string $sql): string
    {
        $clauses = StatementSplitter::clauses($sql, self::CLAUSES);
        if (preg_match('/^SELECT\s+(?!DISTINCT\b)(.+)$/is', $clauses[''], $m) !== 1 || preg_match('/\b(?:EXISTS|IS|IN|LIKE|AND|OR|NOT)\b|[=<>]/i', $m[1]) !== 1) {
            return $sql;
        }

        $items = array_map(function (string $item): string {
            [$expression, $alias] = self::splitAlias($item);

            return $alias !== null && $this->expressions->isCondition($this->tokens($expression)) ? \sprintf('IF(%s, 1, 0) AS %s', $expression, $alias) : $item;
        }, StatementSplitter::list($m[1]));
        $list = implode(', ', $items);

        return $items === StatementSplitter::list($m[1]) ? $sql : 'SELECT ' . $list . substr($sql, \strlen($clauses['']));
    }

    private function normalizeOne(string $sql): string
    {
        if (!preg_match('/^\s*SELECT\b/i', $sql) || !preg_match('/\b(?:GROUP\s+BY|HAVING|ORDER\s+BY|' . implode('|', self::AGGREGATES) . ')\b/i', $sql)) {
            return $sql;
        }

        // PostgreSQL locks no rows that are aggregated in the same query.
        if (preg_match('/^\s*SELECT\s+(COUNT|SUM|MIN|MAX)\s*\(\s*((?:[^()]++|\([^()]*\))+?)\s*\)\s*((?:AS\s+)?(?!FROM\b)[`\w]+)?\s*\bFROM\b(.+)\bFOR\s+UPDATE\s*;?\s*$/is', $sql, $m) && !preg_match('/\bGROUP\s+BY\b|^DISTINCT\b/i', $m[4] . ' ' . $m[2])) {
            return \sprintf('SELECT %s(_v) %s FROM (SELECT %s AS _v FROM%sFOR UPDATE) AS _rows', $m[1], $m[3], $m[2] === '*' ? '1' : $m[2], $m[4]);
        }

        $clauses = StatementSplitter::clauses($sql, self::CLAUSES);
        if (array_diff(array_keys($clauses), self::REWRITABLE) !== []
            || !preg_match('/^SELECT\s+((?:(?:DISTINCT|DISTINCTROW|ALL|HIGH_PRIORITY|STRAIGHT_JOIN|SQL_\w+)\s+)*)(.+)$/is', $clauses[''], $m)) {
            return $sql;
        }

        $original = $clauses;
        $items = array_map(self::splitAlias(...), StatementSplitter::list($m[2]));
        $hasAggregate = $this->hasAggregate($m[2]) || $this->hasAggregate($clauses['HAVING'] ?? '');
        $aliases = $this->aliases($items);

        if (isset($clauses['HAVING'])) {
            if (!isset($clauses['GROUP BY']) && !$hasAggregate) {
                return $this->filterRows($clauses);
            }
            $clauses['HAVING'] = $this->replaceAliases($clauses['HAVING'], $aliases);
        }

        $isDistinct = stripos($m[1], 'DISTINCT') !== false;
        if ($isDistinct && !isset($clauses['GROUP BY']) && !$hasAggregate && $this->ordersByMore($clauses['ORDER BY'] ?? '', $items, $aliases)) {
            $clauses['GROUP BY'] = implode(', ', range(1, \count($items)));
            $clauses = array_merge(...array_map(static fn(string $name): array => isset($clauses[$name]) ? [$name => $clauses[$name]] : [], self::REWRITABLE));
            $m[1] = (string) preg_replace('/\bDISTINCT(?:ROW)?\s+/i', '', $m[1]);
        }

        $isGrouped = isset($clauses['GROUP BY']) || $hasAggregate;
        $tables = $isGrouped ? $this->tables($clauses['FROM'] ?? '') : [];
        $groups = $isGrouped ? $this->groups($clauses['GROUP BY'] ?? '', $items, $aliases, $tables) : [];
        if (isset($clauses['GROUP BY']) && !isset($original['GROUP BY'])) {
            // Nothing says that these are keys.
            $tables = array_filter($tables, fn(string $table): bool => $this->inspector->columns($table) !== []);
        }

        // Groups are distinct if what tells them apart is selected.
        if ($isDistinct && isset($clauses['GROUP BY'])
            && array_diff($groups, array_map(fn(array $item): string => $this->normalized($item[0]), $items), array_keys($aliases)) === []) {
            $m[1] = (string) preg_replace('/\bDISTINCT(?:ROW)?\s+/i', '', $m[1]);
        }

        if ($isGrouped) {
            $list = [];
            foreach ($items as [$expression, $alias, $item]) {
                $columns = str_ends_with($expression, '*') ? $this->expandStar($expression, $groups, $tables, $clauses['FROM'] ?? '') : null;
                if ($columns !== null) {
                    $list[] = $columns;

                    continue;
                }
                $list[] = $this->isDetermined($expression, $groups, $tables) ? $item : \sprintf(
                    'ANY_VALUE(%s)%s',
                    $expression,
                    match (true) {
                        $alias !== null => ' AS ' . $alias,
                        $this->isColumn($expression) => ' AS ' . $this->lastName($expression),
                        default => '',
                    },
                );
            }
            $select = 'SELECT ' . $m[1] . implode(', ', $list);
            $clauses[''] = $this->normalized($select) === $this->normalized($clauses['']) ? $clauses[''] : $select;
        }

        if (isset($clauses['ORDER BY'])) {
            // ORDER BY 'ID' orders by a text, the same for every row. PostgreSQL refuses it.
            $orders = StatementSplitter::list($clauses['ORDER BY']);
            $orders = array_filter($orders, static fn(string $order): bool => preg_match("/^'(?:[^'\\\\]++|\\\\.|'')*+'(?:\s+(?:ASC|DESC))?$/is", $order) !== 1);
            $clauses['ORDER BY'] = implode(', ', array_map(
                fn(string $order): string => $this->order($order, $items, $aliases, $isGrouped ? $groups : null, $tables),
                $orders,
            ));
            if ($orders === []) {
                unset($clauses['ORDER BY']);
            }
        }

        // GROUP BY a WITH ROLLUP adds a row for all groups, which MySQL puts
        // after them.
        if (isset($clauses['GROUP BY']) && preg_match('/^(.+?)\s+WITH\s+ROLLUP$/is', $clauses['GROUP BY'], $rollup)) {
            $clauses['GROUP BY'] = 'ROLLUP (' . $rollup[1] . ')';
            // PostgreSQL takes an alias or a position only on its own, so the
            // groups are written out, which must not repeat a placeholder.
            $list = array_map(function (string $group) use ($items, $aliases, $tables): string {
                $name = strtolower(trim($group, '`\'"'));

                return match (true) {
                    ctype_digit($group) => $items[(int) $group - 1][0] ?? $group,
                    isset($aliases[$name]) && !$this->isColumnOf($name, $tables) => $aliases[$name],
                    default => $group,
                };
            }, StatementSplitter::list($rollup[1]));
            if (!isset($clauses['ORDER BY']) && !str_contains(implode(' ', $list), '?')) {
                $clauses['ORDER BY'] = implode(', ', array_map(static fn(string $group): string => \sprintf('GROUPING(%1$s), (%1$s) IS NOT NULL, %1$s', $group), $list));
                $clauses = array_merge(...array_map(static fn(string $name): array => isset($clauses[$name]) ? [$name => $clauses[$name]] : [], self::REWRITABLE));
            }
        }

        // As it was written, unless something had to change.
        return $clauses === $original ? $sql : $this->join($clauses);
    }

    /**
     * `SELECT a.*, COUNT(*) FROM a GROUP BY b` has the values of one of the
     * rows of each group.
     *
     * @param list<string>          $groups
     * @param array<string, string> $tables
     *
     * @return string|null null when the rows are told apart, or the columns are not known
     */
    private function expandStar(string $star, array $groups, array $tables, string $from): ?string
    {
        $owner = trim(rtrim(substr($star, 0, -1), ". \t\r\n"), '`');
        if ($owner !== '') {
            $tables = array_intersect_key($tables, [$owner => true]);
        } elseif (preg_match('/\(\s*(?:SELECT|WITH)\b/i', $from) === 1) {
            $selected = $this->selectedNames($from);

            return $selected === null || array_diff(array_map(strtolower(...), $selected), $groups) === []
                ? null
                : implode(', ', array_map(static fn(string $name): string => \in_array(strtolower($name), $groups, true) ? "`$name`" : "ANY_VALUE(`$name`) AS `$name`", $selected));
        }

        $list = [];
        $isChanged = false;
        foreach ($tables as $name => $table) {
            $columns = $this->inspector->columns($table);
            if ($columns === []) {
                return null;
            }
            foreach (array_keys($columns) as $column) {
                $qualified = \sprintf('`%s`.`%s`', $name, $column);
                $isDetermined = $this->isDetermined($qualified, $groups, $tables);
                $isChanged = $isChanged || !$isDetermined;
                $list[] = $isDetermined ? $qualified : \sprintf('ANY_VALUE(%s) AS `%s`', $qualified, $column);
            }
        }

        return $isChanged ? implode(', ', $list) : null;
    }

    /**
     * The names that the subquery gives its columns, when it is all of FROM.
     *
     * @return list<string>|null null when they are not known
     */
    private function selectedNames(string $from): ?array
    {
        if (preg_match('/^\s*\(\s*(SELECT\b.+)\)\s*(?:AS\s+)?`?[\w$]+`?\s*$/is', $from, $m) !== 1) {
            return null;
        }

        $clauses = StatementSplitter::clauses($m[1], self::CLAUSES);
        $names = [];
        foreach (StatementSplitter::list((string) preg_replace('/^SELECT\s+(?:(?:DISTINCT|DISTINCTROW|ALL)\s+)?/i', '', $clauses[''])) as $item) {
            [$expression, $alias] = self::splitAlias($item);
            if ($alias === null && !$this->isColumn($expression)) {
                return null;
            }
            $names[] = trim($alias ?? $this->lastName($expression), '`\'" ');
        }

        return array_diff_key($clauses, array_flip(self::REWRITABLE)) === [] && !\in_array('*', $names, true) ? $names : null;
    }

    /**
     * `SELECT id, a + b AS distance FROM t HAVING distance < 10` filters what
     * has been computed.
     *
     * @param array<string, string> $clauses
     */
    private function filterRows(array $clauses): string
    {
        $outer = [
            '' => 'SELECT *',
            'FROM' => '(' . $this->join(array_diff_key($clauses, ['HAVING' => 0, 'ORDER BY' => 0, 'LIMIT' => 0, 'OFFSET' => 0])) . ') AS `_rows`',
            'WHERE' => $this->unqualify($clauses['HAVING']),
        ];
        if (isset($clauses['ORDER BY'])) {
            $outer['ORDER BY'] = $this->unqualify($clauses['ORDER BY']);
        }
        foreach (['LIMIT', 'OFFSET'] as $keyword) {
            if (isset($clauses[$keyword])) {
                $outer[$keyword] = $clauses[$keyword];
            }
        }

        return $this->join($outer);
    }

    /**
     * @param array<string, string> $clauses
     */
    private function join(array $clauses): string
    {
        $sql = '';
        foreach ($clauses as $keyword => $clause) {
            $sql .= ($keyword === '' ? '' : ' ' . $keyword . ' ') . $clause;
        }

        return $sql;
    }

    /**
     * @param list<array{string, ?string, string}> $items
     * @param array<string, string>                $aliases
     * @param list<string>|null                    $groups  null when the rows are not grouped
     * @param array<string, string>                $tables
     */
    private function order(string $order, array $items, array $aliases, ?array $groups, array $tables): string
    {
        $isDescending = preg_match('/\sDESC$/i', $order) === 1;
        $expression = (string) preg_replace('/\s+(?:ASC|DESC)$/i', '', $order);

        // An alias or the number of a column stands for a selected value.
        if (ctype_digit($expression) || isset($aliases[$this->normalized($expression)])) {
            return $order;
        }
        foreach ($items as [$selected, $alias]) {
            if ($this->normalized($selected) === $this->normalized($expression) && ($alias === null || $groups === null)
                && ($groups === null || $this->isDetermined($expression, $groups, $tables) || !str_contains($expression, '.'))) {
                return $order;
            }
        }

        $expression = $this->replaceAliases($expression, $aliases);
        if ($groups === null || $this->isDetermined($expression, $groups, $tables)) {
            return $expression . ($isDescending ? ' DESC' : (preg_match('/\sASC$/i', $order) ? ' ASC' : ''));
        }

        if ($this->expressions->isCondition($this->tokens($expression))) {
            $expression = 'IF(' . $expression . ', 1, 0)';
        }

        return $isDescending ? 'MAX(' . $expression . ') DESC' : 'MIN(' . $expression . ')';
    }

    /**
     * @param list<array{string, ?string, string}> $items
     * @param array<string, string>                $aliases
     */
    private function ordersByMore(string $orders, array $items, array $aliases): bool
    {
        $selected = [];
        foreach ($items as [$expression]) {
            if (str_ends_with($expression, '*')) {
                return false;
            }
            $selected[] = $this->normalized($expression);
            if ($this->isColumn($expression)) {
                $selected[] = $this->normalized($this->lastName($expression));
            }
        }

        foreach (StatementSplitter::list($orders) as $order) {
            $expression = $this->normalized((string) preg_replace('/\s+(?:ASC|DESC)$/i', '', $order));
            if (!ctype_digit($expression) && !isset($aliases[$expression]) && !\in_array($expression, $selected, true)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Whether an expression has one value for each group.
     *
     * @param list<string>          $groups
     * @param array<string, string> $tables
     */
    private function isDetermined(string $expression, array $groups, array $tables): bool
    {
        if (\in_array($this->normalized($expression), $groups, true) || $this->hasAggregate($expression) || preg_match('/\)\s*OVER\b/i', $expression)) {
            return true;
        }

        foreach ([...$this->columns($expression), ...$this->outerColumns($expression, $tables)] as $column) {
            if (!\in_array($column, $groups, true)
                && !\in_array($this->lastName($column), array_map($this->lastNameIfPlain(...), $groups, array_fill(0, \count($groups), $column)), true)
                && !$this->isKeyGrouped($column, $groups, $tables)) {
                return false;
            }
        }

        return true;
    }

    /**
     * The grouped column that a name with or without its table means.
     */
    private function lastNameIfPlain(string $group, string $column): ?string
    {
        return $this->isColumn($group) && str_contains($group, '.') !== str_contains($column, '.') ? $this->lastName($group) : null;
    }

    /**
     * A table grouped by its primary key has one row in each group.
     *
     * @param list<string>          $groups
     * @param array<string, string> $tables
     */
    private function isKeyGrouped(string $column, array $groups, array $tables): bool
    {
        $owner = str_contains($column, '.') ? substr($column, 0, (int) strrpos($column, '.')) : null;
        $candidates = [];
        foreach ($tables as $name => $table) {
            $columns = array_change_key_case($this->inspector->columns($table));
            if ($owner !== null ? strcasecmp($name, $owner) === 0 : ($columns === [] || isset($columns[$column]))) {
                $candidates[$name] = $table;
            }
        }

        foreach ($candidates as $name => $table) {
            $key = $this->inspector->rowKey($table);
            $grouped = array_filter(array_map(
                fn(string $group): ?string => $this->isColumn($group) && (!str_contains($group, '.') || str_starts_with($group, strtolower($name) . '.')) ? $this->lastName($group) : null,
                $groups,
            ));
            // Without a description of the table, it is taken to be grouped
            // by its key.
            if ($grouped !== [] && ($key === ['ctid'] ? $this->inspector->columns($table) === [] : array_diff(array_map('strtolower', $key), $grouped) === [])) {
                return true;
            }
        }

        return false;
    }

    /**
     * A name in GROUP BY is that of a column of the tables before it is an
     * alias, in MySQL as in PostgreSQL.
     *
     * @param list<array{string, ?string, string}> $items
     * @param array<string, string>                $aliases
     * @param array<string, string>                $tables
     *
     * @return list<string>
     */
    private function groups(string $clause, array $items, array $aliases, array $tables): array
    {
        $groups = [];
        foreach (StatementSplitter::list((string) preg_replace('/\s+WITH\s+ROLLUP$/i', '', $clause)) as $group) {
            $group = (string) preg_replace('/\s+(?:ASC|DESC)$/i', '', $group);
            $groups[] = $this->normalized(ctype_digit($group) ? $items[(int) $group - 1][0] ?? $group : $group);
            if (isset($aliases[$this->normalized($group)]) && !$this->isColumnOf($this->normalized($group), $tables)) {
                $groups[] = $this->normalized($aliases[$this->normalized($group)]);
            }
        }

        return $groups;
    }

    /**
     * @param array<string, string> $tables
     */
    private function isColumnOf(string $name, array $tables): bool
    {
        foreach ($tables as $table) {
            if (isset(array_change_key_case($this->inspector->columns($table))[$name])) {
                return true;
            }
        }

        return false;
    }

    /**
     * The tables by the name they have in the query. Those of information_schema
     * are left out: they are subqueries once translated, without a key that
     * determines the other columns of a group.
     *
     * @return array<string, string>
     */
    private function tables(string $from): array
    {
        $tables = [];
        $id = '(`[^`]+`|[\w$]+)';
        // A subquery is no table, and what is in it are not those of this query
        $from = (string) preg_replace('/\(\s*(?:SELECT|WITH)\b(?:[^()]++|(\((?:[^()]++|(?1))*\)))*\)/i', '(SELECT)', (string) preg_replace("/'(?:[^'\\\\]|\\\\.|'')*'/s", "''", $from));
        foreach (preg_split('/,|\b(?:STRAIGHT_)?JOIN\b/i', $from) ?: [] as $reference) {
            if (preg_match("/^[\\s(]*(?!SELECT\\))(?:$id\\s*\\.\\s*)?$id(?:\\s+(?:AS\\s+)?$id)?/i", $reference, $m) && strcasecmp(trim($m[1], '`'), 'information_schema') !== 0) {
                $name = isset($m[3]) && !preg_match('/^(?:ON|USING|LEFT|RIGHT|INNER|CROSS|NATURAL|USE|FORCE|IGNORE)$/i', $m[3]) ? $m[3] : $m[2];
                $tables[trim($name, '`')] = trim($m[2], '`');
            }
        }

        return $tables;
    }

    /**
     * @internal
     *
     * @return array{string, ?string, string} the expression, its alias as written, and both
     */
    public static function splitAlias(string $item): array
    {
        $name = '(`[^`]+`|\'[^\']+\'|"[^"]+"|[A-Za-z_$][\w$]*)';
        if (preg_match("/^(.+)\\s+AS\\s+$name$/is", $item, $m) || preg_match("/^(.*[\\w)`'\"])\\s+$name$/s", $item, $m)) {
            if (strcasecmp($m[2], 'END') !== 0 && !preg_match('/\b(?:AND|OR|NOT|IS|LIKE|IN|DIV|MOD|REGEXP|BINARY|INTERVAL|COLLATE|AS|ELSE|THEN|BETWEEN)$/i', $m[1])) {
                return [$m[1], $m[2], $item];
            }
        }

        return [$item, null, $item];
    }

    /**
     * @param list<array{string, ?string, string}> $items
     *
     * @return array<string, string> expressions by normalized alias
     */
    private function aliases(array $items): array
    {
        $aliases = [];
        foreach ($items as [$expression, $alias]) {
            if ($alias !== null) {
                $aliases[strtolower(trim($alias, '`\'"'))] = $expression;
            }
        }

        return $aliases;
    }

    /**
     * @param array<string, string> $aliases
     */
    private function replaceAliases(string $sql, array $aliases): string
    {
        $tokens = $this->tokens($sql);
        $result = '';
        foreach ($tokens as $i => $token) {
            $name = strtolower(trim($token->token, '`'));
            $expression = PostgreSQLFunctionTranslator::isName([$token]) && ($tokens[$i - 1]->token ?? '') !== '.' && !\in_array($tokens[$i + 1]->token ?? '', ['.', '('], true)
                ? $aliases[$name] ?? null
                : null;
            // A placeholder cannot be repeated.
            $result .= $expression === null || str_contains($expression, '?') || $this->normalized($expression) === $name
                ? $token->token
                : ($this->isColumn($expression) ? $expression : '(' . $expression . ')');
        }

        return $result;
    }

    private function unqualify(string $sql): string
    {
        $tokens = $this->tokens($sql);
        $result = '';
        foreach ($tokens as $i => $token) {
            if ($token->token !== '.' && ($tokens[$i + 1]->token ?? '') !== '.') {
                $result .= $token->token;
            }
        }

        return $result;
    }

    private function hasAggregate(string $sql): bool
    {
        $tokens = array_values(array_filter($this->tokens($sql), static fn(Token $t): bool => $t->type !== TokenType::Whitespace));
        $depth = 0;
        foreach ($tokens as $i => $token) {
            // Those of a subquery are its own.
            if ($token->token === '(' && \in_array($tokens[$i + 1]->keyword ?? null, ['SELECT', 'WITH'], true)) {
                $depth = 1;
            } elseif ($depth > 0) {
                $depth += match ($token->token) {
                    '(' => 1,
                    ')' => -1,
                    default => 0,
                };
            } elseif (($tokens[$i + 1]->token ?? '') === '(' && $token->type !== TokenType::String && \in_array(strtoupper($token->token), self::AGGREGATES, true)
                && !$this->isWindow($tokens, $i + 1)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Whether the parenthesis at $start is followed by OVER.
     *
     * @param list<Token> $tokens
     */
    private function isWindow(array $tokens, int $start): bool
    {
        $depth = 0;
        for ($i = $start, $count = \count($tokens); $i < $count; ++$i) {
            $depth += match ($tokens[$i]->token) {
                '(' => 1,
                ')' => -1,
                default => 0,
            };
            if ($depth === 0) {
                return strcasecmp($tokens[$i + 1]->token ?? '', 'OVER') === 0;
            }
        }

        return false;
    }

    /**
     * @return list<string> the columns in an expression, normalized; none for `*`, which is not understood
     */
    private function columns(string $sql): array
    {
        if (preg_match('/(?:^|\.)\s*\*$/', $sql) || preg_match('/\(\s*SELECT\b/i', $sql)) {
            return [];
        }

        $tokens = array_values(array_filter($this->tokens($sql), static fn(Token $t): bool => $t->type !== TokenType::Whitespace));
        $columns = [];
        $name = '';
        foreach ($tokens as $i => $token) {
            if ($token->token === '.' && $name !== '') {
                $name .= '.';
            } elseif (PostgreSQLFunctionTranslator::isName([$token]) && ($tokens[$i + 1]->token ?? '') !== '('
                && !($token->type === TokenType::Keyword && $name === '' && PostgreSQLFunctionTranslator::isUnit($token))) {
                $name .= strtolower(trim($token->token, '`'));
            } else {
                $name = '';
            }
            if ($name !== '' && !str_ends_with($name, '.') && ($tokens[$i + 1]->token ?? '') !== '.') {
                $columns[] = $name;
                $name = '';
            }
        }

        return $columns;
    }

    /**
     * The columns of the tables given that a subquery in an expression refers
     * to, normalized: `(SELECT MAX(d) FROM t2 WHERE t2.a = t1.a)` depends on t1.a.
     *
     * @param array<string, string> $tables by alias
     *
     * @return list<string>
     */
    private function outerColumns(string $sql, array $tables): array
    {
        if (!preg_match('/\(\s*SELECT\b/i', $sql)) {
            return [];
        }

        $owners = array_change_key_case(array_flip(array_keys($tables)));
        $columns = [];
        $id = '(?:`[^`]+`|[A-Za-z_$][\w$]*)';
        preg_match_all("/(?<![\\w$.`])($id)\\s*\\.\\s*($id)(?!\\s*[.(])/", (string) preg_replace("/'(?:[^'\\\\]|\\\\.|'')*'/s", "''", $sql), $matches, \PREG_SET_ORDER);
        foreach ($matches as $m) {
            $owner = strtolower(trim($m[1], '`'));
            if (isset($owners[$owner])) {
                $columns[] = $owner . '.' . strtolower(trim($m[2], '`'));
            }
        }

        return $columns;
    }

    private function isColumn(string $sql): bool
    {
        return preg_match('/^(?:(?:`[^`]+`|[\w$]+)\s*\.\s*)*(?:`[^`]+`|[A-Za-z_$][\w$]*)$/', $sql) === 1;
    }

    private function lastName(string $column): string
    {
        $parts = explode('.', $column);

        return trim((string) end($parts));
    }

    private function normalized(string $sql): string
    {
        $result = '';
        foreach ($this->tokens($sql) as $token) {
            $result .= match ($token->type) {
                TokenType::Whitespace => '',
                TokenType::String => $token->token,
                default => strtolower(trim($token->token, '`')),
            };
        }

        return $result;
    }

    /**
     * @return list<Token>
     */
    private function tokens(string $sql): array
    {
        return array_values(array_filter(
            (new Lexer($sql))->list->tokens,
            static fn(Token $t): bool => !\in_array($t->type, [TokenType::Comment, TokenType::Delimiter], true),
        ));
    }
}
