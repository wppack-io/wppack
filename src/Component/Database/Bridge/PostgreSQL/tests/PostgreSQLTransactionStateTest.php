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

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use WPPack\Component\Database\Bridge\PostgreSQL\PostgreSQLDriver;
use WPPack\Component\Database\Connection;

/**
 * Transactions begun by SQL, as $wpdb->query('START TRANSACTION') does.
 */
final class PostgreSQLTransactionStateTest extends TestCase
{
    private PostgreSQLDriver $driver;

    protected function setUp(): void
    {
        $host = $_SERVER['WPPACK_TEST_PGSQL_HOST'] ?? $_ENV['WPPACK_TEST_PGSQL_HOST'] ?? '';

        if (!\is_string($host) || $host === '') {
            self::markTestSkipped('Requires WPPACK_TEST_PGSQL_HOST.');
        }

        $this->driver = new PostgreSQLDriver(
            host: $host,
            username: (string) ($_SERVER['WPPACK_TEST_PGSQL_USER'] ?? $_ENV['WPPACK_TEST_PGSQL_USER'] ?? 'wppack'),
            password: (string) ($_SERVER['WPPACK_TEST_PGSQL_PASSWORD'] ?? $_ENV['WPPACK_TEST_PGSQL_PASSWORD'] ?? 'wppack'),
            database: (string) ($_SERVER['WPPACK_TEST_PGSQL_DATABASE'] ?? $_ENV['WPPACK_TEST_PGSQL_DATABASE'] ?? 'wppack_test'),
            port: (int) ($_SERVER['WPPACK_TEST_PGSQL_PORT'] ?? $_ENV['WPPACK_TEST_PGSQL_PORT'] ?? '5432'),
        );
        $this->driver->executeStatement('CREATE TEMPORARY TABLE tx_state (id int)');
    }

    protected function tearDown(): void
    {
        if (isset($this->driver)) {
            $this->driver->close();
        }
    }

    #[Test]
    public function aTransactionBegunBySqlIsOpenUntilSqlEndsIt(): void
    {
        $this->driver->executeStatement('BEGIN');
        self::assertTrue($this->driver->inTransaction());

        // An error leaves it open until it is rolled back
        try {
            $this->driver->executeStatement('SELECT * FROM no_such_table');
        } catch (\Throwable) {
        }
        self::assertTrue($this->driver->inTransaction());

        $this->driver->executeStatement('ROLLBACK');
        self::assertFalse($this->driver->inTransaction());
    }

    #[Test]
    public function transactionalJoinsATransactionBegunBySql(): void
    {
        $connection = new Connection($this->driver);
        $connection->executeStatement('BEGIN');
        $connection->transactional(static fn(Connection $inner): int => $inner->executeStatement('INSERT INTO tx_state VALUES (1)'));

        // The callback's row is undone with the caller's transaction
        $connection->executeStatement('ROLLBACK');
        self::assertSame(0, (int) $connection->fetchOne('SELECT COUNT(*) FROM tx_state'));
    }

    #[Test]
    public function aTransactionBegunByTheApiEndsWithSql(): void
    {
        $this->driver->beginTransaction();
        $this->driver->executeStatement('/* app */ COMMIT');

        self::assertFalse($this->driver->inTransaction());
    }
}
