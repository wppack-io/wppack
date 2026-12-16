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

use AsyncAws\Core\Credentials\CredentialProvider;
use Psr\Log\LoggerInterface;
use WPPack\Component\Database\Bridge\AuroraDSQL\AuroraDSQLDriver;
use WPPack\Component\Dsn\Dsn;

/**
 * Connects the driver to dsqlproxy, which accepts and refuses SQL the way
 * Aurora DSQL does (bin/test-services). The proxy has no TLS and no IAM, so
 * only the connection string differs from production.
 */
trait DSQLProxyTrait
{
    private function connectToProxy(?LoggerInterface $logger = null, ?CredentialProvider $credentials = null): AuroraDSQLDriver
    {
        $value = $_SERVER['WPPACK_TEST_DSQL_DSN'] ?? '';
        if (!\is_string($value) || $value === '') {
            self::markTestSkipped('Requires WPPACK_TEST_DSQL_DSN (bin/test-services).');
        }

        $dsn = Dsn::fromString($value);
        $connectionString = \sprintf(
            'host=%s port=%d dbname=%s user=%s password=%s sslmode=disable',
            $dsn->getHost(),
            $dsn->getPort(),
            ltrim((string) $dsn->getPath(), '/'),
            $dsn->getUser(),
            $dsn->getPassword(),
        );

        $driver = new class ($connectionString, $logger, $credentials) extends AuroraDSQLDriver {
            public function __construct(private readonly string $connectionString, ?LoggerInterface $logger, ?CredentialProvider $credentials)
            {
                parent::__construct('proxy.dsql.us-east-1.on.aws', 'us-east-1', 'postgres', token: $credentials === null ? 'unused' : null, credentialProvider: $credentials, logger: $logger);
            }

            protected function buildConnectionString(): string
            {
                return $this->connectionString;
            }
        };
        $driver->connect();

        return $driver;
    }
}
