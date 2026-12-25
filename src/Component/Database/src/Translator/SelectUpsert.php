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

use PhpMyAdmin\SqlParser\Lexer;
use PhpMyAdmin\SqlParser\TokenType;

/**
 * The parts of `INSERT ... SELECT ... FROM a ON DUPLICATE KEY UPDATE b = a.c`,
 * where the update uses the tables of the SELECT. Other engines only know
 * the row to insert there, so what the update uses is read with the rows.
 *
 * All of it is MySQL text, for the translators of the engines.
 *
 * @internal
 */
final readonly class SelectUpsert
{
    private const IDENTIFIER = '(?:`[^`]+`|"[^"]+"|[A-Za-z_][\w$]*)';

    /**
     * @param string                $read        a SELECT of the values to insert, and of what the update uses
     * @param array<string, string> $columns     what $read calls the value of each column to insert
     * @param array<string, string> $assignments the new value of each column to update, computed from what $read returns and from the row that is there
     */
    private function __construct(
        public string $read,
        public array $columns,
        public array $assignments,
    ) {}

    /**
     * @param list<string> $names   the columns to insert
     * @param list<string> $aliases the names that the tables of the SELECT go by
     *
     * @return self|null null when the update does not use the tables, or the statement is not understood
     */
    public static function parse(array $names, string $select, string $updates, array $aliases): ?self
    {
        $clauses = StatementSplitter::clauses($select, ['FROM', 'UNION', 'UNION ALL', 'UNION DISTINCT']);
        if (\count($clauses) !== 2 || !isset($clauses['FROM']) || preg_match('/^(SELECT\s+(?:(?:DISTINCT|ALL|STRAIGHT_JOIN)\s+)*)(.+)$/is', $clauses[''], $m) !== 1) {
            return null;
        }

        $items = StatementSplitter::list($m[2]);
        if (\count($items) !== \count($names)) {
            return null;
        }

        $columns = $rows = $used = $assignments = [];
        foreach ($items as $i => $item) {
            $columns[$names[$i]] = '_c' . $i;
            $rows[] = preg_replace('/\s+AS\s+' . self::IDENTIFIER . '$/i', '', $item) . ' AS _c' . $i;
        }

        foreach (StatementSplitter::list($updates) as $update) {
            if (preg_match('/^(?:' . self::IDENTIFIER . '\s*\.\s*)?(' . self::IDENTIFIER . ')\s*=\s*(.+)$/s', $update, $assignment) !== 1) {
                return null;
            }
            $assignments[self::unquote($assignment[1])] = self::withReadColumns($assignment[2], array_map('strtolower', $aliases), $columns, $used);
        }

        if ($used === []) {
            return null;
        }

        foreach ($used as $name => $as) {
            $rows[] = $name . ' AS ' . $as;
        }

        return new self($m[1] . implode(', ', $rows) . ' FROM ' . $clauses['FROM'], $columns, $assignments);
    }

    /**
     * Puts the columns that the rows are read with in the place of `alias.a`
     * and VALUES(a).
     *
     * @param list<string>          $aliases
     * @param array<string, string> $columns by the name of the column to insert
     * @param array<string, string> $used    by the name in the SELECT
     */
    private static function withReadColumns(string $expression, array $aliases, array $columns, array &$used): string
    {
        $tokens = array_values(array_filter((new Lexer($expression))->list->tokens, static fn($token): bool => $token->type !== TokenType::Delimiter && $token->type !== TokenType::Comment));
        $result = '';

        for ($i = 0, $count = \count($tokens); $i < $count; ++$i) {
            $token = $tokens[$i];
            $rest = $token->type === TokenType::String || str_ends_with($result, '.')
                ? ''
                : implode('', array_map(static fn($t): string => $t->token, \array_slice($tokens, $i, 8)));

            if (preg_match('/^VALUES\s*\(\s*(' . self::IDENTIFIER . ')\s*\)/i', $rest, $m) === 1 && isset($columns[self::unquote($m[1])])) {
                $result .= $columns[self::unquote($m[1])];
            } elseif (preg_match('/^(' . self::IDENTIFIER . ')\s*\.\s*(' . self::IDENTIFIER . ')/', $rest, $m) === 1 && \in_array(strtolower(self::unquote($m[1])), $aliases, true)) {
                $result .= $used[$m[0]] ??= '_x' . \count($used);
            } else {
                $result .= $token->token;

                continue;
            }

            for ($length = \strlen($tokens[$i]->token); $length < \strlen($m[0]); $length += \strlen($tokens[$i]->token)) {
                ++$i;
            }
        }

        return $result;
    }

    private static function unquote(string $identifier): string
    {
        return trim($identifier, '`"');
    }
}
