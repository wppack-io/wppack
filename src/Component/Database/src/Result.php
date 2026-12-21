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

namespace WPPack\Component\Database;

/**
 * Represents a result set from a database query.
 *
 * Constructed by drivers from their native result types.
 */
final class Result
{
    /**
     * @param list<array<string, mixed>> $rows
     */
    public function __construct(
        private array $rows,
        private readonly int $affectedRows = 0,
    ) {}

    /**
     * From rows by position. Of table columns with one name only the last is
     * kept, as mysqli does. Expressions are all kept (core's count_users()):
     * MySQL names them after their text, so they share a name here only
     * because a bound value is not in the text (`meta_value LIKE ?`), or
     * because the engine names every COUNT() "count".
     *
     * @param list<string>      $names
     * @param list<list<mixed>> $rows
     * @param array<int, true>  $expressions Columns known to be expressions
     */
    public static function fromColumns(array $names, array $rows, int $affectedRows = 0, array $expressions = []): self
    {
        $last = array_flip($names);
        foreach ($names as $i => $name) {
            if ($last[$name] !== $i && (isset($expressions[$i]) || str_contains($name, '?'))) {
                $names[$i] = $name . ' #' . $i;
            }
        }

        return new self(
            array_map(static fn(array $row): array => array_combine($names, $row), $rows),
            $affectedRows,
        );
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function fetchAllAssociative(): array
    {
        return $this->rows;
    }

    /**
     * @return array<string, mixed>|null
     */
    public function fetchAssociative(): ?array
    {
        return $this->rows[0] ?? null;
    }

    public function fetchOne(): mixed
    {
        if ($this->rows === []) {
            return null;
        }

        $firstRow = $this->rows[0];

        return array_values($firstRow)[0] ?? null;
    }

    /**
     * @return list<mixed>
     */
    public function fetchFirstColumn(): array
    {
        $column = [];

        foreach ($this->rows as $row) {
            $column[] = array_values($row)[0] ?? null;
        }

        return $column;
    }

    public function rowCount(): int
    {
        return $this->affectedRows;
    }

    public function free(): void
    {
        $this->rows = [];
    }
}
