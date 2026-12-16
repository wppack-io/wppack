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
use WPPack\Component\Database\Exception\DriverException;
use WPPack\Component\Dsn\Dsn;

/**
 * Regression test for PostgreSQLDriver::throwQueryError() — the gone-away
 * detection path that drops the stale pg handle and lets the next
 * ensureConnected() reopen transparently after a pg_terminate_backend()
 * or TCP RST.
 */
final class PostgreSQLGoneAwayTest extends TestCase
{
    private PostgreSQLDriver $driver;

    protected function setUp(): void
    {
        $dsn = $_SERVER['DATABASE_DSN'] ?? $_ENV['DATABASE_DSN'] ?? '';
        if (!is_string($dsn) || !str_starts_with($dsn, 'pgsql:')) {
            self::markTestSkipped('Requires pgsql DSN');
        }

        $parsed = Dsn::fromString($dsn);
        $this->driver = new PostgreSQLDriver(
            host: $parsed->getHost() ?? '127.0.0.1',
            username: $parsed->getUser() ?? 'wppack',
            password: $parsed->getPassword() ?? 'wppack',
            database: ltrim($parsed->getPath() ?? '', '/') ?: 'wppack_test',
            port: $parsed->getPort() ?? 5432,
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
    public function terminateBackendDropsHandleAndNextQueryReconnects(): void
    {
        // The next query should fail with a gone-away-style error, the driver
        // should drop the connection, and the query AFTER that should succeed.
        $this->terminateSession();

        $caught = false;
        try {
            $this->driver->executeQuery('SELECT 1');
        } catch (DriverException) {
            $caught = true;
        }
        self::assertTrue($caught, 'First post-terminate query must raise a DriverException.');

        $again = $this->driver->executeQuery('SELECT 2 AS n');
        self::assertSame(2, (int) $again->fetchOne(), 'Second post-terminate query must succeed after transparent reconnect.');
    }

    #[Test]
    public function beginTransactionReconnectsAfterOneFailure(): void
    {
        $this->terminateSession();

        $this->assertFails($this->driver->beginTransaction(...));

        $this->driver->beginTransaction();
        self::assertTrue($this->driver->inTransaction());
        $this->driver->rollBack();
    }

    #[Test]
    public function aTransactionEndsWithItsSession(): void
    {
        $this->driver->beginTransaction();
        $this->terminateSession();

        $this->assertFails($this->driver->commit(...));

        self::assertFalse($this->driver->inTransaction());
        self::assertSame(2, (int) $this->driver->executeQuery('SELECT 2')->fetchOne());
    }

    private function assertFails(\Closure $operation): void
    {
        try {
            $operation();
        } catch (DriverException) {
            return;
        }

        self::fail('The session is gone.');
    }

    /**
     * Ends the session of the driver from a second connection.
     */
    private function terminateSession(): void
    {
        $result = $this->driver->executeQuery('SELECT pg_backend_pid() AS pid');
        $pid = (int) $result->fetchOne();
        self::assertGreaterThan(0, $pid);

        $parsed = Dsn::fromString((string) ($_SERVER['DATABASE_DSN'] ?? ''));
        $admin = pg_connect(\sprintf(
            'host=%s port=%d user=%s password=%s dbname=%s',
            $parsed->getHost() ?? '127.0.0.1',
            $parsed->getPort() ?? 5432,
            $parsed->getUser() ?? 'wppack',
            $parsed->getPassword() ?? 'wppack',
            ltrim($parsed->getPath() ?? '', '/') ?: 'wppack_test',
        ));
        self::assertNotFalse($admin);

        pg_query($admin, \sprintf('SELECT pg_terminate_backend(%d)', $pid));
        pg_close($admin);

        usleep(100_000);
    }
}
