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

namespace WPPack\Component\Database\Bridge\AuroraDSQL;

use WPPack\Component\Database\Translator\DriverInstruction;

/**
 * What the driver does about a temporary table: take note of one that was
 * created, create one from a query, or drop some.
 *
 * @internal
 */
final readonly class TemporaryTableStatement
{
    /**
     * @param list<string> $names       in MySQL
     * @param string|null  $table       the table that stands in for it; null to drop
     * @param string|null  $query       the translated query to fill it with
     * @param list<string> $constraints
     */
    public function __construct(
        private array $names,
        private ?string $table = null,
        private ?string $query = null,
        private array $constraints = [],
    ) {}

    public function toStatement(): string
    {
        return DriverInstruction::encode('temporary', [$this->names, $this->table, $this->query, $this->constraints], str_contains($this->query ?? '', '?'));
    }

    public static function fromStatement(string $sql): ?self
    {
        $arguments = DriverInstruction::decode('temporary', $sql);

        return $arguments !== null ? new self(...$arguments) : null;
    }

    /**
     * @param \Closure(string, list<mixed>): list<array<string, mixed>> $select
     * @param \Closure(string, list<mixed>): int                        $execute
     * @param list<mixed>                                               $params  of the query
     *
     * @return int the number of rows that the table was filled with
     */
    public function apply(TemporaryTables $tables, \Closure $select, \Closure $execute, array $params, bool $isInTransaction): int
    {
        if ($this->table === null) {
            foreach ($this->names as $name) {
                $tables->drop($name, !$isInTransaction);
            }

            return 0;
        }

        $rows = 0;
        if ($this->query !== null) {
            $execute(\sprintf('CREATE TABLE "%s" (%s)', $this->table, implode(', ', [...$this->columns($select, $params), ...$this->constraints])), []);
        }
        $tables->add($this->names[0], $this->table);
        if ($this->query !== null) {
            try {
                $rows = $execute(\sprintf('INSERT INTO "%s" %s', $this->table, $this->query), $params);
            } catch (\Throwable $e) {
                // MySQL leaves no table behind
                $tables->drop($this->names[0], !$isInTransaction);

                throw $e;
            }
        }

        return $rows;
    }

    /**
     * DSQL has no CREATE TABLE ... AS: the names and types come from a row
     * without values.
     *
     * @param \Closure(string, list<mixed>): list<array<string, mixed>> $select
     * @param list<mixed>                                               $params
     *
     * @return list<string>
     */
    private function columns(\Closure $select, array $params): array
    {
        $quote = static fn(string $name): string => '"' . str_replace('"', '""', $name) . '"';
        $from = \sprintf(' FROM (VALUES (1)) AS one LEFT JOIN (SELECT * FROM (%s) AS query LIMIT 0) AS result ON TRUE', $this->query);
        $names = array_map(strval(...), array_keys($select('SELECT result.*' . $from, $params)[0]));
        $types = array_values($select('SELECT ' . implode(', ', array_map(
            static fn(int $i, string $name): string => \sprintf('pg_typeof(result.%s)::text AS t%d', $quote($name), $i),
            array_keys($names),
            $names,
        )) . $from, $params)[0]);

        // "character" does not tell its length, and would be of one character
        return array_map(static fn(string $name, mixed $type): string => $quote($name) . ' ' . (\in_array($type, ['unknown', 'character'], true) ? 'text' : $type), $names, $types);
    }
}
