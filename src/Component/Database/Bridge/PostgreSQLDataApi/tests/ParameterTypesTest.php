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

namespace WPPack\Component\Database\Bridge\PostgreSQLDataApi\Tests;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use WPPack\Component\Database\Bridge\PostgreSQLDataApi\ParameterTypes;

final class ParameterTypesTest extends TestCase
{
    private const TABLES = [
        'posts' => ['ID' => 'bigint', 'post_date' => 'timestamp', 'post_title' => 'text', 'code' => 'text'],
        'meta' => ['meta_id' => 'bigint', 'post_id' => 'bigint', 'meta_value' => 'text', 'code' => 'integer'],
    ];

    /** @var list<string> */
    private array $read = [];

    /**
     * @param array<int, string> $expected
     */
    #[Test]
    #[DataProvider('statements')]
    public function placeholdersHaveTheTypeOfTheirColumn(string $sql, array $expected): void
    {
        self::assertSame($expected, $this->types()->of($sql));
    }

    /**
     * @return iterable<string, array{string, array<int, string>}>
     */
    public static function statements(): iterable
    {
        yield 'INSERT of several rows' => ['INSERT INTO "posts" ("post_date", "post_title") VALUES (?, ?), (?, \'a\') RETURNING "ID"', ['timestamp', 'text', 'timestamp']];
        yield 'a part of an expression' => ['INSERT INTO posts ("ID", post_date) VALUES (COALESCE(CAST(? AS BIGINT), 1), ?)', [1 => 'timestamp']];
        yield 'an upsert' => ['INSERT INTO posts ("ID") VALUES (?) ON CONFLICT ("ID") DO UPDATE SET post_date = ?', ['bigint', 'timestamp']];
        yield 'UPDATE' => ['UPDATE "posts" SET "post_date" = ?, "post_title" = ? WHERE "ID" = ?', ['timestamp', 'text', 'bigint']];
        yield 'comparisons, by alias' => [
            'SELECT * FROM posts p INNER JOIN meta AS m ON p."ID" = m.post_id WHERE p."ID" IN (?, ?) AND m.meta_value = ? AND p.post_date BETWEEN ? AND ? AND m.code <> ?',
            ['bigint', 'bigint', 'text', 'timestamp', 'timestamp', 'integer'],
        ];
        yield 'a column of one of the tables' => ['SELECT a, b FROM posts, meta WHERE meta_id > ?', ['bigint']];
        yield 'a column that either table may mean' => ['SELECT 1 FROM posts, meta WHERE code = ?', []];
        yield 'what is no value of a column' => ['SELECT ? FROM posts WHERE "post_title"::text ILIKE ? AND LOWER(post_title) = ? AND "ID" = ? LIMIT ?', [3 => 'bigint']];
        yield 'a question mark in a string' => ['SELECT 1 FROM posts WHERE post_title = \'"ID" = ? \'\'\' AND post_title <> E\'\\\' = ?\' AND "ID" = ?', ['bigint']];
        yield 'an unknown table' => ['SELECT 1 FROM nope WHERE a = ?', []];
        yield 'other statements' => ['CREATE TABLE posts ("ID" bigint DEFAULT ?)', []];
    }

    #[Test]
    public function onlyTheTablesOfTheStatementAreRead(): void
    {
        $this->types()->of('SELECT "ID", post_title, post_date FROM posts WHERE "ID" = ?');

        self::assertSame(['posts'], array_values(array_unique($this->read)));
    }

    private function types(): ParameterTypes
    {
        return new ParameterTypes(function (string $table): array {
            $this->read[] = $table;

            return self::TABLES[$table] ?? [];
        });
    }
}
