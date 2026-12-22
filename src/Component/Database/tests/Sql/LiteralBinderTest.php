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

namespace WPPack\Component\Database\Tests\Sql;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use WPPack\Component\Database\Sql\LiteralBinder;

#[CoversClass(LiteralBinder::class)]
final class LiteralBinderTest extends TestCase
{
    /**
     * @param list<string> $params
     */
    #[Test]
    #[DataProvider('statements')]
    public function valuesAreBound(string $sql, string $bound, array $params): void
    {
        self::assertSame([$bound, $params], LiteralBinder::bind($sql));
    }

    /**
     * @return iterable<string, array{string, string, list<string>}>
     */
    public static function statements(): iterable
    {
        yield 'compared, in a list, like' => [
            "SELECT * FROM t WHERE a = 'x' AND b IN ('y', 'it''s') AND c LIKE \"%\\\"\\\\_%\"",
            'SELECT * FROM t WHERE a = ? AND b IN (?, ?) AND c LIKE ?',
            ['x', 'y', "it's", '%"\\_%'],
        ];
        yield 'rows, and an upsert' => [
            "INSERT INTO `o` (`n`, `v`) VALUES ('a', 'b?'), (CONCAT('x', 'y'), NULL) ON DUPLICATE KEY UPDATE `n` = VALUES(`n`), v = 'z'",
            "INSERT INTO `o` (`n`, `v`) VALUES (?, ?), (CONCAT('x', 'y'), NULL) ON DUPLICATE KEY UPDATE `n` = VALUES(`n`), v = ?",
            ['a', 'b?', 'z'],
        ];
        yield 'names of columns, arguments and the order stay' => [
            "SELECT COUNT(NULLIF(m LIKE '%a%', false)), 'b' FROM t WHERE DATE_FORMAT(d, '%Y') = '2020' ORDER BY m LIKE 'c%'",
            "SELECT COUNT(NULLIF(m LIKE '%a%', false)), 'b' FROM t WHERE DATE_FORMAT(d, '%Y') = ? ORDER BY m LIKE 'c%'",
            ['2020'],
        ];
        yield 'parts of an expression, comments and empty texts stay' => [
            "UPDATE t SET a = 'x' /* b = 'c' */ WHERE d > '2020-01-01' - INTERVAL 1 DAY AND e = 'f' COLLATE utf8mb4_bin AND g = ''",
            "UPDATE t SET a = ? /* b = 'c' */ WHERE d > '2020-01-01' - INTERVAL 1 DAY AND e = 'f' COLLATE utf8mb4_bin AND g = ''",
            ['x'],
        ];

        foreach (["SELECT * FROM t WHERE a = ? AND b = 'x'", "SELECT @n := 1 FROM t WHERE b = 'x'", "CREATE TABLE t (a varchar(9) DEFAULT 'x')", "SHOW TABLES LIKE 'x'"] as $sql) {
            yield $sql => [$sql, $sql, []];
        }
    }

    #[Test]
    public function aLongValueIsReadWhole(): void
    {
        $value = str_repeat("a'b\n", 300000);

        self::assertSame(['INSERT INTO t (v) VALUES (?)', [$value]], LiteralBinder::bind("INSERT INTO t (v) VALUES ('" . str_replace("'", "\\'", $value) . "')"));
    }
}
