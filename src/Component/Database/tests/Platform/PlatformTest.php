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

namespace WPPack\Component\Database\Tests\Platform;

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use WPPack\Component\Database\Platform\MariadbPlatform;
use WPPack\Component\Database\Platform\MySQLPlatform;

final class PlatformTest extends TestCase
{
    // ── MySQL ──

    #[Test]
    public function mysqlQuoteIdentifier(): void
    {
        $platform = new MySQLPlatform();

        self::assertSame('`posts`', $platform->quoteIdentifier('posts'));
        self::assertSame('`col``name`', $platform->quoteIdentifier('col`name'));
    }

    #[Test]
    public function mysqlEngine(): void
    {
        self::assertSame('mysql', (new MySQLPlatform())->getEngine());
    }

    // ── MariaDB ──

    #[Test]
    public function mariadbEngine(): void
    {
        self::assertSame('mariadb', (new MariadbPlatform())->getEngine());
    }

    #[Test]
    public function mariadbInheritsMySQLBehavior(): void
    {
        $platform = new MariadbPlatform();

        self::assertSame('`test`', $platform->quoteIdentifier('test'));
    }

}
