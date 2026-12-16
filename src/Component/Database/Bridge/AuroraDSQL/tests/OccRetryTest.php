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

namespace WPPack\Component\Database\Bridge\AuroraDSQL\Tests;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use WPPack\Component\Database\Exception\DriverException;
use WPPack\Component\Database\Exception\QueryException;

/**
 * Tests for Aurora DSQL's OCC retry loop — the exponential-backoff +
 * decorrelated-jitter helper that re-runs a transaction / statement
 * after SQLSTATE 40001 / OC000 / OC001 conflicts. Drive the private
 * executeWithOccRetry() via reflection on a slim subclass so we don't
 * need a live DSQL cluster.
 */
final class OccRetryTest extends TestCase
{
    private static function driverWithMaxRetries(int $maxRetries): object
    {
        // Slim harness that exposes the OCC retry method without going
        // through connection setup. AuroraDSQLDriver's constructor
        // requires async-aws/core wiring; we sidestep it via
        // ReflectionClass::newInstanceWithoutConstructor + property
        // injection.
        $class = new \ReflectionClass(\WPPack\Component\Database\Bridge\AuroraDSQL\AuroraDSQLDriver::class);
        $driver = $class->newInstanceWithoutConstructor();

        $class->getProperty('occMaxRetries')->setValue($driver, $maxRetries);
        // executeWithOccRetry reads $this->logger; initialise to null so
        // uninitialised-property access doesn't derail the test.
        $class->getProperty('logger')->setValue($driver, null);

        return $driver;
    }

    private static function invokeRetry(object $driver, \Closure $operation): mixed
    {
        $class = new \ReflectionClass(\WPPack\Component\Database\Bridge\AuroraDSQL\AuroraDSQLDriver::class);
        $method = $class->getMethod('executeWithOccRetry');

        return $method->invoke($driver, $operation);
    }

    #[Test]
    public function nonOccErrorsDoNotRetry(): void
    {
        $driver = self::driverWithMaxRetries(3);

        $attempts = 0;
        $caught = false;
        try {
            self::invokeRetry($driver, function () use (&$attempts): int {
                ++$attempts;
                throw new DriverException('syntax error — not a conflict', 42);
            });
        } catch (DriverException $e) {
            $caught = true;
            self::assertSame(42, $e->getCode());
        }

        self::assertTrue($caught);
        self::assertSame(1, $attempts, 'Non-OCC errors must NOT be retried.');
    }

    #[Test]
    public function occErrorRetriesExactlyOccMaxRetriesTimes(): void
    {
        $driver = self::driverWithMaxRetries(3);

        $attempts = 0;
        $caught = false;
        try {
            self::invokeRetry($driver, function () use (&$attempts): int {
                ++$attempts;
                throw new DriverException('ERROR:  change conflicts with another transaction (OC000)');
            });
        } catch (DriverException) {
            $caught = true;
        }

        self::assertTrue($caught);
        // 1 initial call + 3 retries = 4 total invocations.
        self::assertSame(4, $attempts);
    }

    #[Test]
    public function occErrorStopsRetryingWhenOperationSucceeds(): void
    {
        $driver = self::driverWithMaxRetries(3);

        $attempts = 0;
        $result = self::invokeRetry($driver, function () use (&$attempts): string {
            ++$attempts;
            if ($attempts < 2) {
                throw new DriverException('ERROR:  change conflicts with another transaction (OC000)');
            }

            return 'ok';
        });

        self::assertSame('ok', $result);
        self::assertSame(2, $attempts, 'Retry must stop as soon as the operation succeeds.');
    }

    #[Test]
    public function zeroRetriesPassesThroughWithoutRetry(): void
    {
        $driver = self::driverWithMaxRetries(0);

        $attempts = 0;
        $caught = false;
        try {
            self::invokeRetry($driver, function () use (&$attempts): int {
                ++$attempts;
                throw new DriverException('ERROR:  change conflicts with another transaction (OC000)');
            });
        } catch (DriverException) {
            $caught = true;
        }

        self::assertTrue($caught);
        self::assertSame(1, $attempts, 'occMaxRetries=0 must not retry even on OCC errors.');
    }

    /**
     * @return iterable<string, array{\Throwable, int}>
     */
    public static function failures(): iterable
    {
        $conflict = 'ERROR:  change conflicts with another transaction (OC000)';

        yield 'data conflict' => [new DriverException($conflict), 2];
        yield 'schema conflict' => [new DriverException('ERROR:  schema has been updated by another transaction (OC001)'), 2];
        yield 'with the SQLSTATE at the end' => [new DriverException('ERROR: change conflicts with another transaction (SQLSTATE 40001)'), 2];
        yield 'verbose' => [new DriverException("ERROR:  40001: change conflicts with another transaction\nLOCATION:  x"), 2];
        yield 'of PostgreSQL' => [new DriverException('ERROR:  could not serialize access due to concurrent update'), 2];
        yield 'wrapped by Connection' => [new QueryException('UPDATE t SET a = 1', $conflict, new DriverException($conflict)), 2];

        yield 'the digits in a key' => [new DriverException("ERROR:  duplicate key value violates unique constraint \"t_pkey\"\nDETAIL:  Key (id)=(40001) already exists."), 1];
        yield 'the code in a key' => [new DriverException("ERROR:  duplicate key value violates unique constraint \"t_code\"\nDETAIL:  Key (code)=(OC000) already exists."), 1];
        yield 'the digits in a value' => [new DriverException('ERROR:  invalid input syntax for type integer: "40001x"'), 1];
        yield 'the digits in the query' => [new QueryException('SELECT 40001', 'ERROR:  syntax error'), 1];
        yield 'of the callback itself' => [new \RuntimeException($conflict), 1];
    }

    #[Test]
    #[DataProvider('failures')]
    public function onlyConflictsAreRetried(\Throwable $failure, int $expected): void
    {
        $attempts = 0;
        try {
            self::invokeRetry(self::driverWithMaxRetries(1), function () use (&$attempts, $failure): never {
                ++$attempts;
                throw $failure;
            });
        } catch (\Throwable $e) {
            self::assertSame($failure, $e);
        }

        self::assertSame($expected, $attempts);
    }

    #[Test]
    public function serverUnavailableIsRetriedOnlyWhenNothingCanHaveChanged(): void
    {
        $class = new \ReflectionClass(\WPPack\Component\Database\Bridge\AuroraDSQL\AuroraDSQLDriver::class);
        $driver = self::driverWithMaxRetries(1);

        foreach ([[null, 1], [static fn(): bool => false, 1], [static fn(): bool => true, 2]] as [$repeatable, $expected]) {
            $attempts = 0;
            try {
                $class->getMethod('executeWithOccRetry')->invoke($driver, function () use (&$attempts): never {
                    ++$attempts;
                    throw new DriverException('ERROR:  server unavailable');
                }, $repeatable);
                self::fail('The last failure is reported.');
            } catch (DriverException) {
                self::assertSame($expected, $attempts);
            }
        }
    }
}
