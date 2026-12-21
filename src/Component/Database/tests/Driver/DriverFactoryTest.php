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

namespace WPPack\Component\Database\Tests\Driver;

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use WPPack\Component\Database\Driver\Driver;
use WPPack\Component\Database\Driver\MySQLDriver;
use WPPack\Component\Database\Driver\MySQLDriverFactory;
use WPPack\Component\Database\Exception\UnsupportedSchemeException;
use WPPack\Component\Dsn\Dsn;

final class DriverFactoryTest extends TestCase
{
    #[Test]
    public function mysqlFactorySupportsSchemes(): void
    {
        $factory = new MySQLDriverFactory();

        self::assertTrue($factory->supports(Dsn::fromString('mysql://host/db')));
        self::assertTrue($factory->supports(Dsn::fromString('mariadb://host/db')));
        self::assertTrue($factory->supports(Dsn::fromString('mysqli://host/db')));
        self::assertFalse($factory->supports(Dsn::fromString('wpdb://default')));
        self::assertFalse($factory->supports(Dsn::fromString('sqlite:///path')));
        self::assertFalse($factory->supports(Dsn::fromString('pgsql://host/db')));
    }

    #[Test]
    public function mysqlFactoryCreatesMySQLDriver(): void
    {
        $factory = new MySQLDriverFactory();
        $driver = $factory->create(Dsn::fromString('mysql://user:pass@localhost:3306/mydb'));

        self::assertInstanceOf(MySQLDriver::class, $driver);
        self::assertSame('mysql', $driver->getName());
    }

    #[Test]
    public function mysqlFactoryReadsTheSocket(): void
    {
        $driver = (new MySQLDriverFactory())->create(Dsn::fromString('mysql://user:pass@localhost:3306/mydb?socket=%2Ftmp%2Fmysql.sock'));

        self::assertSame('/tmp/mysql.sock', (new \ReflectionProperty(MySQLDriver::class, 'socket'))->getValue($driver));
    }

    #[Test]
    public function mysqlFactoryDefinitions(): void
    {
        $definitions = MySQLDriverFactory::definitions();

        self::assertCount(1, $definitions);
        self::assertSame('mysql', $definitions[0]->scheme);
    }

    #[Test]
    public function driverFromDsnCreatesMySQLDriver(): void
    {
        $driver = Driver::fromDsn('mysql://user:pass@localhost:3306/testdb');

        self::assertInstanceOf(MySQLDriver::class, $driver);
    }

    #[Test]
    public function driverFromDsnThrowsForUnsupportedScheme(): void
    {
        $this->expectException(UnsupportedSchemeException::class);
        $this->expectExceptionMessage('unsupported');

        Driver::fromDsn('unsupported://host/db');
    }
}
