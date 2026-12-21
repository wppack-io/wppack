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
use WPPack\Component\Database\Connection;
use WPPack\Component\Database\Driver\MySQLDriver;
use WPPack\Component\Database\Exception\DriverException;
use WPPack\Component\Dsn\Dsn;

/**
 * Integration tests for MySQLDriver.
 *
 * Activates only when DATABASE_DSN points to a MySQL backend. The driver
 * is constructed from the DSN and then exercised against a scratch table.
 *
 * The quoteStringLiteral* cases rely on NO_BACKSLASH_ESCAPES being off,
 * which MySQLDriver::setCompatibleSqlMode() ensures on every connection, as
 * wpdb does since WordPress 7.2.
 */
final class MySQLDriverTest extends TestCase
{
    private MySQLDriver $driver;

    protected function setUp(): void
    {
        $dsn = $_SERVER['DATABASE_DSN'] ?? $_ENV['DATABASE_DSN'] ?? '';

        if (!is_string($dsn) || !(str_starts_with($dsn, 'mysql:') || str_starts_with($dsn, 'mariadb:'))) {
            self::markTestSkipped('Requires DATABASE_DSN=mysql:... (got: ' . ($dsn === '' ? '(unset)' : $dsn) . ')');
        }

        $parsed = Dsn::fromString($dsn);

        $this->driver = new MySQLDriver(
            host: $parsed->getHost() ?? '127.0.0.1',
            username: $parsed->getUser() ?? 'root',
            password: $parsed->getPassword() ?? '',
            database: ltrim($parsed->getPath() ?? '', '/') ?: 'wppack_test',
            port: $parsed->getPort() ?? 3306,
        );
        $this->driver->connect();
    }

    protected function tearDown(): void
    {
        if (isset($this->driver) && $this->driver->isConnected()) {
            $this->driver->close();
        }
    }

    #[Test]
    public function quoteStringLiteralWrapsAndEscapes(): void
    {
        self::assertSame("'hello'", $this->driver->quoteStringLiteral('hello'));
        // MySQL's mysqli_real_escape_string uses backslash escapes by default.
        self::assertSame("'O\\'Brien'", $this->driver->quoteStringLiteral("O'Brien"));
    }

    #[Test]
    public function quoteStringLiteralHandlesEmptyString(): void
    {
        self::assertSame("''", $this->driver->quoteStringLiteral(''));
    }

    #[Test]
    public function quoteStringLiteralEscapesBackslashAndNewline(): void
    {
        self::assertSame("'a\\\\b'", $this->driver->quoteStringLiteral('a\\b'));
        self::assertSame("'line1\\nline2'", $this->driver->quoteStringLiteral("line1\nline2"));
    }

    #[Test]
    public function connectDropsTheSqlModesWpdbDrops(): void
    {
        $before = $this->driver->executeQuery('SELECT @@GLOBAL.sql_mode AS mode')->fetchOne();
        $this->driver->executeStatement("SET GLOBAL sql_mode = 'NO_BACKSLASH_ESCAPES,STRICT_ALL_TABLES,NO_ENGINE_SUBSTITUTION'");

        try {
            $this->driver->close();
            $this->driver->connect();

            self::assertSame(
                'NO_ENGINE_SUBSTITUTION',
                $this->driver->executeQuery('SELECT @@SESSION.sql_mode AS mode')->fetchOne(),
            );
            self::assertSame("'O\\'Brien'", $this->driver->quoteStringLiteral("O'Brien"));
        } finally {
            $this->driver->executeStatement('SET GLOBAL sql_mode = ?', [$before]);
        }
    }

    #[Test]
    public function aTransactionBegunBySqlIsFollowed(): void
    {
        $this->driver->executeStatement('CREATE TEMPORARY TABLE tx_state (id int) ENGINE=InnoDB');

        foreach ([
            ['START TRANSACTION', true],
            ['SAVEPOINT a', true],
            ['ROLLBACK TO SAVEPOINT a', true],
            ['COMMIT', false],
            ['BEGIN', true],
            // Commits implicitly; a temporary table does not
            ['CREATE TEMPORARY TABLE tx_other (id int)', true],
            ['CREATE TABLE IF NOT EXISTS wppack_tx_state (id int)', false],
            ['BEGIN WORK', true],
            ['ROLLBACK AND CHAIN', true],
            ['ROLLBACK', false],
            ['/* app */ START TRANSACTION', true],
            ["-- app\nCOMMIT", false],
            // These commit only what began no transaction
            ['START TRANSACTION', true],
            ['SET autocommit = 1', true],
            ['UNLOCK TABLES', true],
            ['CHECK TABLE tx_state', false],
        ] as [$sql, $open]) {
            $this->driver->executeStatement($sql);
            self::assertSame($open, $this->driver->inTransaction(), $sql);
        }

        $this->driver->executeStatement('DROP TABLE IF EXISTS wppack_tx_state');
    }

    #[Test]
    public function transactionalJoinsATransactionBegunBySql(): void
    {
        $this->driver->executeStatement('CREATE TEMPORARY TABLE tx_state (id int) ENGINE=InnoDB');
        $connection = new Connection($this->driver);

        $connection->executeStatement('START TRANSACTION');
        $connection->transactional(static fn(Connection $inner): int => $inner->executeStatement('INSERT INTO tx_state VALUES (1)'));

        // A BEGIN would have committed it: the caller's ROLLBACK undoes the row
        $connection->executeStatement('ROLLBACK');
        self::assertSame(0, (int) $connection->fetchOne('SELECT COUNT(*) FROM tx_state'));
    }

    #[Test]
    public function aTransactionBegunByTheApiEndsWithSql(): void
    {
        $this->driver->beginTransaction();
        $this->driver->executeStatement('COMMIT');
        self::assertFalse($this->driver->inTransaction());

        $this->driver->beginTransaction();
        $this->driver->executeStatement('CREATE TABLE IF NOT EXISTS wppack_tx_state (id int)');
        self::assertFalse($this->driver->inTransaction());
        $this->driver->executeStatement('DROP TABLE IF EXISTS wppack_tx_state');
    }

    #[Test]
    public function anErrorOfAPreparedStatementKeepsItsErrno(): void
    {
        try {
            $this->driver->executeStatement('INSERT INTO wppack_no_such_table VALUES (?)', [1]);
            self::fail('The INSERT should have failed.');
        } catch (DriverException $e) {
            // ER_NO_SUCH_TABLE
            self::assertSame(1146, $e->driverErrno);
        }
    }
}
