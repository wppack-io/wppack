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

use WPPack\Component\Database\Bridge\PostgreSQL\PostgreSQLDriver;
use WPPack\Component\Database\Translator\SelectUpsert;

/**
 * Translates `INSERT ... SELECT ... FROM a ON DUPLICATE KEY UPDATE b = a.c`:
 * in MySQL the update can use the tables of the SELECT, while ON CONFLICT
 * only knows the row to insert.
 *
 * The rows are read once, along with what the update uses. Those that exist
 * are updated and the others inserted, all within one statement.
 *
 * @internal
 */
final class SelectUpsertTranslator
{
    public function __construct(
        private readonly PostgreSQLQueryTranslator $expressions,
        private readonly TableInspector $inspector,
    ) {}

    /**
     * @param list<string>          $names    the columns to insert
     * @param string                $select   the SELECT, as MySQL text
     * @param string                $updates  the assignments, as MySQL text
     * @param list<string>          $aliases  the names that the tables of the SELECT go by
     * @param list<string>          $key      the unique key that tells whether a row exists
     * @param array<string, string> $implicit values of columns that are not given
     *
     * @return string|null null when ON CONFLICT can express the statement, or nothing can
     */
    public function translate(string $table, array $names, string $select, string $updates, array $aliases, array $key, array $implicit): ?string
    {
        $known = $this->inspector->columns($table);
        $autoIncrement = $this->inspector->autoIncrementColumn($table);
        if ($known === [] || $key === [] || array_diff($key, $names) !== [] || \in_array($autoIncrement, $names, true)) {
            return null;
        }

        $upsert = SelectUpsert::parse($names, $select, $updates, $aliases);
        $read = $upsert !== null ? $this->expressions->translate($upsert->read) : [];
        if ($upsert === null || \count($read) !== 1) {
            return null;
        }

        $columns = $upsert->columns;
        $setters = [];
        foreach ($upsert->assignments as $column => $value) {
            $setters[] = \sprintf('%s = (%s)%s', $this->quote($column), $this->expressions->translateFragment($value), $this->cast($known[$column]['type'] ?? ''));
        }
        $target = $this->quote($table);

        $match = implode(' AND ', array_map(
            fn(string $column): string => \sprintf('%s.%s = _source.%s%s', $target, $this->quote($column), $columns[$column], $this->cast($known[$column]['type'] ?? '')),
            $key,
        ));
        $id = $autoIncrement !== null ? $this->quote($autoIncrement) : '0';

        return \sprintf(
            'WITH _source AS (%s), '
            . '_updated AS (UPDATE %2$s SET %3$s FROM _source WHERE %4$s RETURNING %5$s AS id), '
            . '_inserted AS (INSERT INTO %2$s (%6$s) SELECT %7$s FROM _source WHERE NOT EXISTS (SELECT 1 FROM %2$s WHERE %4$s) ON CONFLICT DO NOTHING RETURNING %8$s AS id) '
            . 'SELECT id AS "%9$s" FROM _inserted UNION ALL SELECT id FROM _updated',
            $read[0],
            $target,
            implode(', ', $setters),
            $match,
            $autoIncrement !== null ? $target . '.' . $id : $id,
            implode(', ', array_map($this->quote(...), [...$names, ...array_keys($implicit)])),
            implode(', ', [
                ...array_map(fn(string $name): string => '_source.' . $columns[$name] . $this->cast($known[$name]['type'] ?? ''), $names),
                ...array_values($implicit),
            ]),
            $id,
            PostgreSQLDriver::INSERT_ID_COLUMN,
        );
    }

    /**
     * What is read has a type already, where a literal would take that of the
     * column. Cutting a string to its length is left to the assignment, which
     * reports it.
     */
    private function cast(string $type): string
    {
        return $type === '' || $type === 'text' || str_starts_with($type, 'character') ? '' : '::' . $type;
    }

    private function quote(string $identifier): string
    {
        return '"' . str_replace('"', '""', $identifier) . '"';
    }
}
