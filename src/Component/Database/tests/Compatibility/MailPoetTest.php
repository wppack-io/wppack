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

namespace WPPack\Component\Database\Tests\Compatibility;

use MailPoet\Doctrine\WPDB\Connection;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use WPPack\Component\Database\Compatibility\MailPoet;
use WPPack\Component\Database\Driver\DriverInterface;
use WPPack\Component\Database\Platform\PlatformInterface;
use WPPack\Component\Database\Translator\NullQueryTranslator;
use WPPack\Component\Database\WPPackWpdb;

#[CoversClass(MailPoet::class)]
final class MailPoetTest extends TestCase
{
    #[Test]
    public function onlyMailPoetIsGivenAVersion(): void
    {
        class_exists(Connection::class) || require \dirname(__DIR__) . '/Fixtures/mailpoet-connection.php';

        $platform = $this->createStub(PlatformInterface::class);
        $platform->method('getEngine')->willReturn('dsql');
        $driver = $this->createStub(DriverInterface::class);
        $driver->method('getPlatform')->willReturn($platform);

        // Its constructor takes the place of the global one
        $global = $GLOBALS['wpdb'];
        $wpdb = new WPPackWpdb(writer: $driver, translator: new NullQueryTranslator(), dbname: 'site');
        $GLOBALS['wpdb'] = $global;

        MailPoet::register();

        try {
            self::assertSame('8.0.0', Connection::getServerVersion($wpdb));
            self::assertSame('dsql', $wpdb->db_server_info());
        } finally {
            remove_all_filters('wppack_db_server_info');
        }

        self::assertSame('dsql', Connection::getServerVersion($wpdb));
    }
}
