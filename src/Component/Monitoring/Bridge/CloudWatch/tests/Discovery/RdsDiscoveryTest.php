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

namespace WPPack\Component\Monitoring\Bridge\CloudWatch\Tests\Discovery;

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use WPPack\Component\Monitoring\Bridge\CloudWatch\Discovery\RdsDiscovery;

final class RdsDiscoveryTest extends TestCase
{
    // DB_HOST is defined by WordPress bootstrap pointing to the test MySQL,
    // which is not an RDS endpoint. We verify that non-RDS hosts are ignored.

    #[Test]
    public function returnsEmptyWhenHostIsNotRds(): void
    {
        $discovery = new RdsDiscovery();

        // Test environment DB_HOST (localhost / docker) is not an RDS endpoint
        self::assertSame([], $discovery->getProviders());
    }

    #[Test]
    public function implementsMonitoringProviderInterface(): void
    {
        $discovery = new RdsDiscovery();

        self::assertInstanceOf(\WPPack\Component\Monitoring\MonitoringProviderInterface::class, $discovery);
    }

    #[Test]
    public function findsTheClusterOfDatabaseDsn(): void
    {
        if (\defined('DATABASE_DSN')) {
            self::markTestSkipped('DATABASE_DSN already defined by bootstrap; cannot override in-process.');
        }

        $previous = $_ENV['DATABASE_DSN'] ?? null;
        $_ENV['DATABASE_DSN'] = 'postgresql://u:p@site.cluster-abc123.ap-northeast-1.rds.amazonaws.com:5432/db';
        try {
            $providers = (new RdsDiscovery())->getProviders();
        } finally {
            if ($previous === null) {
                unset($_ENV['DATABASE_DSN']);
            } else {
                $_ENV['DATABASE_DSN'] = $previous;
            }
        }

        self::assertCount(1, $providers);
        self::assertSame('ap-northeast-1', $providers[0]->settings->region);
        self::assertSame(['DBClusterIdentifier' => 'site'], $providers[0]->metrics[0]->dimensions);
    }
}
