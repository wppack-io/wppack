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

namespace WPPack\Component\Database\Tests;

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use WPPack\Component\Database\Connection;
use WPPack\Component\Database\DatabaseManager;
use WPPack\Component\Database\Driver\MySQLDriver;

/**
 * Tests DatabaseManager's Connection auto-creation and query delegation.
 */
final class DatabaseManagerConnectionTest extends TestCase
{
    private DatabaseManager $db;

    protected function setUp(): void
    {
        $this->db = new DatabaseManager();
    }

    /**
     * Without a connection to reuse it reads DB_HOST as wpdb does: a port
     * or a socket after the host is not part of the host.
     */
    #[Test]
    public function withoutAConnectionToReuseDbHostIsReadAsWpdbReadsIt(): void
    {
        global $wpdb;
        $original = $wpdb;
        $wpdb = new class extends \wpdb {
            public function __construct() {}
        };
        $wpdb->users = 'wp_users';
        $wpdb->usermeta = 'wp_usermeta';

        try {
            $driver = (new DatabaseManager())->getConnection()->getDriver();
        } finally {
            $wpdb = $original;
        }

        [$host, $port, $socket] = $original->parse_db_host(DB_HOST) ?: ['', null, null];
        self::assertInstanceOf(MySQLDriver::class, $driver);
        self::assertSame($host, (new \ReflectionProperty($driver, 'host'))->getValue($driver));
        self::assertSame($port !== null ? (int) $port : 3306, (new \ReflectionProperty($driver, 'port'))->getValue($driver));
        self::assertSame($socket, (new \ReflectionProperty($driver, 'socket'))->getValue($driver));
    }

    #[Test]
    public function anIpv6DbHostIsBracketedAsWpdbBracketsIt(): void
    {
        global $wpdb;
        $original = $wpdb;
        $wpdb = new class extends \wpdb {
            public function __construct() {}

            public function parse_db_host($host)
            {
                return ['::1', '3307', null, true];
            }
        };
        $wpdb->users = 'wp_users';
        $wpdb->usermeta = 'wp_usermeta';

        try {
            $driver = (new DatabaseManager())->getConnection()->getDriver();
        } finally {
            $wpdb = $original;
        }

        self::assertSame(\extension_loaded('mysqlnd') ? '[::1]' : '::1', (new \ReflectionProperty($driver, 'host'))->getValue($driver));
        self::assertSame(3307, (new \ReflectionProperty($driver, 'port'))->getValue($driver));
    }

    #[Test]
    public function connectionIsAlwaysAvailable(): void
    {
        self::assertInstanceOf(Connection::class, $this->db->getConnection());
    }

    #[Test]
    public function fetchAllAssociativeWorks(): void
    {
        // The MySQL driver surfaces integers as strings (historical wpdb
        // contract); native PDO/pgsql preserve the native int type. Accept
        // either shape so the test passes across all engines.
        $results = $this->db->fetchAllAssociative('SELECT 1 AS val');

        self::assertCount(1, $results);
        self::assertEquals(1, $results[0]['val']);
    }

    #[Test]
    public function fetchAssociativeWorks(): void
    {
        $row = $this->db->fetchAssociative('SELECT 1 AS val');

        self::assertNotNull($row);
        self::assertEquals(1, $row['val']);
    }

    #[Test]
    public function fetchOneWorks(): void
    {
        $value = $this->db->fetchOne('SELECT 1');

        self::assertEquals(1, $value);
    }

    #[Test]
    public function fetchFirstColumnWorks(): void
    {
        $values = $this->db->fetchFirstColumn('SELECT 1 UNION SELECT 2');

        self::assertEquals([1, 2], $values);
    }

    #[Test]
    public function executeStatementWorks(): void
    {
        // CREATE and DROP to test statement execution
        $this->db->executeStatement('CREATE TEMPORARY TABLE wppack_test_dm (id INT)');
        $affected = $this->db->executeStatement('INSERT INTO wppack_test_dm VALUES (1)');

        self::assertSame(1, $affected);

        $this->db->executeStatement('DROP TEMPORARY TABLE wppack_test_dm');
    }

    #[Test]
    public function wpPlaceholdersAreConverted(): void
    {
        // %s/%d should be auto-converted to ? by toNativePlaceholders
        $results = $this->db->fetchAllAssociative(
            'SELECT %d AS val',
            [42],
        );

        self::assertEquals(42, $results[0]['val']);
    }
}
