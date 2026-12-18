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

namespace WPPack\Plugin\S3StoragePlugin\Tests\Admin;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use WPPack\Component\Rest\AbstractRestController;
use WPPack\Plugin\S3StoragePlugin\Admin\S3StorageSettingsController;
use WPPack\Plugin\S3StoragePlugin\Configuration\S3StorageConfiguration;

#[CoversClass(S3StorageSettingsController::class)]
final class S3StorageSettingsControllerTest extends TestCase
{
    private S3StorageSettingsController $controller;

    protected function setUp(): void
    {
        $this->controller = new S3StorageSettingsController();
    }

    protected function tearDown(): void
    {
        delete_option(S3StorageConfiguration::OPTION_NAME);

        putenv('STORAGE_DSN');
        putenv('WPPACK_STORAGE_UPLOADS_PATH');
        putenv('WPPACK_STORAGE_MALWARE_SCAN');
        putenv('WPPACK_STORAGE_MALWARE_SCAN_STAGING_PREFIX');
        unset(
            $_ENV['STORAGE_DSN'],
            $_ENV['WPPACK_STORAGE_UPLOADS_PATH'],
            $_ENV['WPPACK_STORAGE_MALWARE_SCAN'],
            $_ENV['WPPACK_STORAGE_MALWARE_SCAN_STAGING_PREFIX'],
        );
    }

    /**
     * @param array<string, mixed> $body
     */
    private function save(array $body): \WPPack\Component\HttpFoundation\JsonResponse
    {
        $request = new \WP_REST_Request('POST');
        $request->set_header('Content-Type', 'application/json');
        $request->set_body((string) json_encode($body));

        return $this->controller->saveSettings($request);
    }

    #[Test]
    public function malwareScanIsOffByDefault(): void
    {
        $data = $this->controller->getSettings()->data;

        self::assertIsArray($data);
        self::assertSame(
            ['enabled' => false, 'infectedAction' => 'quarantine', 'quarantinePrefix' => 'quarantine/', 'stagingPrefix' => 'malware-scan-staging/'],
            $data['malwareScan'],
        );
        self::assertSame(
            ['enabled' => false, 'infectedAction' => false, 'quarantinePrefix' => false, 'stagingPrefix' => false],
            $data['malwareScanReadonlyFields'],
        );
        self::assertNull($data['malwareScanError']);
    }

    #[Test]
    public function saveSettingsPersistsMalwareScan(): void
    {
        $response = $this->save([
            'storages' => [],
            'uploadsPath' => 'wp-content/uploads',
            'malwareScan' => ['enabled' => true, 'infectedAction' => 'delete', 'quarantinePrefix' => 'held', 'stagingPrefix' => 'incoming'],
        ]);

        self::assertSame(200, $response->statusCode);
        self::assertSame(
            ['enabled' => true, 'infectedAction' => 'delete', 'quarantinePrefix' => 'held/', 'stagingPrefix' => 'incoming/'],
            get_option(S3StorageConfiguration::OPTION_NAME)['malwareScan'],
        );
        self::assertIsArray($response->data);
        self::assertTrue($response->data['malwareScan']['enabled']);
    }

    #[Test]
    public function saveSettingsRejectsInvalidMalwareScanSettings(): void
    {
        self::assertSame(400, $this->save(['malwareScan' => ['infectedAction' => 'ignore']])->statusCode);
        self::assertSame(400, $this->save(['malwareScan' => ['quarantinePrefix' => 'a b']])->statusCode);
        self::assertSame(
            ['error' => 'The quarantine prefix must be outside the uploads path.'],
            $this->save([
                'uploadsPath' => 'media',
                'malwareScan' => ['enabled' => true, 'quarantinePrefix' => 'media/quarantine'],
            ])->data,
        );
        self::assertFalse(get_option(S3StorageConfiguration::OPTION_NAME));

        // Off, the prefix is not checked.
        self::assertSame(200, $this->save([
            'uploadsPath' => 'media',
            'malwareScan' => ['enabled' => false, 'quarantinePrefix' => 'media/quarantine'],
        ])->statusCode);
    }

    #[Test]
    public function saveSettingsRejectsAStagingPrefixThatWouldServeUnscannedFiles(): void
    {
        self::assertSame(400, $this->save(['malwareScan' => ['stagingPrefix' => 'a b']])->statusCode);
        self::assertSame(
            ['error' => 'The staging prefix "media/staging/" must be outside the uploads path "media".'],
            $this->save([
                'uploadsPath' => 'media',
                'malwareScan' => ['enabled' => true, 'stagingPrefix' => 'media/staging'],
            ])->data,
        );
        self::assertSame(
            ['error' => 'The staging prefix "quarantine/" must not overlap the quarantine prefix "quarantine/".'],
            $this->save([
                'uploadsPath' => 'media',
                'malwareScan' => ['enabled' => true, 'stagingPrefix' => 'quarantine'],
            ])->data,
        );
        self::assertFalse(get_option(S3StorageConfiguration::OPTION_NAME));

        // Moving the uploads path over the staging prefix is caught too.
        self::assertSame(400, $this->save([
            'uploadsPath' => 'malware-scan-staging/uploads',
            'malwareScan' => ['enabled' => true],
        ])->statusCode);
    }

    #[Test]
    public function stagingPrefixSetByEnvironmentIsReportedWithoutBlockingTheSave(): void
    {
        putenv('WPPACK_STORAGE_MALWARE_SCAN=1');
        putenv('WPPACK_STORAGE_MALWARE_SCAN_STAGING_PREFIX=wp-content/uploads/staging');

        $data = $this->controller->getSettings()->data;
        self::assertIsArray($data);
        self::assertTrue($data['malwareScanReadonlyFields']['stagingPrefix']);
        self::assertSame('The staging prefix "wp-content/uploads/staging/" must be outside the uploads path "wp-content/uploads".', $data['malwareScanError']);

        // The page cannot fix it, so the other settings can still be saved.
        $response = $this->save(['uploadsPath' => 'wp-content/uploads', 'malwareScan' => ['infectedAction' => 'delete']]);
        self::assertSame(200, $response->statusCode);
        self::assertIsArray($response->data);
        self::assertNotNull($response->data['malwareScanError']);

        // But not to make it worse.
        self::assertSame(400, $this->save(['uploadsPath' => '', 'malwareScan' => ['infectedAction' => 'delete']])->statusCode);
    }

    #[Test]
    public function saveSettingsKeepsMalwareScanSetByEnvironment(): void
    {
        update_option(S3StorageConfiguration::OPTION_NAME, ['malwareScan' => ['enabled' => false]]);
        putenv('WPPACK_STORAGE_MALWARE_SCAN=1');

        $response = $this->save(['malwareScan' => ['enabled' => false, 'infectedAction' => 'delete']]);

        self::assertSame(200, $response->statusCode);
        $saved = get_option(S3StorageConfiguration::OPTION_NAME)['malwareScan'];
        self::assertFalse($saved['enabled'], 'the saved value is left as it was');
        self::assertSame('delete', $saved['infectedAction']);
        self::assertIsArray($response->data);
        self::assertTrue($response->data['malwareScan']['enabled'], 'the environment applies');
        self::assertTrue($response->data['malwareScanReadonlyFields']['enabled']);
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

        self::assertArrayHasKey('definitions', $data);
        self::assertArrayHasKey('storages', $data);
        self::assertArrayHasKey('uploadsPath', $data);
        self::assertArrayHasKey('source', $data);
    }

    #[Test]
    public function getSettingsReturnsS3Definition(): void
    {
        $response = $this->controller->getSettings();

        /** @var array<string, mixed> $data */
        $data = json_decode($response->content, true);

        self::assertArrayHasKey('s3', $data['definitions']);
        self::assertSame('Amazon S3', $data['definitions']['s3']['label']);
        self::assertSame('s3', $data['definitions']['s3']['scheme']);
        self::assertSame(
            ['bucket', 'region', 'accessKey', 'secretKey', 'endpoint'],
            array_column($data['definitions']['s3']['fields'], 'name'),
        );
        self::assertSame(
            [true, false, false, false, false],
            array_column($data['definitions']['s3']['fields'], 'isIdentifier'),
        );
    }

    #[Test]
    public function getSettingsReturnsDefaultSource(): void
    {
        $response = $this->controller->getSettings();

        /** @var array<string, mixed> $data */
        $data = json_decode($response->content, true);

        self::assertSame('default', $data['source']);
    }

    #[Test]
    public function getSettingsReturnsOptionSourceWhenConfigured(): void
    {
        update_option(S3StorageConfiguration::OPTION_NAME, [
            'storages' => [
                's3://test-bucket' => [
                    'dsn' => 's3://AKIA:secret@test-bucket?region=us-east-1',
                    'cdnUrl' => null,
                    'readonly' => false,
                ],
            ],
            'primary' => 's3://test-bucket',
            'uploadsPath' => 'wp-content/uploads',
        ]);

        $response = $this->controller->getSettings();

        /** @var array<string, mixed> $data */
        $data = json_decode($response->content, true);

        self::assertSame('option', $data['source']);
        self::assertSame('s3://test-bucket', $data['storages'][0]['uri']);
    }

    #[Test]
    public function getSettingsReturnsConstantSourceWithEnvDsn(): void
    {
        putenv('STORAGE_DSN=s3://AKIA:secret@env-bucket?region=ap-northeast-1');

        $response = $this->controller->getSettings();

        /** @var array<string, mixed> $data */
        $data = json_decode($response->content, true);

        self::assertSame('constant', $data['source']);
        self::assertSame('s3://env-bucket', $data['storages'][0]['uri']);
        self::assertTrue($data['storages'][0]['readonly']);
    }

    #[Test]
    public function getSettingsMasksDsnCredentials(): void
    {
        update_option(S3StorageConfiguration::OPTION_NAME, [
            'storages' => [
                's3://test-bucket' => [
                    'dsn' => 's3://AKIA:secret@test-bucket?region=us-east-1',
                    'cdnUrl' => null,
                    'readonly' => false,
                ],
            ],
            'primary' => 's3://test-bucket',
        ]);

        $response = $this->controller->getSettings();

        /** @var array<string, mixed> $data */
        $data = json_decode($response->content, true);

        self::assertSame([
            'uri' => 's3://test-bucket',
            'isPrimary' => true,
            'provider' => 's3',
            'fields' => [
                'bucket' => 'test-bucket',
                'region' => 'us-east-1',
                'accessKey' => 'AKIA',
                'secretKey' => S3StorageConfiguration::MASKED_VALUE,
            ],
            'cdnUrl' => null,
            'readonly' => false,
        ], $data['storages'][0]);
    }

    #[Test]
    public function getSettingsReturnsCdnUrl(): void
    {
        update_option(S3StorageConfiguration::OPTION_NAME, [
            'storages' => [
                's3://test-bucket' => [
                    'dsn' => 's3://test-bucket?region=us-east-1',
                    'cdnUrl' => 'https://cdn.example.com',
                    'readonly' => false,
                ],
            ],
            'primary' => 's3://test-bucket',
        ]);

        $response = $this->controller->getSettings();

        /** @var array<string, mixed> $data */
        $data = json_decode($response->content, true);

        self::assertSame('https://cdn.example.com', $data['storages'][0]['cdnUrl']);
    }

    #[Test]
    public function getSettingsReturnsUploadsPath(): void
    {
        update_option(S3StorageConfiguration::OPTION_NAME, [
            'storages' => [
                's3://test-bucket' => [
                    'dsn' => 's3://test-bucket?region=us-east-1',
                    'cdnUrl' => null,
                    'readonly' => false,
                ],
            ],
            'primary' => 's3://test-bucket',
            'uploadsPath' => 'custom/uploads',
        ]);

        $response = $this->controller->getSettings();

        /** @var array<string, mixed> $data */
        $data = json_decode($response->content, true);

        self::assertSame('custom/uploads', $data['uploadsPath']);
    }

    #[Test]
    public function saveSettingsPersistsToOption(): void
    {
        $request = new \WP_REST_Request('POST');
        $request->set_header('Content-Type', 'application/json');
        $request->set_body(json_encode([
            'storages' => [
                [
                    'provider' => 's3',
                    'fields' => ['bucket' => 'new-bucket', 'region' => 'ap-northeast-1', 'accessKey' => 'AKIA', 'secretKey' => 'secret'],
                    'cdnUrl' => 'https://cdn.example.com',
                ],
            ],
            'uploadsPath' => 'wp-content/uploads',
        ]));

        $response = $this->controller->saveSettings($request);

        self::assertSame(200, $response->statusCode);

        $saved = get_option(S3StorageConfiguration::OPTION_NAME);
        self::assertSame('s3://new-bucket', $saved['primary']);
        self::assertSame('wp-content/uploads', $saved['uploadsPath']);
        self::assertSame('s3://AKIA:secret@new-bucket?region=ap-northeast-1', $saved['storages']['s3://new-bucket']['dsn']);
    }

    #[Test]
    public function saveSettingsChangesRegionAndKeepsMaskedSecret(): void
    {
        update_option(S3StorageConfiguration::OPTION_NAME, [
            'storages' => [
                's3://test-bucket' => [
                    'dsn' => 's3://AKIA:original-secret@test-bucket?region=us-east-1',
                    'cdnUrl' => null,
                    'readonly' => false,
                ],
            ],
            'primary' => 's3://test-bucket',
        ]);

        $request = new \WP_REST_Request('POST');
        $request->set_header('Content-Type', 'application/json');
        $request->set_body(json_encode([
            'storages' => [
                [
                    'uri' => 's3://test-bucket',
                    'provider' => 's3',
                    'fields' => ['bucket' => 'test-bucket', 'region' => 'eu-west-1', 'accessKey' => 'AKIA', 'secretKey' => S3StorageConfiguration::MASKED_VALUE],
                    'cdnUrl' => '',
                ],
            ],
            'uploadsPath' => 'wp-content/uploads',
        ]));

        $this->controller->saveSettings($request);

        $saved = get_option(S3StorageConfiguration::OPTION_NAME);
        self::assertSame(
            's3://AKIA:original-secret@test-bucket?region=eu-west-1',
            $saved['storages']['s3://test-bucket']['dsn'],
        );
    }

    #[Test]
    public function saveSettingsKeepsUnchangedDsn(): void
    {
        $dsn = 's3://AKIA:secret@test-bucket?region=us-east-1&public_url=https%3A%2F%2Fpublic.example.com';
        update_option(S3StorageConfiguration::OPTION_NAME, [
            'storages' => ['s3://test-bucket' => ['dsn' => $dsn, 'cdnUrl' => null, 'readonly' => false]],
            'primary' => 's3://test-bucket',
        ]);

        /** @var array<string, mixed> $data */
        $data = json_decode($this->controller->getSettings()->content, true);

        $request = new \WP_REST_Request('POST');
        $request->set_header('Content-Type', 'application/json');
        $request->set_body((string) json_encode($data));

        self::assertSame(200, $this->controller->saveSettings($request)->statusCode);
        self::assertSame($dsn, get_option(S3StorageConfiguration::OPTION_NAME)['storages']['s3://test-bucket']['dsn']);
    }

    #[Test]
    public function saveSettingsRejectsIncompleteStorage(): void
    {
        $request = new \WP_REST_Request('POST');
        $request->set_header('Content-Type', 'application/json');
        $request->set_body((string) json_encode([
            'storages' => [['provider' => 's3', 'fields' => ['region' => 'us-east-1']]],
        ]));

        $response = $this->controller->saveSettings($request);

        self::assertSame(400, $response->statusCode);
        self::assertSame(['error' => 'Bucket is required.'], json_decode($response->content, true));
        self::assertFalse(get_option(S3StorageConfiguration::OPTION_NAME));
    }

    #[Test]
    public function saveSettingsSkipsReadonlyStorages(): void
    {
        $request = new \WP_REST_Request('POST');
        $request->set_header('Content-Type', 'application/json');
        $request->set_body(json_encode([
            'storages' => [
                [
                    'uri' => 's3://readonly-bucket',
                    'provider' => 's3',
                    'fields' => ['bucket' => 'readonly-bucket', 'region' => 'us-east-1'],
                    'cdnUrl' => null,
                    'readonly' => true,
                ],
            ],
            'uploadsPath' => 'wp-content/uploads',
        ]));

        $this->controller->saveSettings($request);

        $saved = get_option(S3StorageConfiguration::OPTION_NAME);
        self::assertEmpty($saved['storages']);
    }

    #[Test]
    public function getSettingsReturnsMultipleProviderDefinitions(): void
    {
        $response = $this->controller->getSettings();

        /** @var array<string, mixed> $data */
        $data = json_decode($response->content, true);

        // S3, Azure, GCS, and Local should all be present
        self::assertArrayHasKey('s3', $data['definitions']);
        self::assertArrayHasKey('azure', $data['definitions']);
        self::assertArrayHasKey('gcs', $data['definitions']);
        self::assertArrayHasKey('local', $data['definitions']);
    }

    #[Test]
    public function saveSettingsDeletesRemovedStorages(): void
    {
        update_option(S3StorageConfiguration::OPTION_NAME, [
            'storages' => [
                's3://bucket1' => [
                    'dsn' => 's3://bucket1?region=us-east-1',
                    'cdnUrl' => null,
                    'readonly' => false,
                ],
                's3://bucket2' => [
                    'dsn' => 's3://bucket2?region=eu-west-1',
                    'cdnUrl' => null,
                    'readonly' => false,
                ],
            ],
            'primary' => 's3://bucket1',
        ]);

        $request = new \WP_REST_Request('POST');
        $request->set_header('Content-Type', 'application/json');
        $request->set_body(json_encode([
            'storages' => [
                [
                    'uri' => 's3://bucket1',
                    'provider' => 's3',
                    'fields' => ['bucket' => 'bucket1', 'region' => 'us-east-1'],
                    'cdnUrl' => '',
                ],
            ],
            'uploadsPath' => 'wp-content/uploads',
        ]));

        $this->controller->saveSettings($request);

        $saved = get_option(S3StorageConfiguration::OPTION_NAME);
        self::assertCount(1, $saved['storages']);
        self::assertArrayHasKey('s3://bucket1', $saved['storages']);
        self::assertArrayNotHasKey('s3://bucket2', $saved['storages']);
    }

    #[Test]
    public function saveSettingsHandlesMultipleStorages(): void
    {
        $request = new \WP_REST_Request('POST');
        $request->set_header('Content-Type', 'application/json');
        $request->set_body(json_encode([
            'storages' => [
                [
                    'uri' => 's3://media-bucket',
                    'provider' => 's3',
                    'fields' => ['bucket' => 'media-bucket', 'region' => 'us-east-1'],
                    'cdnUrl' => '',
                ],
                [
                    'uri' => 's3://backup-bucket',
                    'isPrimary' => true,
                    'provider' => 's3',
                    'fields' => ['bucket' => 'backup-bucket', 'region' => 'eu-west-1'],
                    'cdnUrl' => '',
                ],
            ],
            'uploadsPath' => 'wp-content/uploads',
        ]));

        $this->controller->saveSettings($request);

        $saved = get_option(S3StorageConfiguration::OPTION_NAME);
        self::assertCount(2, $saved['storages']);
        self::assertArrayHasKey('s3://media-bucket', $saved['storages']);
        self::assertArrayHasKey('s3://backup-bucket', $saved['storages']);
        self::assertSame('s3://backup-bucket', $saved['primary']);
    }

    #[Test]
    public function getSettingsReturnsStorageUri(): void
    {
        update_option(S3StorageConfiguration::OPTION_NAME, [
            'storages' => [
                's3://test-bucket' => [
                    'dsn' => 's3://test-bucket?region=us-east-1',
                    'cdnUrl' => null,
                    'readonly' => false,
                    'uri' => 's3://test-bucket',
                ],
            ],
            'primary' => 's3://test-bucket',
        ]);

        $response = $this->controller->getSettings();

        /** @var array<string, mixed> $data */
        $data = json_decode($response->content, true);

        self::assertSame('s3://test-bucket', $data['storages'][0]['uri']);
    }

    #[Test]
    public function getSettingsConstantSourceReadsUploadsPathFromEnv(): void
    {
        putenv('STORAGE_DSN=s3://env-bucket?region=us-east-1');
        putenv('WPPACK_STORAGE_UPLOADS_PATH=custom/path');

        $response = $this->controller->getSettings();

        /** @var array<string, mixed> $data */
        $data = json_decode($response->content, true);

        self::assertSame('custom/path', $data['uploadsPath']);
    }
}
