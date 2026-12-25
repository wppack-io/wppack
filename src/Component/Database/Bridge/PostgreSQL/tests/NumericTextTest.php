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

namespace WPPack\Component\Database\Bridge\PostgreSQL\Tests;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;
use WPPack\Component\Database\Bridge\PostgreSQL\NumericText;
use WPPack\Component\Database\Bridge\PostgreSQL\ParameterTypes;

#[CoversClass(NumericText::class)]
final class NumericTextTest extends TestCase
{
    #[Test]
    #[TestWith(['', 'bigint', '0'])]
    #[TestWith(['', 'numeric(10,2)', '0'])]
    #[TestWith(['', 'double precision', '0'])]
    #[TestWith(['', 'text', ''])]
    #[TestWith(['', 'timestamp(0) without time zone', '0001-01-01 00:00:00'])]
    #[TestWith(['', 'date', '0001-01-01'])]
    #[TestWith(['2.000000', 'bigint', '2'])]
    #[TestWith(['-9223372036854775808.0', 'bigint', '-9223372036854775808'])]
    #[TestWith(['.0', 'integer', '0'])]
    #[TestWith(['2.5', 'integer', '3'])]
    #[TestWith(['-2.5', 'integer', '-3'])]
    #[TestWith(['2.5', 'numeric(10,2)', '2.5'])]
    #[TestWith(['12', 'integer', '12'])]
    #[TestWith(['.', 'integer', '.'])]
    #[TestWith(['abc', 'integer', 'abc'])]
    public function encodesWhatMySqlStores(string $value, string $type, string $expected): void
    {
        self::assertSame($expected, NumericText::encode($value, $type));
    }

    #[Test]
    public function comparedValueIsNotRounded(): void
    {
        $types = new ParameterTypes(static fn(): array => ['a' => 'integer', 'b' => 'integer']);

        self::assertSame(['3', '2.5', '2'], NumericText::encodeParameters('UPDATE "t" SET "a" = ? WHERE "b" > ? AND "a" = ?', ['2.5', '2.5', '2.0'], $types));
    }

    #[Test]
    public function typesAreReadOnlyWhenAValueNeedsThem(): void
    {
        $types = new ParameterTypes(static fn(): array => self::fail('The types are not needed.'));

        self::assertSame(['5', 1, null, 'a'], NumericText::encodeParameters('INSERT INTO "t" ("a", "b", "c", "d") VALUES (?, ?, ?, ?)', ['5', 1, null, 'a'], $types));
        self::assertSame([''], NumericText::encodeParameters('SELECT * FROM "t" WHERE "a" = ?', [''], $types));
    }
}
