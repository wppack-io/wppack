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

namespace WPPack\Component\Database\Translator;

/**
 * Rewrites a user variable that collects the descendants of a row to a
 * recursive query, still in MySQL's SQL:
 *
 *     SELECT * FROM (SELECT * FROM comments) c, (SELECT @pv := 5) AS init
 *     WHERE FIND_IN_SET(c.parent, @pv) AND LENGTH(@pv := CONCAT(@pv, ',', c.id))
 *
 * MySQL adds the ID of each row it finds to the list as it reads the rows, and
 * so finds only descendants read after their parent; the recursive query finds
 * them all. The column of the variable, `@pv := 5`, is kept; when the start
 * is bound, it is named `@pv`.
 */
final class TreeWalker
{
    private const NAME = '`?\w+`?';

    public static function rewrite(string $sql): string
    {
        if (!str_contains($sql, ':=') || stripos($sql, 'FIND_IN_SET') === false) {
            return $sql;
        }

        // A string, a quoted name or a comment is hidden: one can hold `@`,
        // `ORDER` or a parenthesis.
        return LiteralMasker::apply($sql, self::walked(...));
    }

    /**
     * @param array<string, string> $masks
     */
    private static function walked(string $sql, array $masks): string
    {
        $name = self::NAME;
        $column = "(?:$name\\s*\\.\\s*)?$name";
        $pattern = "/^\\s*SELECT\\s+(?<columns>.+?)\\s+FROM\\s+(?<table>\\((?:[^()']++|'[^']*'|(?&table))*\\)|$name)\\s*(?:AS\\s+)?(?<alias>$name)\\s*,"
            . "\\s*\\(\\s*SELECT\\s+(?<init>@(?<var>\\w+)\\s*:=\\s*(?<start>\\d+|'\\w+'|\\?))\\s*\\)\\s*(?:AS\\s+)?$name"
            . "\\s+WHERE\\s+FIND_IN_SET\\s*\\(\\s*(?<parent>$column)\\s*,\\s*@\\k<var>\\s*\\)"
            . "\\s+AND\\s+LENGTH\\s*\\(\\s*@\\k<var>\\s*:=\\s*CONCAT\\s*\\(\\s*@\\k<var>\\s*,\\s*(?<comma>'\\w+')\\s*,\\s*(?<id>$column)\\s*\\)\\s*\\)"
            . "(?<rest>[^@]*)$/is";
        if (preg_match($pattern, $sql, $m) !== 1
            || ($masks[$m['comma']] ?? null) !== "','"
            || (str_starts_with($m['start'], "'") && preg_match("/^'[\\d,\\s]*'$/", $masks[$m['start']] ?? '') !== 1)) {
            return $sql;
        }

        // The start is bound once, where it was: the table and the columns
        // come before it, and are written twice or after it.
        // ... AND LENGTH(...) OR b: the OR would take in the walk.
        if (str_contains($m['table'], '?') || str_contains($m['columns'], '?') || preg_match('/^\s*OR\b/i', $m['rest'])) {
            return $sql;
        }

        $alias = $m['alias'];
        $parent = self::column($m['parent']);
        $id = self::column($m['id']);
        $rest = rtrim($m['rest'], " \t\n\r;");
        if (!preg_match('/\b(?:ORDER|GROUP|LIMIT)\b/i', $rest)) {
            // In the order MySQL reads them.
            $rest .= " ORDER BY $alias.$id";
        }

        return \sprintf(
            'WITH RECURSIVE _seed AS (SELECT CONCAT(%7$s, \'\') AS _start),'
            . ' _tree AS (SELECT %2$s.* FROM %1$s %2$s WHERE FIND_IN_SET(%2$s.%3$s, (SELECT _start FROM _seed)) > 0'
            . ' UNION SELECT %2$s.* FROM %1$s %2$s JOIN _tree ON %2$s.%3$s = _tree.%4$s)'
            . ' SELECT %5$s FROM (SELECT _tree.*, (SELECT _start FROM _seed) AS `%6$s` FROM _tree) AS %2$s WHERE 1%8$s',
            $m['table'],
            $alias,
            $parent,
            $id,
            $m['columns'],
            // A placeholder in a name would be counted as one.
            $m['start'] === '?' ? '@' . $m['var'] : $m['init'],
            $m['start'],
            $rest,
        );
    }

    /**
     * The name of a column without its table.
     */
    private static function column(string $name): string
    {
        $parts = explode('.', $name);

        return trim($parts[\count($parts) - 1]);
    }
}
