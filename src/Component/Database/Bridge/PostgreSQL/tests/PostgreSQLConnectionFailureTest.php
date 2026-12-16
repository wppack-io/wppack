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

use PHPUnit\Framework\Attributes\RequiresPhpExtension;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use WPPack\Component\Database\Bridge\PostgreSQL\PostgreSQLDriver;
use WPPack\Component\Database\Exception\ConnectionException;

#[RequiresPhpExtension('pgsql')]
final class PostgreSQLConnectionFailureTest extends TestCase
{
    #[Test]
    public function theReasonIsReportedWithoutThePassword(): void
    {
        // Nothing listens on port 1. The password is also the address,
        // which the message contains.
        $driver = new PostgreSQLDriver('127.0.0.1', 'wppack', '127.0.0.1', 'wppack', 1);

        try {
            $driver->connect();
            self::fail('There is no server on port 1.');
        } catch (ConnectionException $e) {
            self::assertStringContainsString('Connection refused', $e->getMessage());
            self::assertStringContainsString('********', $e->getMessage());
            self::assertStringNotContainsString('127.0.0.1', $e->getMessage());
        }
    }
}
