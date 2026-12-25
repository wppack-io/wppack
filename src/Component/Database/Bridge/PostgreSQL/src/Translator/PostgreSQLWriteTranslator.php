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
use WPPack\Component\Database\Bridge\PostgreSQL\NumericText;
use WPPack\Component\Database\Bridge\PostgreSQL\PostgreSQLDriver;
use WPPack\Component\Database\Exception\UnsupportedFeatureException;
use WPPack\Component\Database\Translator\StatementSplitter;

/**
 * Translates INSERT, REPLACE, UPDATE and DELETE as MySQL has them.
 *
 * - Statements over several tables, or with LIMIT, pick their rows by primary
 *   key (ctid where none is known) in a query of their own. That query keeps
 *   the joins as they were written, outer joins included.
 * - ON DUPLICATE KEY UPDATE and REPLACE need one unique key as the target of
 *   ON CONFLICT, which is read from the table.
 * - INSERT returns the generated ID, see PostgreSQLDriver::INSERT_ID_COLUMN.
 *
 * Placeholders keep their order, because they are bound by position.
 *
 * @phpstan-import-type Key from TableInspector
 */
final class PostgreSQLWriteTranslator
{
    private const IDENTIFIER = '(?:`[^`]+`|"[^"]+"|[\w$]+)';

    private const TEXT_FUNCTION = '/^(?:CONCAT(?:_WS)?|MD5|SHA[12]?|LOWER|UPPER|HEX|REPLACE|SUBSTR(?:ING)?|LEFT|RIGHT)\s*\(.*\)$/is';

    private const MODIFIERS = '(?:(?:LOW_PRIORITY|HIGH_PRIORITY|DELAYED|QUICK|IGNORE)\s+)*';

    public function __construct(
        private readonly PostgreSQLQueryTranslator $expressions,
        private readonly TableInspector $inspector = new TableInspector(),
    ) {}

    /**
     * @return list<string>|null null when $sql is not a statement this class handles
     */
    public function translate(string $sql): ?array
    {
        $sql = rtrim(trim($sql), "; \t\r\n");

        return match (true) {
            preg_match('/^(?:INSERT|REPLACE)\b/i', $sql) === 1 => $this->insert($sql),
            preg_match('/^UPDATE\b/i', $sql) === 1 => [$this->update($sql)],
            preg_match('/^DELETE\b/i', $sql) === 1 => [$this->delete($sql)],
            default => null,
        };
    }

    // ── DELETE ──

    private function delete(string $sql): string
    {
        $clauses = StatementSplitter::clauses(
            (string) preg_replace('/^DELETE\s+' . self::MODIFIERS . '/i', '', $sql),
            ['FROM', 'WHERE', 'ORDER BY', 'LIMIT'],
        );
        $targets = $clauses[''];
        $references = $clauses['FROM'] ?? '';

        if ($targets === '') {
            $using = StatementSplitter::clauses($references, ['USING']);
            if (isset($using['USING']) && !preg_match('/\bJOIN\b/i', $using[''])) {
                $targets = $using[''];
                $references = $using['USING'];
            }
        }

        if ($targets === '') {
            return $this->deleteFromOne($references, $clauses);
        }

        $tables = $this->tables($references);
        $names = array_map($this->targetName(...), StatementSplitter::list($targets));
        $unknown = array_diff($names, array_keys($tables));
        if ($unknown !== []) {
            if (isset($using['USING'])) {
                // PostgreSQL's own DELETE FROM a USING b, which does not repeat a.
                return $this->expressions->translateFragment($sql);
            }

            throw $this->unsupported($sql, \sprintf('"%s" is not among the tables of this DELETE.', reset($unknown)));
        }

        return $this->deleteFromMany($names, $tables, $references, $clauses['WHERE'] ?? null);
    }

    /**
     * @param array<string, string> $clauses
     */
    private function deleteFromOne(string $reference, array $clauses): string
    {
        $where = $this->rowCondition($reference, $clauses);

        return 'DELETE FROM ' . $this->expressions->translateFragment($reference) . ($where !== null ? ' WHERE ' . $where : '');
    }

    /**
     * @param list<string>          $names
     * @param array<string, string> $tables
     */
    private function deleteFromMany(array $names, array $tables, string $references, ?string $where): string
    {
        $from = ' FROM ' . $this->expressions->translateFragment($references)
            . ($where !== null ? ' WHERE ' . $this->condition($where) : '');

        if (\count($names) === 1) {
            $key = $this->inspector->rowKey($tables[$names[0]]);

            return \sprintf(
                'DELETE FROM %s WHERE %s IN (SELECT %s%s)',
                $this->quote($tables[$names[0]]),
                $this->row($key),
                $this->columns($key, $names[0]),
                $from,
            );
        }

        // The rows are looked up once, before any of them is gone.
        $columns = $deletes = [];
        foreach ($names as $i => $name) {
            $table = $tables[$name];
            $key = $this->inspector->rowKey($table);
            $aliases = [];
            foreach ($key as $j => $column) {
                $aliases[] = $alias = \sprintf('"t%d_%d"', $i, $j);
                $columns[] = \sprintf('%s.%s AS %s', $this->quote($name), $this->quote($column), $alias);
            }
            $deletes[$table][] = 'SELECT ' . implode(', ', $aliases) . ' FROM "_targets"';
        }

        $statements = [];
        foreach ($deletes as $table => $selects) {
            $statements[] = \sprintf(
                'DELETE FROM %s WHERE %s IN (%s)',
                $this->quote((string) $table),
                $this->row($this->inspector->rowKey((string) $table)),
                implode(' UNION ALL ', $selects),
            );
        }

        $last = array_pop($statements);
        $with = ['"_targets" AS MATERIALIZED (SELECT ' . implode(', ', $columns) . $from . ')'];
        foreach ($statements as $i => $statement) {
            $with[] = \sprintf('"_deleted_%d" AS (%s)', $i, $statement);
        }

        return 'WITH ' . implode(', ', $with) . ' ' . $last;
    }

    // ── UPDATE ──

    private function update(string $sql): string
    {
        $clauses = StatementSplitter::clauses(
            (string) preg_replace('/^UPDATE\s+' . self::MODIFIERS . '/i', '', $sql),
            ['SET', 'WHERE', 'ORDER BY', 'LIMIT'],
        );
        $references = $clauses[''];
        $set = $clauses['SET'] ?? '';

        if ($set === '' || preg_match('/^ONLY\b/i', $references)) {
            return $this->expressions->translateFragment($sql);
        }

        $isJoin = \count(StatementSplitter::list($references)) > 1
            || \count($this->tables($references)) > 1
            // UPDATE a JOIN (SELECT ...) AS b
            || preg_match('/\bJOIN\b/i', (string) preg_replace('/\((?:[^()]++|(?0))*\)/', '', $references)) === 1;

        if ($isJoin) {
            return $this->updateJoin($sql, $references, $set, $clauses['WHERE'] ?? null);
        }

        // PostgreSQL's columns to set have no qualifier.
        $id = self::IDENTIFIER;

        // UPDATE a SET position = (@n := @n + 1) ORDER BY position
        $key = str_contains($set, ':=') ? $this->inspector->rowKey($this->unquote($references)) : [];
        if (preg_match("/^(?:$id\s*\.\s*)?($id)\s*=\s*\(?\s*@(\w+)\s*:=\s*@\\2\s*\+\s*(\d+)\s*\)?$/", $set, $m) && \count($key) === 1 && $key !== ['ctid'] && !isset($clauses['LIMIT'])) {
            // ORDER BY FIELD(ID, ?, ?) after WHERE ID IN (?, ?): the order is
            // computed after the rows are found, to keep the placeholders in
            // their order.
            if (str_contains($clauses['ORDER BY'] ?? '', '?') && str_contains($clauses['WHERE'] ?? '', '?') && preg_match("/($id)\s*$/", $references, $alias) === 1) {
                $orders = [];
                $expressions = [];
                foreach (StatementSplitter::list((string) $clauses['ORDER BY']) as $i => $order) {
                    $direction = preg_match('/\s+(ASC|DESC)$/i', $order, $parts) === 1 ? ' ' . $parts[1] : '';
                    $orders[] = '_o._o' . $i . $direction;
                    $expressions[] = substr($order, 0, \strlen($order) - \strlen($parts[0] ?? '')) . ' AS _o' . $i;
                }

                return $this->update(\sprintf(
                    'UPDATE %1$s INNER JOIN (SELECT %2$s.%3$s AS _key, ROW_NUMBER() OVER (ORDER BY %4$s) * %5$d AS _number FROM (SELECT * FROM %1$s WHERE %6$s) AS %2$s'
                    . ' CROSS JOIN LATERAL (SELECT %7$s) AS _o) AS _counted ON %2$s.%3$s = _counted._key SET %2$s.%8$s = _counted._number',
                    $references,
                    $alias[1],
                    '`' . $key[0] . '`',
                    implode(', ', $orders),
                    $m[3],
                    $clauses['WHERE'],
                    implode(', ', $expressions),
                    $m[1],
                ));
            }

            return $this->update(\sprintf(
                'UPDATE %1$s INNER JOIN (SELECT %2$s AS _key, ROW_NUMBER() OVER (%3$s) * %4$d AS _number FROM %1$s%5$s) AS _counted ON %1$s.%2$s = _counted._key SET %1$s.%6$s = _counted._number',
                $references,
                '`' . $key[0] . '`',
                isset($clauses['ORDER BY']) ? 'ORDER BY ' . $clauses['ORDER BY'] : '',
                $m[3],
                isset($clauses['WHERE']) ? ' WHERE ' . $clauses['WHERE'] : '',
                $m[1],
            ));
        }

        $known = preg_match('/=\s*(?:(?:\'\'|""|NULL)\s*(?:,|$)|(?:CONCAT|MD5|SHA|LOWER|UPPER|HEX|REPLACE|SUBSTR|LEFT|RIGHT))/i', $set) === 1 ? $this->inspector->columns($this->targetName($references)) : [];
        $assignments = array_map(
            function (string $assignment) use ($id, $known): string {
                $assignment = (string) preg_replace("/^(?:$id\s*\.\s*){1,2}($id\s*=)/", '$1', $assignment);

                if ($known === [] || preg_match("/^($id)\s*=\s*(.+)$/s", $assignment, $m) !== 1) {
                    return $assignment;
                }
                $column = $known[$this->unquote($m[1])] ?? null;

                return $m[1] . ' = ' . match (true) {
                    // Out of strict mode MySQL stores the zero of the type
                    strcasecmp(trim($m[2]), 'NULL') === 0 && ($column['notNull'] ?? false) => TableInspector::zeroOf($column['type']) ?? 'NULL',
                    default => $this->typedLiteral($m[2], $column['type'] ?? ''),
                };
            },
            StatementSplitter::list($set),
        );
        $where = $this->rowCondition($references, $clauses);

        return \sprintf(
            'UPDATE %s SET %s%s',
            $this->expressions->translateFragment($references),
            $this->expressions->translateAssignments($assignments),
            $where !== null ? ' WHERE ' . $where : '',
        );
    }

    /**
     * The new values are computed next to the joined rows, where every name
     * means what it means in MySQL, and in the order of the placeholders.
     */
    private function updateJoin(string $sql, string $references, string $set, ?string $where): string
    {
        $tables = $this->tables($references);
        $id = self::IDENTIFIER;
        $target = null;
        $assignments = [];

        foreach (StatementSplitter::list($set) as $assignment) {
            if (!preg_match("/^(?:(?:$id\s*\.\s*)?($id)\s*\.\s*)?($id)\s*=(.+)$/s", $assignment, $m)) {
                throw $this->unsupported($sql, \sprintf('The assignment "%s" could not be parsed.', $assignment));
            }

            $column = $this->unquote($m[2]);
            $name = $m[1] !== '' ? $this->unquote($m[1]) : $this->ownerOf($column, $tables) ?? $target;
            $target ??= $name ?? array_key_first($tables);
            if ($name !== null && $name !== $target) {
                throw $this->unsupported($sql, 'Only one of the joined tables can be updated. Use one UPDATE for each.');
            }
            $assignments[$column] = trim($m[3]);
        }

        if ($target === null || !isset($tables[$target])) {
            throw $this->unsupported($sql, 'The table to update is not among the joined tables.');
        }

        $types = $this->inspector->columns($tables[$target]);
        $values = $setters = [];
        $direct = false;
        foreach ($assignments as $column => $value) {
            $translated = $this->expressions->translateFragment($value);
            $type = $types[$column]['type'] ?? null;

            // An expression has a type, which the column may not take as it
            // is; a lone literal or placeholder takes that of the column.
            if (strcasecmp($value, 'DEFAULT') === 0 || ($type === null && preg_match('/^(?:\?|NULL|-?[\d.]+|\'(?:[^\']|\'\')*\')$/i', $value))) {
                $setters[] = $this->quote($column) . ' = ' . $translated;
                $direct = $direct || $value === '?';

                continue;
            }

            $alias = '"v' . \count($values) . '"';
            $values[] = $translated . ' AS ' . $alias;
            $setters[] = \sprintf('%s = "_source".%s%s', $this->quote($column), $alias, match (true) {
                $type === null => '',
                // Cutting a string to its length is left to the assignment,
                // which reports it.
                str_starts_with($type, 'character') => '::text',
                default => '::' . $type,
            });
        }

        $references = $this->expressions->translateFragment($references);
        if ($direct && (str_contains($references, '?') || str_contains(implode('', $values), '?'))) {
            throw $this->unsupported($sql, 'The placeholders of this UPDATE cannot be kept in order. Put the values of the join condition into WHERE.');
        }

        $key = $this->inspector->rowKey($tables[$target]);
        $keyColumns = $matches = [];
        foreach ($key as $i => $column) {
            $keyColumns[] = \sprintf('%s.%s AS "k%d"', $this->quote($target), $this->quote($column), $i);
            $matches[] = \sprintf('"_target".%s = "_source"."k%d"', $this->quote($column), $i);
        }

        return \sprintf(
            'UPDATE %s AS "_target" SET %s FROM (SELECT %s%s FROM %s%s%s) AS "_source" WHERE %s',
            $this->quote($tables[$target]),
            implode(', ', $setters),
            implode(', ', $keyColumns),
            $values !== [] ? ', "_values".*' : '',
            // A comma binds less than JOIN.
            $values !== [] && \count(StatementSplitter::list($references)) > 1
                ? implode(' CROSS JOIN ', array_map(static fn(string $r): string => preg_match('/\bJOIN\b/i', $r) ? '(' . $r . ')' : $r, StatementSplitter::list($references)))
                : $references,
            $values !== [] ? ' CROSS JOIN LATERAL (SELECT ' . implode(', ', $values) . ') AS "_values"' : '',
            $where !== null ? ' WHERE ' . $this->condition($where) : '',
            implode(' AND ', $matches),
        );
    }

    /**
     * @param array<string, string> $tables
     */
    private function ownerOf(string $column, array $tables): ?string
    {
        foreach ($tables as $name => $table) {
            if (isset($this->inspector->columns($table)[$column])) {
                return $name;
            }
        }

        return null;
    }

    /**
     * WHERE of an UPDATE or DELETE on one table. ORDER BY only matters with
     * LIMIT, which takes a query of its own.
     *
     * @param array<string, string> $clauses
     */
    private function rowCondition(string $reference, array $clauses): ?string
    {
        $where = isset($clauses['WHERE']) ? $this->condition($clauses['WHERE']) : null;
        if (!isset($clauses['LIMIT'])) {
            return $where;
        }

        $name = array_key_first($this->tables($reference)) ?? '';
        $key = $this->inspector->rowKey($this->tables($reference)[$name] ?? '');

        return \sprintf(
            '%s IN (SELECT %s FROM %s%s%s LIMIT %s)',
            $this->row($key),
            implode(', ', array_map($this->quoteKey(...), $key)),
            $this->expressions->translateFragment($reference),
            $where !== null ? ' WHERE ' . $where : '',
            isset($clauses['ORDER BY']) ? ' ORDER BY ' . $this->expressions->translateFragment($clauses['ORDER BY']) : '',
            $clauses['LIMIT'],
        );
    }

    private function condition(string $where): string
    {
        return substr($this->expressions->translateFragment('WHERE ' . $where), \strlen('WHERE '));
    }

    // ── INSERT and REPLACE ──

    /**
     * @return list<string>
     */
    private function insert(string $sql): array
    {
        $id = self::IDENTIFIER;
        $pattern = "/^(INSERT|REPLACE)\s+((?:(?:LOW_PRIORITY|HIGH_PRIORITY|DELAYED)\s+)?(?:IGNORE\s+)?)(?:INTO\s+)?((?:$id\s*\.\s*)?($id))\s*(.*)$/is";
        if (!preg_match($pattern, $sql, $m)) {
            return [$this->expressions->translateFragment($sql)];
        }

        $table = $this->unquote($m[4]);
        $isReplace = strcasecmp($m[1], 'REPLACE') === 0;
        $isIgnore = stripos($m[2], 'IGNORE') !== false;
        [$body, $updates] = $this->splitUpdates($m[5]);
        [$columns, $body] = $this->insertColumns($body);

        if ($columns === null && preg_match('/^SET\b(.+)$/is', $body, $n)) {
            [$columns, $body] = $this->insertSet($sql, $n[1]);
        }

        $known = $this->inspector->columns($table);
        $autoIncrement = $this->inspector->autoIncrementColumn($table);
        $names = $columns !== null ? array_map($this->unquote(...), $columns) : array_keys($known);
        $rowAlias = null;
        $isExplicitId = false;
        $implicit = $columns === null || $columns === [] ? [] : $this->inspector->implicitValues($table, $names);

        if ($columns === [] && preg_match('/^VALUES?\s*\(\s*\)$/i', $body)) {
            $columns = null;
            $names = [];
            $body = 'DEFAULT VALUES';
        } elseif (preg_match('/^VALUES?\b\s*(.+)$/is', $body, $n)) {
            $clauses = StatementSplitter::clauses($n[1], ['AS']);
            $clauses[''] = $this->typedRows($clauses[''], $names, $known);
            $rowAlias = isset($clauses['AS']) ? $this->rowAlias($clauses['AS'], $names) : null;
            $position = $autoIncrement !== null ? array_search($autoIncrement, $names, true) : false;
            [$rows, $isExplicitId] = $position !== false
                ? $this->generateIds($clauses[''], $position, $table, (string) $autoIncrement)
                : [$clauses[''], false];
            $body = 'VALUES ' . $this->expressions->translateFragment($implicit === [] ? $rows : $this->extendRows($rows, $implicit));
        } elseif (preg_match('/^(?:SELECT|WITH|\()/i', $body)) {
            [$body, $updates] = $this->countedRows($table, $names, $body, $updates);
            $upsert = $updates !== null ? $this->selectUpsert($table, $names, $body, $updates, $implicit) : null;
            if ($upsert !== null) {
                return [$upsert];
            }
            [$query, $isExtended] = $this->selectedAs($this->selectedIds($body, $names, $table, $autoIncrement), $names, $known, $implicit);
            $implicit = $isExtended ? $implicit : [];
            $select = $this->expressions->translate($query);
            $body = \count($select) === 1 ? $select[0] : $this->expressions->translateFragment($body);
            $isExplicitId = \in_array($autoIncrement, $names, true);
        } else {
            $body = $this->expressions->translateFragment($body);
            $implicit = [];
        }

        $statement = 'INSERT INTO ' . $this->expressions->translateFragment($m[3])
            . ($columns !== null ? ' (' . implode(', ', [$this->expressions->translateFragment(implode(', ', $columns)), ...array_map($this->quote(...), array_keys($implicit))]) . ')' : '')
            . ' ' . $body;

        // What the caller wrote for PostgreSQL is complete as it is.
        $isNative = preg_match('/\bON\s+CONFLICT\b|\bRETURNING\b/i', (string) preg_replace("/'(?:[^']|'')*'/", "''", $body)) === 1;
        if (!$isNative) {
            $insertedIds = $isExplicitId ? $names : array_values(array_diff($names, [$autoIncrement]));
            $statement .= match (true) {
                $updates !== null => $this->onDuplicateKey($m[3], $table, $insertedIds, $updates, $rowAlias),
                $isReplace => $this->onReplace($table, $names, $insertedIds),
                $isIgnore => ' ON CONFLICT DO NOTHING',
                default => '',
            };

            if ($known !== []) {
                $statement .= \sprintf(
                    ' RETURNING %s AS "%s"',
                    $autoIncrement !== null ? $this->quote($table) . '.' . $this->quote($autoIncrement) : '0',
                    PostgreSQLDriver::INSERT_ID_COLUMN,
                );
            }
        }

        // An ID that is given does not move the sequence, and the next
        // generated one would collide with it.
        return $isExplicitId && $autoIncrement !== null
            ? [$statement, $this->advanceSequence($table, $autoIncrement)]
            : [$statement];
    }

    /**
     * `INSERT INTO t (role, n) SELECT role, 1 FROM users ON DUPLICATE KEY UPDATE n = n + 1`
     * counts the rows of each role. PostgreSQL updates a row once in a
     * statement, so they are counted by the SELECT.
     *
     * @param list<string> $names
     *
     * @return array{string, ?string}
     */
    private function countedRows(string $table, array $names, string $select, ?string $updates): array
    {
        // Each row of a DISTINCT comes once
        if ($updates === null || preg_match('/^SELECT\s+DISTINCT\b/i', $select) === 1 || preg_match('/^(' . self::IDENTIFIER . ')\s*=\s*\1\s*\+\s*(\d+)$/', trim($updates, "; \n"), $m) !== 1) {
            return [$select, $updates];
        }

        $clauses = StatementSplitter::clauses($select, ['FROM', 'WHERE', 'GROUP BY', 'HAVING', 'ORDER BY', 'LIMIT', 'UNION', 'UNION ALL']);
        $counter = $this->unquote($m[1]);
        $key = $this->conflictKey($table, $names, []);
        $items = StatementSplitter::list((string) preg_replace('/^SELECT\s+/i', '', $clauses['']));
        $position = array_search($counter, $names, true);
        if (array_diff(array_keys($clauses), ['', 'FROM', 'WHERE']) !== [] || $position === false || \count($items) !== \count($names)
            || $key === null || array_diff($names, $key, [$counter]) !== [] || SelectNormalizer::splitAlias($items[$position])[0] !== $m[2]) {
            return [$select, $updates];
        }

        $groups = array_diff(range(1, \count($items)), [$position + 1]);
        $items[$position] = 'SUM(' . $m[2] . ')';

        return [
            \sprintf('SELECT %s FROM %s%s GROUP BY %s', implode(', ', $items), $clauses['FROM'] ?? '', isset($clauses['WHERE']) ? ' WHERE ' . $clauses['WHERE'] : '', implode(', ', $groups)),
            \sprintf('%1$s = %1$s + VALUES(%1$s)', $m[1]),
        ];
    }

    /**
     * @param list<string>          $names
     * @param array<string, string> $implicit
     */
    private function selectUpsert(string $table, array $names, string $select, string $updates, array $implicit): ?string
    {
        $from = StatementSplitter::clauses($select, ['FROM', 'WHERE', 'GROUP BY', 'HAVING', 'ORDER BY', 'LIMIT', 'UNION', 'UNION ALL'])['FROM'] ?? '';
        $key = $from !== '' ? $this->conflictKey($table, $names, []) : null;

        return $key !== null
            ? (new SelectUpsertTranslator($this->expressions, $this->inspector))->translate($table, $names, $select, $updates, array_map(strval(...), array_keys($this->tables($from))), $key, $implicit)
            : null;
    }

    /**
     * Gives the literals, placeholders and meta values of INSERT ... SELECT the
     * type of their column, which PostgreSQL only does for VALUES.
     *
     * @param list<string>                        $names
     * @param array<string, array{type: string}> $known
     * @param array<string, string>               $implicit values to select in addition
     *
     * @return array{string, bool} the query, and whether the values were added
     */
    private function selectedAs(string $select, array $names, array $known, array $implicit): array
    {
        $clauses = StatementSplitter::clauses($select, ['FROM', 'UNION', 'UNION ALL', 'UNION DISTINCT']);
        if (\count($clauses) > 2 || isset($clauses['UNION']) || !preg_match('/^(SELECT\s+(?:(?:DISTINCT|ALL)\s+)?)(.+)$/is', $clauses[''], $m)) {
            return [$select, false];
        }

        $items = StatementSplitter::list($m[2]);
        foreach ($items as $i => $item) {
            $type = $known[$names[$i] ?? '']['type'] ?? '';
            [$item] = SelectNormalizer::splitAlias($item);
            if (\in_array($type, ['bigint', 'integer', 'smallint'], true) && $this->expressions->isCondition(array_values(array_filter((new Lexer($item))->list->tokens, static fn(Token $t): bool => !\in_array($t->type, [TokenType::Whitespace, TokenType::Comment, TokenType::Delimiter], true))))) {
                $items[$i] = \sprintf('IF(%s, 1, 0)', $item);

                continue;
            }
            if (!preg_match('/^(?:\?|\'(?:[^\'\\\\]|\\\\.|\'\')*\'|(?:[\w$`]+\.)?[\w$`]+_value`?)$/s', $item)) {
                continue;
            }
            $items[$i] = match (true) {
                \in_array($type, ['bigint', 'integer', 'smallint'], true) => \sprintf('CAST(%s AS SIGNED)', $item),
                str_starts_with($type, 'timestamp') => \sprintf('CAST(%s AS DATETIME)', $item),
                $type === 'bytea' && $item !== '?' => \sprintf('UNHEX(HEX(%s))', $item),
                $item === '?' && ($type === 'text' || str_starts_with($type, 'character')) => 'CAST(? AS CHAR)',
                default => $item,
            };
        }

        // Grouped, a column is left out less often than not understood.
        $isExtended = $implicit !== [] && preg_match('/\bGROUP\s+BY\b/i', $clauses['FROM'] ?? '') !== 1;

        return [
            $m[1] . implode(', ', $isExtended ? [...$items, ...array_values($implicit)] : $items) . (isset($clauses['FROM']) ? ' FROM ' . $clauses['FROM'] : ''),
            $isExtended,
        ];
    }

    /**
     * `VALUES (NULLIF(?, ''))` for a time: PostgreSQL gives a literal or a
     * placeholder the type of its column, but not what a function returns.
     *
     * @param list<string>                        $names
     * @param array<string, array{type: string}> $known
     */
    private function typedRows(string $rows, array $names, array $known): string
    {
        if (!preg_match('/\b(?:NULLIF|IFNULL|COALESCE|IF)\s*\(|[\'"]/i', $rows) && !\in_array('bytea', array_column($known, 'type'), true)) {
            return $rows;
        }

        return implode(', ', array_map(function (string $row) use ($names, $known): string {
            if (!preg_match('/^\((.*)\)$/s', $row, $m)) {
                return $row;
            }

            $values = StatementSplitter::list($m[1]);
            foreach ($values as $i => $value) {
                $type = $known[$names[$i] ?? '']['type'] ?? '';
                $values[$i] = $value = $this->typedLiteral($value, $type);
                if (!preg_match('/^(?:NULLIF|IFNULL|COALESCE|IF)\s*\(.*\)$/is', $value)) {
                    continue;
                }
                $values[$i] = match (true) {
                    \in_array($type, ['bigint', 'integer', 'smallint'], true) => \sprintf('CAST(%s AS SIGNED)', $value),
                    str_starts_with($type, 'timestamp') => \sprintf('CAST(%s AS DATETIME)', $value),
                    $type === 'date' => \sprintf('CAST(%s AS DATE)', $value),
                    default => $value,
                };
            }

            return '(' . implode(', ', $values) . ')';
        }, StatementSplitter::list($rows)));
    }

    /**
     * '' for a number, which MySQL stores as 0, and a number for a binary
     * column, which MySQL stores as text.
     */
    private function typedLiteral(string $value, string $type): string
    {
        if ($type === 'bytea' && is_numeric($value)) {
            return "'$value'";
        }

        // PostgreSQL does not store what a function of text returns as bytes
        if ($type === 'bytea' && preg_match(self::TEXT_FUNCTION, $value) === 1) {
            return \sprintf('UNHEX(HEX(%s))', $value);
        }

        if (preg_match('/^([\'"])([^\'"\\\\]*)\1$/', $value, $m) !== 1) {
            return $value;
        }

        $number = NumericText::encode($m[2], $type);

        return $number === $m[2] ? $value : $number;
    }

    /**
     * @param array<string, string> $values
     */
    private function extendRows(string $rows, array $values): string
    {
        return implode(', ', array_map(
            static fn(string $row): string => str_ends_with($row, ')') ? substr($row, 0, -1) . ', ' . implode(', ', $values) . ')' : $row,
            StatementSplitter::list($rows),
        ));
    }

    /**
     * @return array{string, ?string} the statement without ON DUPLICATE KEY UPDATE, and its assignments
     */
    private function splitUpdates(string $sql): array
    {
        $before = '';
        $depth = 0;
        $tokens = array_values((new Lexer($sql))->list->tokens);

        foreach ($tokens as $i => $token) {
            if ($token->type === TokenType::Operator) {
                $depth += match ($token->token) {
                    '(' => 1,
                    ')' => -1,
                    default => 0,
                };
            }

            if ($depth === 0 && $token->type === TokenType::Keyword && str_starts_with((string) $token->keyword, 'ON')) {
                $rest = implode('', array_map(static fn(Token $t): string => $t->token, \array_slice($tokens, $i)));
                if (preg_match('/^ON\s+DUPLICATE\s+KEY\s+UPDATE\s+(.+)$/is', $rest, $m)) {
                    return [trim($before), $m[1]];
                }
            }

            $before .= $token->type === TokenType::Delimiter ? '' : $token->token;
        }

        return [trim($before), null];
    }

    /**
     * @return array{?list<string>, string} the columns as written, and what follows them
     */
    private function insertColumns(string $body): array
    {
        if (!str_starts_with($body, '(') || preg_match('/^\(\s*(?:SELECT|WITH|\()/i', $body)) {
            return [null, $body];
        }

        return preg_match('/^\(((?:`[^`]*`|"[^"]*"|[^)`"])*)\)\s*(.*)$/s', $body, $m)
            ? [StatementSplitter::list($m[1]), $m[2]]
            : [null, $body];
    }

    /**
     * INSERT ... SET a = 1, b = 2
     *
     * @return array{list<string>, string}
     */
    private function insertSet(string $sql, string $set): array
    {
        $columns = $values = [];
        foreach (StatementSplitter::list($set) as $assignment) {
            if (!preg_match('/^(?:' . self::IDENTIFIER . '\s*\.\s*)?(' . self::IDENTIFIER . ')\s*=(.+)$/s', $assignment, $m)) {
                throw $this->unsupported($sql, \sprintf('The assignment "%s" could not be parsed.', $assignment));
            }
            $columns[] = $m[1];
            $values[] = trim($m[2]);
        }

        return [$columns, 'VALUES (' . implode(', ', $values) . ')'];
    }

    /**
     * NULL and 0 stand for the next ID in MySQL, as does a placeholder bound
     * to one of them: $wpdb->insert() sends 'id' => 0 as one.
     *
     * @return array{string, bool} the rows, and whether any of them brings an ID
     */
    private function generateIds(string $rows, int $position, string $table, string $column): array
    {
        $result = [];
        $isExplicit = false;

        foreach (StatementSplitter::list($rows) as $row) {
            $values = str_starts_with($row, '(') ? StatementSplitter::list(substr($row, 1, -1)) : [];
            if (preg_match('/^(?:NULL|DEFAULT|0|\'0?\')$/i', $values[$position] ?? '')) {
                $values[$position] = 'DEFAULT';
                $row = '(' . implode(', ', $values) . ')';
            } elseif (($values[$position] ?? '') === '?') {
                $values[$position] = \sprintf('COALESCE(NULLIF(CAST(? AS BIGINT), 0), nextval(%s))', $this->sequenceOf($table, $column));
                $row = '(' . implode(', ', $values) . ')';
                $isExplicit = true;
            } else {
                $isExplicit = true;
            }
            $result[] = $row;
        }

        return [implode(', ', $result), $isExplicit];
    }

    /**
     * `INSERT INTO t SELECT 0, ...`, whose 0 or NULL is the next ID as in VALUES.
     *
     * @param list<string> $names
     */
    private function selectedIds(string $select, array $names, string $table, ?string $column): string
    {
        $position = $column !== null ? array_search($column, $names, true) : false;
        $clauses = StatementSplitter::clauses($select, ['FROM', 'UNION', 'UNION ALL', 'UNION DISTINCT']);
        if ($position === false) {
            return $select;
        }

        if (array_intersect_key($clauses, ['UNION' => 1, 'UNION ALL' => 1, 'UNION DISTINCT' => 1]) !== []) {
            // An ID of its own for each row, after the rows were compared
            $columns = array_map(static fn(int $i): string => '_i' . $i, array_keys($names));
            $list = implode(', ', $columns);
            $columns[$position] = \sprintf('COALESCE(NULLIF(CAST(%s AS BIGINT), 0), nextval(%s))', $columns[$position], $this->sequenceOf($table, (string) $column));

            return \sprintf('SELECT %s FROM (%s) AS _rows (%s)', implode(', ', $columns), $select, $list);
        }

        if (!preg_match('/^(SELECT\s+)(?!DISTINCT\b)(.+)$/is', $clauses[''], $m)) {
            return $select;
        }

        $items = StatementSplitter::list($m[2]);
        if (!preg_match('/^(?:NULL|\'?0\'?)$/i', $items[$position] ?? '')) {
            return $select;
        }

        $items[$position] = \sprintf('nextval(%s)', $this->sequenceOf($table, (string) $column));

        return $m[1] . implode(', ', $items) . (isset($clauses['FROM']) ? ' FROM ' . $clauses['FROM'] : '');
    }

    /**
     * `VALUES (...) AS new (a, b)`, by which ON DUPLICATE KEY UPDATE can refer
     * to the new row.
     *
     * @param list<string> $names
     *
     * @return array{name: string, columns: array<string, string>}
     */
    private function rowAlias(string $alias, array $names): array
    {
        [$name, $columns] = [...explode('(', $alias, 2), ''];
        $aliases = array_map($this->unquote(...), StatementSplitter::list(rtrim($columns, ') ')));

        return [
            'name' => $this->unquote(trim($name)),
            'columns' => $aliases !== [] && \count($aliases) === \count($names) ? array_combine($aliases, $names) : [],
        ];
    }

    /**
     * @param string                                                  $reference the table, as it was written
     * @param list<string>                                            $inserted  columns that get a value of their own
     * @param array{name: string, columns: array<string, string>}|null $rowAlias
     */
    private function onDuplicateKey(string $reference, string $table, array $inserted, string $updates, ?array $rowAlias): string
    {
        $id = self::IDENTIFIER;
        $assignments = [];
        foreach (StatementSplitter::list($updates) as $update) {
            if (preg_match("/^(?:$id\s*\.\s*)?($id)\s*=\s*(.+)$/s", $update, $m)) {
                $name = $this->unquote($m[1]);
                $assignments[$name] = $m[1] . ' = ' . $this->typedLiteral($m[2], $this->inspector->columns($table)[$name]['type'] ?? '');
            }
        }

        $key = $this->conflictKey($table, $inserted, array_keys($assignments));
        if ($key === []) {
            // No unique key, so nothing to collide with.
            return '';
        }

        if ($key === null) {
            return ' ON CONFLICT DO NOTHING';
        }

        $columns = array_fill_keys([...$inserted, ...array_keys($assignments), ...array_keys($this->inspector->columns($table))], true);
        $reference = preg_match("/($id)$/", $reference, $m) ? $m[1] : $reference;

        return \sprintf(
            ' ON CONFLICT (%s) DO UPDATE SET %s',
            implode(', ', $this->inspector->conflictTarget($table, $key)),
            $this->expressions->translateAssignments(array_values(array_map(
                fn(string $assignment): string => $this->updatedValue($assignment, $reference, $columns, $rowAlias),
                $assignments,
            ))),
        );
    }

    /**
     * Rewrites one assignment, still as MySQL text: VALUES(a) and the alias of
     * the new row become EXCLUDED, a column of the table gets the table's
     * name, without which it would be ambiguous.
     *
     * @param array<string, true>                                     $columns
     * @param array{name: string, columns: array<string, string>}|null $rowAlias
     */
    private function updatedValue(string $assignment, string $reference, array $columns, ?array $rowAlias): string
    {
        $tokens = array_values(array_filter(
            (new Lexer($assignment))->list->tokens,
            static fn(Token $token): bool => $token->type !== TokenType::Delimiter && $token->type !== TokenType::Comment,
        ));
        // Names inside a subquery may be its own.
        $hasSubquery = preg_match('/\bSELECT\b/i', $assignment) === 1;
        $result = '';
        $isTarget = true;

        for ($i = 0, $count = \count($tokens); $i < $count; ++$i) {
            $token = $tokens[$i];
            $rest = implode('', array_map(static fn(Token $t): string => $t->token, \array_slice($tokens, $i, 8)));

            if ($isTarget || $token->type === TokenType::String || $token->type === TokenType::Whitespace) {
                $isTarget = $isTarget && $token->token !== '=';
                $result .= $token->token;

                continue;
            }

            $isFunction = preg_match('/^[\w$]+\s*\(/', $rest) === 1;
            if ($isFunction && strcasecmp($token->token, 'VALUES') === 0 && preg_match('/^VALUES\s*\(\s*(?:' . self::IDENTIFIER . '\s*\.\s*)?(' . self::IDENTIFIER . ')\s*\)/i', $rest, $m)) {
                $result .= 'excluded.' . $m[1];
                while ($tokens[$i]->token !== ')') {
                    ++$i;
                }

                continue;
            }

            // LAST_INSERT_ID(id) has insert_id report the row that is updated,
            // which RETURNING does.
            if ($isFunction && strcasecmp($token->token, 'LAST_INSERT_ID') === 0 && !preg_match('/^\w+\s*\(\s*\)/', $rest)) {
                continue;
            }

            $name = $this->unquote($token->token);
            $isQualified = str_ends_with(rtrim($result), '.');
            $qualifies = preg_match('/^' . self::IDENTIFIER . '\s*\./', $rest) === 1;
            $isName = $token->type === TokenType::None || $token->type === TokenType::Symbol || $token->type === TokenType::Keyword;

            $result .= match (true) {
                !$isName || $isQualified || $isFunction => $token->token,
                $qualifies => $rowAlias !== null && $name === $rowAlias['name'] ? 'excluded' : $token->token,
                $rowAlias !== null && isset($rowAlias['columns'][$name]) => 'excluded.`' . $rowAlias['columns'][$name] . '`',
                !$hasSubquery && isset($columns[$name]) => $reference . '.' . $token->token,
                default => $token->token,
            };
        }

        return $result;
    }

    /**
     * REPLACE deletes the row and inserts another: columns that are not given
     * get their default.
     *
     * @param list<string> $names    the columns of the statement
     * @param list<string> $inserted those that get a value of their own
     */
    private function onReplace(string $table, array $names, array $inserted): string
    {
        $key = $this->conflictKey($table, $inserted, []);
        if ($key === []) {
            return '';
        }

        if ($key === null || $names === []) {
            return ' ON CONFLICT DO NOTHING';
        }

        $set = [];
        foreach (array_diff($names, $key) as $column) {
            $set[] = \sprintf('%1$s = EXCLUDED.%1$s', $this->quote($column));
        }

        foreach ($this->inspector->columns($table) as $name => $column) {
            $canReset = !$column['notNull'] || $column['default'] !== null || $column['identity'];
            if ($canReset && !$column['generated'] && !\in_array($name, [...$names, ...$key], true)) {
                $set[] = $this->quote($name) . ' = DEFAULT';
            }
        }

        // Without a change, the row would not count as written.
        $set = $set !== [] ? $set : array_map(fn(string $column): string => \sprintf('%1$s = EXCLUDED.%1$s', $this->quote($column)), $key);

        return \sprintf(' ON CONFLICT (%s) DO UPDATE SET %s', implode(', ', $this->inspector->conflictTarget($table, $key)), implode(', ', $set));
    }

    /**
     * The unique key a new row is most likely to collide on: one whose columns
     * are all given, preferably not updated, and the primary key first.
     *
     * @param list<string> $inserted
     * @param list<string> $updated
     *
     * @return list<string>|null empty when the table has no unique key, null when that is not known
     */
    private function conflictKey(string $table, array $inserted, array $updated): ?array
    {
        if ($this->inspector->columns($table) === []) {
            $guess = $updated !== [] ? array_values(array_diff($inserted, $updated)) : [];

            return $guess !== [] ? $guess : null;
        }

        $keys = array_values($this->inspector->uniqueKeys($table));
        $candidates = array_values(array_filter($keys, static fn(array $key): bool => array_diff($key['columns'], $inserted) === []));
        $rank = static fn(array $key): int => (array_intersect($key['columns'], $updated) === [] ? 0 : 2) + ($key['primary'] ? 0 : 1);
        usort($candidates, static fn(array $a, array $b): int => $rank($a) <=> $rank($b));

        return ($candidates[0] ?? $keys[0] ?? ['columns' => []])['columns'];
    }

    /**
     * Moves the sequence past the IDs in use, and never back: InnoDB only
     * raises AUTO_INCREMENT, so an ID given below it, as an importer's, does
     * not make the next ones come again. nextval() reads where it is.
     */
    private function advanceSequence(string $table, string $column): string
    {
        $sequence = $this->sequenceOf($table, $column);

        return \sprintf(
            'SELECT setval(%s, GREATEST(COALESCE((SELECT MAX(%s) FROM %s), 0) + 1, nextval(%s)), false)',
            $sequence,
            $this->quote($column),
            $this->quote($table),
            $sequence,
        );
    }

    private function sequenceOf(string $table, string $column): string
    {
        return \sprintf(
            "pg_get_serial_sequence('%s', '%s')",
            str_replace("'", "''", $this->quote($table)),
            str_replace("'", "''", $column),
        );
    }

    // ── Helpers ──

    /**
     * Reads the tables of a FROM clause. The parser does not see the alias in
     * `a x LEFT JOIN b`.
     *
     * @return array<string, string> tables by the name they go by in the statement
     */
    private function tables(string $references): array
    {
        $parts = [''];
        $depth = 0;
        foreach ((new Lexer($references))->list->tokens as $token) {
            if ($token->type === TokenType::Operator) {
                $depth += match ($token->token) {
                    '(' => 1,
                    ')' => -1,
                    default => 0,
                };
            }

            if ($depth === 0 && ($token->token === ',' || str_contains((string) $token->keyword, 'JOIN'))) {
                $parts[] = '';
            } elseif ($token->type !== TokenType::Comment && $token->type !== TokenType::Delimiter) {
                $parts[array_key_last($parts)] .= $token->token;
            }
        }

        $id = self::IDENTIFIER;
        $tables = [];
        foreach ($parts as $part) {
            $part = trim((string) preg_replace('/\s+(?:INNER|CROSS|LEFT|RIGHT|NATURAL|OUTER)\s*$/i', '', trim($part)));
            if (preg_match("/^(?:$id\s*\.\s*)?($id)(?:\s+(?:AS\s+)?(?!(?:ON|USING|USE|FORCE|IGNORE)\b)($id))?(?=\s|$)/i", $part, $m)) {
                $tables[$this->unquote($m[2] ?? $m[1])] = $this->unquote($m[1]);
            }
        }

        return $tables;
    }

    /**
     * `t`, `t.*` or `db.t`
     */
    private function targetName(string $target): string
    {
        $parts = explode('.', (string) preg_replace('/\s*\.\s*\*$/', '', $target));

        return $this->unquote(trim($parts[array_key_last($parts)]));
    }

    /**
     * @param list<string> $key
     */
    private function row(array $key): string
    {
        $columns = implode(', ', array_map($this->quoteKey(...), $key));

        return \count($key) === 1 ? $columns : '(' . $columns . ')';
    }

    /**
     * @param list<string> $key
     */
    private function columns(array $key, string $name): string
    {
        return implode(', ', array_map(fn(string $column): string => $this->quote($name) . '.' . $this->quoteKey($column), $key));
    }

    private function quoteKey(string $column): string
    {
        return $column === 'ctid' ? $column : $this->quote($column);
    }

    private function quote(string $identifier): string
    {
        return '"' . str_replace('"', '""', $identifier) . '"';
    }

    private function unquote(string $identifier): string
    {
        return trim($identifier, '`"');
    }

    private function unsupported(string $sql, string $reason): UnsupportedFeatureException
    {
        return new UnsupportedFeatureException($sql, 'pgsql', [$reason]);
    }
}
