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

namespace WPPack\Component\Database\Bridge\AuroraDSQL;

use WPPack\Component\Database\Driver\DriverDefinition;
use WPPack\Component\Database\Driver\DriverFactoryInterface;
use WPPack\Component\Database\Driver\DriverField;
use WPPack\Component\Database\Driver\DriverInterface;
use WPPack\Component\Database\Exception\ConnectionException;
use WPPack\Component\Dsn\Dsn;

/**
 * Factory for Aurora DSQL connections.
 *
 * DSN format: dsql://admin:token@<cluster-id>.dsql.<region>.on.aws/postgres
 * Region is extracted from the endpoint hostname, that of AWS PrivateLink
 * (<cluster-id>.dsql-<id>.<region>.on.aws) included.
 */
final class AuroraDSQLDriverFactory implements DriverFactoryInterface
{
    /** The one database a cluster has. */
    private const DATABASE = 'postgres';

    public static function definitions(): array
    {
        return [
            new DriverDefinition(
                scheme: 'dsql',
                label: 'Aurora DSQL',
                fields: [
                    new DriverField('endpoint', 'Endpoint', required: true, dsnPart: 'host'),
                    new DriverField('username', 'Username', default: 'admin', dsnPart: 'user'),
                    new DriverField('database', 'Database', default: self::DATABASE, dsnPart: 'path'),
                ],
            ),
        ];
    }

    public function create(Dsn $dsn, array $options = []): DriverInterface
    {
        $endpoint = $dsn->getHost();
        if ($endpoint === null || $endpoint === '') {
            throw new ConnectionException('Aurora DSQL DSN is missing the endpoint (host component).');
        }

        $region = $options['region'] ?? $dsn->getOption('region') ?? $this->extractRegionFromEndpoint($endpoint) ?? self::regionFromEnvironment();

        // A token signed for another region is refused as a failed login, so
        // the region is not guessed. A token in the DSN is signed already.
        if ($region === null && $dsn->getPassword() === null) {
            throw new ConnectionException(\sprintf(
                'The AWS region of the Aurora DSQL endpoint "%s" is unknown. Add ?region=... to the DSN or set AWS_REGION.',
                $endpoint,
            ));
        }

        // The role decides what the token may do (DbConnectAdmin for admin):
        // a DSN that lost it does not connect as admin
        $username = $dsn->getUser();
        if ($username === null || $username === '') {
            throw new ConnectionException(\sprintf(
                'The DSN of the Aurora DSQL endpoint "%1$s" names no user. Add it, as in dsql://admin@%1$s/postgres.',
                $endpoint,
            ));
        }

        $occMaxRetries = $dsn->getOption('occMaxRetries');
        $tokenDurationSecs = $dsn->getOption('tokenDurationSecs');
        $identityCache = $dsn->getOption('identityCache');
        $database = ltrim($dsn->getPath() ?? '', '/');

        return new AuroraDSQLDriver(
            endpoint: $endpoint,
            region: $region ?? '',
            database: $database !== '' ? $database : self::DATABASE,
            username: $username,
            token: $dsn->getPassword(),
            tokenDurationSecs: $tokenDurationSecs !== null ? (int) $tokenDurationSecs : 900,
            occMaxRetries: $occMaxRetries !== null ? (int) $occMaxRetries : 3,
            credentialProvider: $options['credentialProvider'] ?? null,
            logger: $options['logger'] ?? null,
            searchPath: \WPPack\Component\Database\Bridge\PostgreSQL\PostgreSQLDriverFactory::parseSearchPath($dsn),
            identityCache: $identityCache !== null ? (int) $identityCache : 1,
        );
    }

    public function supports(Dsn $dsn): bool
    {
        return $dsn->getScheme() === 'dsql'
            && \function_exists('pg_connect');
    }

    /**
     * Extract region from DSQL endpoint hostname.
     *
     * Examples: abc123.dsql.us-east-1.on.aws → us-east-1
     *           abc123.dsql-fnh4.us-east-1.on.aws → us-east-1 (AWS PrivateLink)
     */
    private function extractRegionFromEndpoint(string $endpoint): ?string
    {
        if (preg_match('/\.dsql(?:-[^.]+)?\.([^.]+)\.on\.aws$/i', $endpoint, $m)) {
            return $m[1];
        }

        return null;
    }

    private static function regionFromEnvironment(): ?string
    {
        foreach (['AWS_REGION', 'AWS_DEFAULT_REGION'] as $name) {
            $region = getenv($name);
            if ($region !== false && $region !== '') {
                return $region;
            }
        }

        return null;
    }
}
