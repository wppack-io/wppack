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

use AsyncAws\Core\Credentials\Credentials;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\RequiresPhpExtension;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use WPPack\Component\Database\Bridge\AuroraDSQL\AuroraDSQLDriver;
use WPPack\Component\Database\Bridge\AuroraDSQL\AuroraDSQLDriverFactory;
use WPPack\Component\Database\Bridge\PostgreSQL\PostgreSQLDriver;
use WPPack\Component\Database\Exception\ConnectionException;
use WPPack\Component\Dsn\Dsn;

/**
 * What the proxy of the integration tests cannot show: the TLS settings and
 * the region and host an IAM token is signed for.
 */
#[RequiresPhpExtension('pgsql')]
final class ConnectionSettingsTest extends TestCase
{
    private const VARIABLES = ['AWS_REGION', 'AWS_DEFAULT_REGION', 'PGSSLROOTCERT'];

    /** @var array<string, string|false> */
    private array $environment = [];

    protected function setUp(): void
    {
        foreach (self::VARIABLES as $name) {
            $this->environment[$name] = getenv($name);
            putenv($name);
        }
    }

    protected function tearDown(): void
    {
        foreach ($this->environment as $name => $value) {
            putenv($value === false ? $name : $name . '=' . $value);
        }
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function endpoints(): iterable
    {
        yield 'public' => ['abc.dsql.ap-northeast-1.on.aws', 'ap-northeast-1'];
        yield 'AWS PrivateLink' => ['abc.dsql-fnh4.ap-northeast-1.on.aws', 'ap-northeast-1'];
        yield 'option before host' => ['abc.dsql.ap-northeast-1.on.aws/postgres?region=eu-west-1', 'eu-west-1'];
    }

    #[Test]
    #[DataProvider('endpoints')]
    public function theTokenIsSignedForTheRegionAndHostOfTheEndpoint(string $endpoint, string $region): void
    {
        putenv('AWS_REGION=us-west-2');

        $token = $this->tokenOf('dsql://admin@' . $endpoint);

        self::assertStringStartsWith(explode('/', $endpoint)[0] . '/', $token);
        self::assertStringContainsString('/' . $region . '/dsql/aws4_request', rawurldecode($token));
    }

    #[Test]
    public function theEnvironmentNamesTheRegionOfOtherHosts(): void
    {
        putenv('AWS_DEFAULT_REGION=eu-central-1');

        self::assertStringContainsString('/eu-central-1/dsql/', rawurldecode($this->tokenOf('dsql://admin@db.example.com/postgres')));
    }

    #[Test]
    public function anUnknownRegionIsNotGuessed(): void
    {
        $this->expectException(ConnectionException::class);
        $this->expectExceptionMessage('region');

        $this->tokenOf('dsql://admin@db.example.com/postgres');
    }

    #[Test]
    public function aGivenTokenNeedsNoRegion(): void
    {
        self::assertSame('given', $this->tokenOf('dsql://admin:given@db.example.com/postgres'));
    }

    #[Test]
    public function theCertificateIsCheckedAgainstTheSystemRoots(): void
    {
        $connectionString = $this->connectionString();

        self::assertStringContainsString("sslmode='verify-full'", $connectionString);
        if (version_compare(\PGSQL_LIBPQ_VERSION, '16.0', '>=')) {
            self::assertStringContainsString('sslrootcert=system', $connectionString);
        } else {
            self::assertStringNotContainsString('sslrootcert', $connectionString);
        }
    }

    #[Test]
    public function pgsslrootcertIsLeftToLibpq(): void
    {
        putenv('PGSSLROOTCERT=/etc/ssl/AmazonRootCA1.pem');

        self::assertStringNotContainsString('sslrootcert', $this->connectionString());
    }

    #[Test]
    public function theDatabaseIsPostgresUnlessNamed(): void
    {
        foreach (['' => 'postgres', '/' => 'postgres', '/other' => 'other'] as $path => $expected) {
            $driver = (new AuroraDSQLDriverFactory())->create(Dsn::fromString('dsql://admin:given@abc.dsql.us-east-1.on.aws' . $path));

            self::assertSame($expected, (new \ReflectionProperty(PostgreSQLDriver::class, 'database'))->getValue($driver));
        }
    }

    private function tokenOf(string $dsn): string
    {
        $driver = (new AuroraDSQLDriverFactory())->create(
            Dsn::fromString($dsn),
            ['credentialProvider' => new Credentials('AKIDEXAMPLE', 'example')],
        );
        $token = (new \ReflectionProperty(AuroraDSQLDriver::class, 'currentToken'))->getValue($driver);
        self::assertIsString($token);

        return $token;
    }

    private function connectionString(): string
    {
        $driver = new AuroraDSQLDriver('abc.dsql.us-east-1.on.aws', 'us-east-1', 'postgres', token: 'given');
        $value = (new \ReflectionMethod($driver, 'buildConnectionString'))->invoke($driver);
        self::assertIsString($value);

        return $value;
    }
}
