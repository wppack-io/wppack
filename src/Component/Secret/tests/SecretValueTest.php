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

namespace WPPack\Component\Secret\Tests;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use WPPack\Component\Secret\SecretValue;

#[CoversClass(SecretValue::class)]
final class SecretValueTest extends TestCase
{
    #[Test]
    public function revealsTheValueOnlyWhenAsked(): void
    {
        $secret = new SecretValue('s3cret');

        self::assertSame('s3cret', $secret->reveal());

        ob_start();
        var_dump($secret);
        $dumps = [ob_get_clean(), print_r($secret, true), var_export($secret, true), json_encode([$secret]), serialize((array) $secret)];

        foreach ($dumps as $dump) {
            self::assertStringNotContainsString('s3cret', (string) $dump);
        }
    }

    #[Test]
    public function valuesAreKeptApart(): void
    {
        $a = new SecretValue('a');
        $b = new SecretValue('');

        self::assertSame('a', $a->reveal());
        self::assertFalse($a->isEmpty());
        self::assertTrue($b->isEmpty());
        self::assertFalse($a->equals($b));
        self::assertTrue($a->equals(new SecretValue('a')));
    }

    #[Test]
    public function cannotBeSerialized(): void
    {
        $this->expectException(\LogicException::class);

        serialize(new SecretValue('s3cret'));
    }
}
