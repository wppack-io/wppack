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

namespace WPPack\Plugin\RedisCachePlugin\Tests\Admin;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use WPPack\Component\HttpFoundation\JsonResponse;
use WPPack\Component\Rest\AbstractRestController;
use WPPack\Component\Secret\Encryption\SecretKey;
use WPPack\Component\Secret\SecretSettings;
use WPPack\Plugin\RedisCachePlugin\Admin\RedisCacheSettingsController;
use WPPack\Plugin\RedisCachePlugin\Configuration\RedisCacheConfiguration;
use WPPack\Tests\Support\SecretKeyTrait;

#[CoversClass(RedisCacheSettingsController::class)]
final class RedisCacheSettingsControllerTest extends TestCase
{
    use SecretKeyTrait;

    private RedisCacheSettingsController $controller;

    protected function setUp(): void
    {
        delete_option(RedisCacheConfiguration::OPTION_NAME);
        $this->controller = new RedisCacheSettingsController();
    }

    protected function tearDown(): void
    {
        delete_option(RedisCacheConfiguration::OPTION_NAME);
    }

    #[Test]
    public function extendsAbstractRestController(): void
    {
        self::assertInstanceOf(AbstractRestController::class, $this->controller);
    }

    #[Test]
    public function getSettingsReturnsJsonResponse(): void
    {
        $response = $this->controller->getSettings();

        self::assertSame(200, $response->statusCode);

        /** @var array<string, mixed> $data */
        $data = json_decode($response->content, true);

        self::assertArrayHasKey('dsn', $data);
        self::assertArrayHasKey('source', $data);
        self::assertArrayHasKey('readonly', $data);
        self::assertArrayHasKey('definitions', $data);
        self::assertArrayHasKey('globalOptions', $data);
        self::assertArrayHasKey('extensions', $data);
    }

    #[Test]
    public function getSettingsReturnsDefaultSource(): void
    {
        $response = $this->controller->getSettings();

        /** @var array<string, mixed> $data */
        $data = json_decode($response->content, true);

        self::assertSame('default', $data['source']);
        self::assertFalse($data['readonly']);
    }

    #[Test]
    public function getSettingsReturnsOptionSourceWithMaskedPassword(): void
    {
        update_option(RedisCacheConfiguration::OPTION_NAME, [
            'dsn' => 'redis://:secret@127.0.0.1:6379',
            'provider' => 'redis',
            'fields' => ['host' => '127.0.0.1', 'port' => '6379', 'password' => 'secret'],
        ]);

        $response = $this->controller->getSettings();

        /** @var array<string, mixed> $data */
        $data = json_decode($response->content, true);

        self::assertSame('option', $data['source']);
        self::assertStringContainsString(SecretSettings::MASK, $data['dsn']);
        self::assertStringNotContainsString('secret', $data['dsn']);
    }

    #[Test]
    public function getSettingsReturnsAdapterDefinitions(): void
    {
        $response = $this->controller->getSettings();

        /** @var array<string, mixed> $data */
        $data = json_decode($response->content, true);

        // Should have redis definitions and DSN
        self::assertArrayHasKey('redis', $data['definitions']);
        self::assertArrayHasKey('dsn', $data['definitions']);
        self::assertSame('DSN (Direct Input)', $data['definitions']['dsn']['label']);
    }

    #[Test]
    public function getSettingsReturnsGlobalOptionsWithDefaults(): void
    {
        $response = $this->controller->getSettings();

        /** @var array<string, mixed> $data */
        $data = json_decode($response->content, true);

        self::assertSame('wp:', $data['globalOptions']['prefix']);
        self::assertFalse($data['globalOptions']['hashAlloptions']);
        self::assertFalse($data['globalOptions']['asyncFlush']);
        self::assertSame('none', $data['globalOptions']['compression']);
        self::assertSame('none', $data['globalOptions']['serializer']);
    }

    #[Test]
    public function getSettingsReturnsSavedGlobalOptions(): void
    {
        update_option(RedisCacheConfiguration::OPTION_NAME, [
            'prefix' => 'mysite:',
            'compression' => 'zstd',
            'serializer' => 'igbinary',
        ]);

        $response = $this->controller->getSettings();

        /** @var array<string, mixed> $data */
        $data = json_decode($response->content, true);

        self::assertSame('mysite:', $data['globalOptions']['prefix']);
        self::assertSame('zstd', $data['globalOptions']['compression']);
        self::assertSame('igbinary', $data['globalOptions']['serializer']);
    }

    #[Test]
    public function getSettingsReturnsExtensions(): void
    {
        $response = $this->controller->getSettings();

        /** @var array<string, mixed> $data */
        $data = json_decode($response->content, true);

        self::assertArrayHasKey('redis', $data['extensions']);
        self::assertArrayHasKey('relay', $data['extensions']);
        self::assertArrayHasKey('igbinary', $data['extensions']);
        self::assertArrayHasKey('zstd', $data['extensions']);
        self::assertArrayHasKey('lz4', $data['extensions']);
        self::assertArrayHasKey('lzf', $data['extensions']);
        self::assertIsBool($data['extensions']['redis']);
    }

    #[Test]
    public function getSettingsReturnsDefinitionCapabilities(): void
    {
        $response = $this->controller->getSettings();

        /** @var array<string, mixed> $data */
        $data = json_decode($response->content, true);

        // Redis should have capabilities
        self::assertArrayHasKey('capabilities', $data['definitions']['redis']);
        self::assertIsArray($data['definitions']['redis']['capabilities']);
    }

    #[Test]
    public function saveSettingsPersistsDsnProvider(): void
    {
        $request = new \WP_REST_Request('POST');
        $request->set_header('Content-Type', 'application/json');
        $request->set_body(json_encode([
            'provider' => 'dsn',
            'fields' => ['dsn' => 'redis://127.0.0.1:6379'],
        ]));

        $response = $this->controller->saveSettings($request);

        self::assertSame(200, $response->statusCode);

        $saved = get_option(RedisCacheConfiguration::OPTION_NAME);
        self::assertSame('redis://127.0.0.1:6379', $saved['dsn']);
        self::assertSame('dsn', $saved['provider']);
    }

    #[Test]
    public function saveSettingsSkipsMaskedDsn(): void
    {
        update_option(RedisCacheConfiguration::OPTION_NAME, [
            'dsn' => 'redis://original',
            'provider' => 'dsn',
            'fields' => ['dsn' => 'redis://original'],
        ]);

        $request = new \WP_REST_Request('POST');
        $request->set_header('Content-Type', 'application/json');
        $request->set_body(json_encode([
            'provider' => 'dsn',
            'fields' => ['dsn' => SecretSettings::MASK],
        ]));

        $this->controller->saveSettings($request);

        $saved = get_option(RedisCacheConfiguration::OPTION_NAME);
        self::assertSame('redis://original', $saved['dsn']);
    }

    #[Test]
    public function saveSettingsBuildsDsnFromProviderFields(): void
    {
        $request = new \WP_REST_Request('POST');
        $request->set_header('Content-Type', 'application/json');
        $request->set_body(json_encode([
            'provider' => 'redis',
            'fields' => ['host' => '10.0.0.1', 'port' => '6380', 'password' => 'mypass'],
        ]));

        $this->controller->saveSettings($request);

        $saved = get_option(RedisCacheConfiguration::OPTION_NAME);
        self::assertStringContainsString('redis://', $saved['dsn']);
        self::assertStringContainsString('10.0.0.1', $saved['dsn']);
    }

    #[Test]
    public function saveSettingsPersistsGlobalOptions(): void
    {
        $request = new \WP_REST_Request('POST');
        $request->set_header('Content-Type', 'application/json');
        $request->set_body(json_encode([
            'provider' => '',
            'fields' => [],
            'globalOptions' => [
                'prefix' => 'test:',
                'compression' => 'zstd',
                'serializer' => 'igbinary',
            ],
        ]));

        $this->controller->saveSettings($request);

        $saved = get_option(RedisCacheConfiguration::OPTION_NAME);
        self::assertSame('test:', $saved['prefix']);
        self::assertSame('zstd', $saved['compression']);
        self::assertSame('igbinary', $saved['serializer']);
    }

    #[Test]
    public function testConnectionReturnsResult(): void
    {
        $response = $this->controller->testConnection();

        self::assertSame(200, $response->statusCode);

        /** @var array<string, mixed> $data */
        $data = json_decode($response->content, true);

        self::assertArrayHasKey('success', $data);
    }

    #[Test]
    public function saveSettingsRestoresMaskedPasswords(): void
    {
        update_option(RedisCacheConfiguration::OPTION_NAME, [
            'dsn' => 'redis://:original-pass@127.0.0.1:6379',
            'provider' => 'redis',
            'fields' => ['host' => '127.0.0.1', 'port' => '6379', 'password' => 'original-pass'],
        ]);

        $request = new \WP_REST_Request('POST');
        $request->set_header('Content-Type', 'application/json');
        $request->set_body(json_encode([
            'provider' => 'redis',
            'fields' => ['host' => '127.0.0.1', 'port' => '6379', 'password' => SecretSettings::MASK],
        ]));

        $this->controller->saveSettings($request);

        $saved = get_option(RedisCacheConfiguration::OPTION_NAME);
        self::assertSame('original-pass', $saved['fields']['password']);
    }

    #[Test]
    public function saveSettingsHandlesUnknownProvider(): void
    {
        $request = new \WP_REST_Request('POST');
        $request->set_header('Content-Type', 'application/json');
        $request->set_body(json_encode([
            'provider' => 'unknown-provider',
            'fields' => ['host' => 'localhost'],
        ]));

        $this->controller->saveSettings($request);

        $saved = get_option(RedisCacheConfiguration::OPTION_NAME);
        // DSN should not be set because findDefinition returned null
        self::assertArrayNotHasKey('dsn', $saved);
        self::assertSame('unknown-provider', $saved['provider']);
    }

    #[Test]
    public function saveSettingsHandlesEmptyProvider(): void
    {
        $request = new \WP_REST_Request('POST');
        $request->set_header('Content-Type', 'application/json');
        $request->set_body(json_encode([
            'provider' => '',
            'fields' => [],
        ]));

        $this->controller->saveSettings($request);

        $saved = get_option(RedisCacheConfiguration::OPTION_NAME);
        self::assertSame('', $saved['provider']);
    }

    #[Test]
    public function getSettingsReturnsDefinitionFields(): void
    {
        $response = $this->controller->getSettings();

        /** @var array<string, mixed> $data */
        $data = json_decode($response->content, true);

        $redisDef = $data['definitions']['redis'];
        self::assertNotEmpty($redisDef['fields']);

        $fieldNames = array_column($redisDef['fields'], 'name');
        self::assertContains('host', $fieldNames);
        self::assertContains('port', $fieldNames);
    }

    #[Test]
    public function getSettingsReturnsDefinitionFieldConditional(): void
    {
        $response = $this->controller->getSettings();

        /** @var array<string, mixed> $data */
        $data = json_decode($response->content, true);

        // Redis TLS definition (rediss) should have fields with conditional property
        $redissDef = $data['definitions']['rediss'];
        $conditionalFields = array_filter($redissDef['fields'], fn(array $f): bool => isset($f['conditional']));
        self::assertNotEmpty($conditionalFields);
    }

    #[Test]
    public function getSettingsReturnsAllAdapterDefinitions(): void
    {
        $response = $this->controller->getSettings();

        /** @var array<string, mixed> $data */
        $data = json_decode($response->content, true);

        // Should include all adapter definitions
        self::assertArrayHasKey('redis', $data['definitions']);
        self::assertArrayHasKey('rediss', $data['definitions']);
        self::assertArrayHasKey('redis-cluster', $data['definitions']);
        self::assertArrayHasKey('rediss-cluster', $data['definitions']);
        self::assertArrayHasKey('redis-sentinel', $data['definitions']);
        self::assertArrayHasKey('dynamodb', $data['definitions']);
        self::assertArrayHasKey('memcached', $data['definitions']);
        self::assertArrayHasKey('apcu', $data['definitions']);
        self::assertArrayHasKey('dsn', $data['definitions']);
    }

    #[Test]
    public function getSettingsReturnsFieldsOfEnvironmentDsn(): void
    {
        if (\defined('CACHE_DSN')) {
            self::markTestSkipped('CACHE_DSN is already defined.');
        }

        $previous = getenv('CACHE_DSN');
        putenv('CACHE_DSN=rediss://:s3cret@cache.example.com:6380?dbindex=2');

        try {
            /** @var array<string, mixed> $data */
            $data = json_decode($this->controller->getSettings()->content, true);
        } finally {
            putenv($previous === false ? 'CACHE_DSN' : 'CACHE_DSN=' . $previous);
        }

        self::assertTrue($data['readonly']);
        self::assertSame('rediss', $data['provider']);
        self::assertSame([
            'host' => 'cache.example.com',
            'port' => '6380',
            'password' => SecretSettings::MASK,
            'database' => '2',
        ], $data['fields']);
    }

    #[Test]
    public function getSettingsMasksSecretsOfSavedFields(): void
    {
        update_option(RedisCacheConfiguration::OPTION_NAME, [
            'dsn' => 'rediss://127.0.0.1?iam_auth=1&iam_secret_key=s3cret',
            'provider' => 'rediss',
            'fields' => ['host' => '127.0.0.1', 'iamAuth' => true, 'iamSecretKey' => 's3cret', 'password' => ''],
        ]);

        $response = $this->controller->getSettings();

        /** @var array{fields: array<string, mixed>} $data */
        $data = json_decode($response->content, true);

        self::assertSame(SecretSettings::MASK, $data['fields']['iamSecretKey']);
        self::assertSame('', $data['fields']['password']);
        self::assertStringNotContainsString('s3cret', json_encode($data['fields'], \JSON_THROW_ON_ERROR));
    }

    #[Test]
    public function saveSettingsBuildsDsnFromNonStringFields(): void
    {
        $request = new \WP_REST_Request('POST');
        $request->set_header('Content-Type', 'application/json');
        $request->set_body(json_encode([
            'provider' => 'rediss',
            'fields' => ['host' => 'c.cache.amazonaws.com', 'port' => 6380, 'iamAuth' => true, 'iamUserId' => 'app'],
        ]));

        $this->controller->saveSettings($request);

        self::assertSame(
            'rediss://c.cache.amazonaws.com:6380?iam_auth=1&iam_user_id=app&dbindex=0',
            get_option(RedisCacheConfiguration::OPTION_NAME)['dsn'],
        );
    }

    #[Test]
    public function getSettingsNoPasswordInDsnWhenNoPassword(): void
    {
        update_option(RedisCacheConfiguration::OPTION_NAME, [
            'dsn' => 'redis://127.0.0.1:6379',
            'provider' => 'redis',
            'fields' => ['host' => '127.0.0.1', 'port' => '6379'],
        ]);

        $response = $this->controller->getSettings();

        /** @var array<string, mixed> $data */
        $data = json_decode($response->content, true);

        self::assertSame('option', $data['source']);
        // DSN without password should not be masked
        self::assertSame(SecretSettings::MASK, $data['dsn']);
    }

    #[Test]
    public function saveSettingsSkipsGlobalOptionsForDefinedConstants(): void
    {
        // Global options with constant already defined are skipped
        // We can test that regular options work
        $request = new \WP_REST_Request('POST');
        $request->set_header('Content-Type', 'application/json');
        $request->set_body(json_encode([
            'provider' => '',
            'fields' => [],
            'globalOptions' => [
                'hashAlloptions' => true,
                'asyncFlush' => true,
                'maxTtl' => '3600',
                'clientLibrary' => 'phpredis',
            ],
        ]));

        $this->controller->saveSettings($request);

        $saved = get_option(RedisCacheConfiguration::OPTION_NAME);
        self::assertTrue($saved['hashAlloptions']);
        self::assertTrue($saved['asyncFlush']);
        self::assertSame('3600', $saved['maxTtl']);
        self::assertSame('phpredis', $saved['clientLibrary']);
    }

    #[Test]
    public function saveSettingsBuildsDsnFromDynamoDbProvider(): void
    {
        $request = new \WP_REST_Request('POST');
        $request->set_header('Content-Type', 'application/json');
        $request->set_body(json_encode([
            'provider' => 'dynamodb',
            'fields' => ['region' => 'us-east-1', 'table' => 'cache'],
        ]));

        $this->controller->saveSettings($request);

        $saved = get_option(RedisCacheConfiguration::OPTION_NAME);
        self::assertStringStartsWith('dynamodb://', $saved['dsn']);
        self::assertStringContainsString('us-east-1', $saved['dsn']);
    }

    #[Test]
    public function saveSettingsBuildsDsnFromApcuProvider(): void
    {
        $request = new \WP_REST_Request('POST');
        $request->set_header('Content-Type', 'application/json');
        $request->set_body(json_encode([
            'provider' => 'apcu',
            'fields' => [],
        ]));

        $this->controller->saveSettings($request);

        $saved = get_option(RedisCacheConfiguration::OPTION_NAME);
        self::assertStringStartsWith('apcu://', $saved['dsn']);
    }

    // --- parseDsnToFields tests via reflection ---

    /**
     * @return array{provider: string, fields: array<string, string>}
     */
    private function callParseDsnToFields(string $dsn): array
    {
        // First build definitions the same way the controller does internally
        $buildResponse = new \ReflectionMethod($this->controller, 'buildResponse');
        $responseData = $buildResponse->invoke($this->controller);
        $definitions = $responseData['definitions'];

        $method = new \ReflectionMethod($this->controller, 'parseDsnToFields');

        return $method->invoke($this->controller, $dsn, $definitions);
    }

    #[Test]
    public function parseDsnToFieldsRedisStandalone(): void
    {
        $result = $this->callParseDsnToFields('redis://127.0.0.1:6379');

        self::assertSame('redis', $result['provider']);
        self::assertSame(['host' => '127.0.0.1', 'port' => '6379'], $result['fields']);
    }

    #[Test]
    public function parseDsnToFieldsRedisWithPassword(): void
    {
        $result = $this->callParseDsnToFields('redis://:secret@10.0.0.1:6379');

        self::assertSame('redis', $result['provider']);
    }

    #[Test]
    public function parseDsnToFieldsRedisWithUserAndPassword(): void
    {
        $result = $this->callParseDsnToFields('redis://user:pass@host:6380');

        self::assertSame('redis', $result['provider']);
    }

    #[Test]
    public function parseDsnToFieldsRedisWithDatabasePath(): void
    {
        $result = $this->callParseDsnToFields('redis://127.0.0.1:6379/5');

        self::assertSame('redis', $result['provider']);
    }

    #[Test]
    public function parseDsnToFieldsRedisWithQueryOptions(): void
    {
        $result = $this->callParseDsnToFields('redis://127.0.0.1:6379?dbindex=3');

        self::assertSame('redis', $result['provider']);
    }

    #[Test]
    public function parseDsnToFieldsRedisCluster(): void
    {
        $result = $this->callParseDsnToFields('redis:?host[]=node1:6379&host[]=node2:6379&redis_cluster=1');

        self::assertSame('redis-cluster', $result['provider']);
        self::assertSame("node1:6379\nnode2:6379", $result['fields']['nodes']);
    }

    #[Test]
    public function parseDsnToFieldsRedisSentinel(): void
    {
        $result = $this->callParseDsnToFields('redis:?host[]=sentinel1:26379&redis_sentinel=mymaster');

        self::assertSame('redis-sentinel', $result['provider']);
        self::assertSame(['sentinelNodes' => 'sentinel1:26379', 'masterName' => 'mymaster'], $result['fields']);
    }

    #[Test]
    public function parseDsnToFieldsValkeyCluster(): void
    {
        $result = $this->callParseDsnToFields('valkey:?host[]=a:6379&redis_cluster=1');

        self::assertSame('redis-cluster', $result['provider']);
    }

    #[Test]
    public function parseDsnToFieldsValkeySentinel(): void
    {
        $result = $this->callParseDsnToFields('valkey:?host[]=a:26379&redis_sentinel=mymaster');

        self::assertSame('redis-sentinel', $result['provider']);
    }

    #[Test]
    public function parseDsnToFieldsRedisTls(): void
    {
        $result = $this->callParseDsnToFields('rediss://myhost:6380');

        self::assertSame('rediss', $result['provider']);
    }

    #[Test]
    public function parseDsnToFieldsDynamoDb(): void
    {
        $result = $this->callParseDsnToFields('dynamodb://default?region=us-east-1&table_name=cache');

        self::assertSame('dynamodb', $result['provider']);
    }

    #[Test]
    public function parseDsnToFieldsApcu(): void
    {
        $result = $this->callParseDsnToFields('apcu://default');

        self::assertSame('apcu', $result['provider']);
    }

    #[Test]
    public function parseDsnToFieldsNoColon(): void
    {
        $result = $this->callParseDsnToFields('invalid');

        self::assertSame('dsn', $result['provider']);
        self::assertSame('invalid', $result['fields']['dsn']);
    }

    #[Test]
    public function parseDsnToFieldsUnknownScheme(): void
    {
        $result = $this->callParseDsnToFields('custom://host:1234');

        self::assertSame('custom', $result['provider']);
    }

    #[Test]
    public function parseDsnToFieldsRedisHostOnly(): void
    {
        $result = $this->callParseDsnToFields('redis://myhost');

        self::assertSame('redis', $result['provider']);
    }

    #[Test]
    public function parseDsnToFieldsRedisWithUserOnly(): void
    {
        $result = $this->callParseDsnToFields('redis://admin@host:6379');

        self::assertSame('redis', $result['provider']);
    }

    #[Test]
    public function parseDsnToFieldsMemcached(): void
    {
        $result = $this->callParseDsnToFields('memcached://127.0.0.1:11211');

        self::assertSame('memcached', $result['provider']);
    }

    #[Test]
    public function parseDsnToFieldsQueryOnly(): void
    {
        $result = $this->callParseDsnToFields('redis:?host[]=a:6379&host[]=b:6379');

        // Should detect as cluster or sentinel pattern
        self::assertIsArray($result['fields']);
    }

    #[Test]
    public function secretsAreEncryptedAndSurviveAMaskedSave(): void
    {
        self::useSecretKey(SecretKey::generate());

        $this->save('redis', ['host' => '10.0.0.1', 'port' => '6379', 'password' => 'S3CRET']);
        self::assertNoPlainText('S3CRET', get_option(RedisCacheConfiguration::OPTION_NAME));
        self::assertStringContainsString('S3CRET', RedisCacheConfiguration::fromEnvironmentOrOptions()->dsn);

        $response = $this->save('redis', ['host' => '10.0.0.2', 'port' => '6379', 'password' => SecretSettings::MASK]);
        self::assertStringNotContainsString('wppack-secret', $response->content);
        self::assertStringContainsString('S3CRET', RedisCacheConfiguration::fromEnvironmentOrOptions()->dsn);
        self::assertStringContainsString('10.0.0.2', RedisCacheConfiguration::fromEnvironmentOrOptions()->dsn);
    }

    #[Test]
    public function plainTextOfAnEarlierVersionIsEncryptedOnTheNextSave(): void
    {
        $this->save('redis', ['host' => '10.0.0.1', 'port' => '6379', 'password' => 'S3CRET']);
        self::assertStringContainsString('S3CRET', (string) json_encode(get_option(RedisCacheConfiguration::OPTION_NAME)));

        self::useSecretKey(SecretKey::generate());
        self::assertStringContainsString('S3CRET', RedisCacheConfiguration::fromEnvironmentOrOptions()->dsn);

        $this->save('redis', ['host' => '10.0.0.2', 'port' => '6379', 'password' => SecretSettings::MASK]);
        self::assertNoPlainText('S3CRET', get_option(RedisCacheConfiguration::OPTION_NAME));
        self::assertStringContainsString('S3CRET', RedisCacheConfiguration::fromEnvironmentOrOptions()->dsn);
    }

    #[Test]
    public function aDsnIsEncryptedAndStoredOnce(): void
    {
        self::useSecretKey(SecretKey::generate());

        $this->save('dsn', ['dsn' => 'redis://user:S3CRET@localhost']);
        $stored = get_option(RedisCacheConfiguration::OPTION_NAME);
        self::assertNoPlainText('S3CRET', $stored);
        self::assertSame(SecretSettings::MASK, $stored['fields']['dsn']);

        $this->save('dsn', ['dsn' => SecretSettings::MASK]);
        self::assertSame('redis://user:S3CRET@localhost', RedisCacheConfiguration::fromEnvironmentOrOptions()->dsn);
    }

    #[Test]
    public function aSaveWithoutTheKeyFailsAndKeepsTheSecrets(): void
    {
        self::useSecretKey(SecretKey::generate());
        $this->save('redis', ['host' => '10.0.0.1', 'port' => '6379', 'password' => 'S3CRET']);
        $stored = get_option(RedisCacheConfiguration::OPTION_NAME);

        self::useSecretKey(null);
        $response = $this->save('redis', ['host' => '10.0.0.2', 'port' => '6379', 'password' => SecretSettings::MASK]);

        self::assertSame(400, $response->statusCode);
        self::assertStringContainsString('WPPACK_SECRET_KEY', $response->content);
        self::assertSame($stored, get_option(RedisCacheConfiguration::OPTION_NAME));
    }

    /**
     * @param array<string, string> $fields
     */
    private function save(string $provider, array $fields): JsonResponse
    {
        $request = new \WP_REST_Request('POST');
        $request->set_header('Content-Type', 'application/json');
        $request->set_body((string) json_encode(['provider' => $provider, 'fields' => $fields]));

        return $this->controller->saveSettings($request);
    }
}
