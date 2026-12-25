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

namespace WPPack\Component\Database\Bridge\Sqlite\Tests;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;
use WPPack\Component\Database\Bridge\Sqlite\RegexpFunctions;
use WPPack\Component\Database\Bridge\Sqlite\SqliteDriver;
use WPPack\Component\Database\Exception\DriverException;

/**
 * The values are those of MySQL 8.4.
 */
#[CoversClass(RegexpFunctions::class)]
final class RegexpFunctionsTest extends TestCase
{
    #[Test]
    #[TestWith(["REGEXP_REPLACE('a b c', '[a-c]', 'X')", 'X X X'])]
    #[TestWith(["REGEXP_REPLACE('Abc abc', 'ABC', 'x')", 'x x'])]
    #[TestWith(["REGEXP_REPLACE('Abc abc', 'abc', 'x', 1, 0, 'c')", 'Abc x'])]
    #[TestWith(["REGEXP_REPLACE('abc def ghi', '[a-z]+', 'X', 1, 3)", 'abc def X'])]
    #[TestWith(["REGEXP_REPLACE('日本語 日本', '日本', 'x', 2)", '日本語 x'])]
    #[TestWith(["REGEXP_REPLACE('2024-03-05', '(\\\\d+)-(\\\\d+)-(\\\\d+)', '$3.$2.$1')", '05.03.2024'])]
    #[TestWith(["REGEXP_REPLACE('a/b', '/', '\\\\$1')", 'a$1b'])]
    #[TestWith(["REGEXP_REPLACE(NULL, 'a', 'b')", null])]
    #[TestWith(["REGEXP_SUBSTR('abc def ghi', '[a-z]+', 1, 3)", 'ghi'])]
    #[TestWith(["REGEXP_SUBSTR('abc', '\\\\d')", null])]
    #[TestWith(["REGEXP_INSTR('日本 dog dog', 'dog')", '4'])]
    #[TestWith(["REGEXP_INSTR('dog cat dog', 'dog', 1, 2, 1)", '12'])]
    #[TestWith(["REGEXP_INSTR('dog', 'cat')", '0'])]
    #[TestWith(["REGEXP_LIKE('CamelCase', 'camelcase')", '1'])]
    #[TestWith(["REGEXP_LIKE('CamelCase', 'camelcase', 'c')", '0'])]
    public function returnsWhatMySqlReturns(string $expression, ?string $expected): void
    {
        self::assertSame($expected, $this->select($expression));
    }

    #[Test]
    public function anInvalidExpressionIsAnError(): void
    {
        $this->expectException(DriverException::class);
        $this->select("REGEXP_REPLACE('a', '(', 'b')");
    }

    private function select(string $expression): ?string
    {
        $driver = new SqliteDriver(':memory:');
        $value = $driver->executeQuery($driver->getQueryTranslator()->translate('SELECT ' . $expression . ' AS v')[0])->fetchOne();
        $driver->close();

        return $value === null ? null : (string) $value;
    }
}
