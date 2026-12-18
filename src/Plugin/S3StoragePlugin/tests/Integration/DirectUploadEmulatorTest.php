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

namespace WPPack\Plugin\S3StoragePlugin\Tests\Integration;

use AsyncAws\S3\S3Client;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use WPPack\Component\HttpFoundation\JsonResponse;
use WPPack\Component\HttpFoundation\Request;
use WPPack\Component\Media\AttachmentManager;
use WPPack\Component\Messenger\Envelope;
use WPPack\Component\Messenger\MessageBusInterface;
use WPPack\Component\PostType\PostRepository;
use WPPack\Component\Site\BlogSwitcher;
use WPPack\Component\Storage\Bridge\S3\S3StorageAdapter;
use WPPack\Plugin\S3StoragePlugin\Attachment\AttachmentRegistrar;
use WPPack\Plugin\S3StoragePlugin\Attachment\RegisterAttachmentController;
use WPPack\Plugin\S3StoragePlugin\Configuration\S3StorageConfiguration;
use WPPack\Plugin\S3StoragePlugin\Handler\MalwareScanResultHandler;
use WPPack\Plugin\S3StoragePlugin\MalwareScan\InfectedObjectAction;
use WPPack\Plugin\S3StoragePlugin\MalwareScan\MalwareScanConfiguration;
use WPPack\Plugin\S3StoragePlugin\MalwareScan\MalwareScanGuard;
use WPPack\Plugin\S3StoragePlugin\MalwareScan\MalwareScanStatus;
use WPPack\Plugin\S3StoragePlugin\MalwareScan\S3MalwareScanObjectStore;
use WPPack\Plugin\S3StoragePlugin\Message\MalwareScanResultMessage;
use WPPack\Plugin\S3StoragePlugin\PreSignedUrl\PreSignedUrlController;
use WPPack\Plugin\S3StoragePlugin\PreSignedUrl\PreSignedUrlGenerator;
use WPPack\Plugin\S3StoragePlugin\PreSignedUrl\UploadPolicy;
use WPPack\Tests\Support\AwsEmulatorTrait;

/**
 * The browser direct upload, run against AWS Emulator: pre-signed POST form,
 * upload, registration; and the GuardDuty Malware Protection gate, which
 * stages uploads outside the uploads path until they are scanned clean.
 */
#[CoversClass(PreSignedUrlController::class)]
#[CoversClass(PreSignedUrlGenerator::class)]
#[CoversClass(RegisterAttachmentController::class)]
#[CoversClass(MalwareScanGuard::class)]
#[CoversClass(S3MalwareScanObjectStore::class)]
#[CoversClass(MalwareScanResultHandler::class)]
final class DirectUploadEmulatorTest extends TestCase
{
    use AwsEmulatorTrait;

    private const PREFIX = 'wp-content/uploads';
    private const STAGING = 'malware-scan-staging/';
    private const MAX_FILE_SIZE = 1024;

    private S3Client $client;
    private string $bucket;
    private S3StorageAdapter $adapter;
    private AttachmentManager $attachment;
    private AttachmentRegistrar $registrar;
    private PreSignedUrlController $presign;

    protected function setUp(): void
    {
        $this->client = self::awsClient(S3Client::class);
        $this->bucket = self::uniqueName('wppack-upload');
        $this->client->createBucket(['Bucket' => $this->bucket])->resolve();
        $this->adapter = new S3StorageAdapter($this->client, $this->bucket, self::PREFIX);

        $bus = $this->createStub(MessageBusInterface::class);
        $bus->method('dispatch')->willReturn(Envelope::wrap(new \stdClass()));

        $this->attachment = new AttachmentManager(new PostRepository());
        $this->registrar = new AttachmentRegistrar(
            bus: $bus,
            prefix: self::PREFIX,
            blogSwitcher: new BlogSwitcher(),
            attachment: $this->attachment,
        );
        $this->presign = new PreSignedUrlController(
            new PreSignedUrlGenerator($this->adapter),
            new UploadPolicy(maxFileSize: self::MAX_FILE_SIZE, allowedMimeTypes: ['image/png', 'text/plain']),
        );
    }

    #[Test]
    public function fileUploadedWithTheFormIsRegistered(): void
    {
        $contents = 'png bytes ' . bin2hex(random_bytes(4));
        $form = $this->requestForm('my photo.png', 'image/png', \strlen($contents));

        self::assertSame('POST', $form['method']);
        self::assertMatchesRegularExpression('#^\d{4}/\d{2}/[0-9a-f]{16}-my-photo\.png$#', $form['key']);

        $upload = self::awsPostForm($form['url'], $form['fields'], $contents);
        self::assertSame(204, $upload->getStatusCode(), $upload->getContent(false));

        self::assertSame($contents, $this->adapter->read($form['key']));
        self::assertSame('image/png', $this->adapter->metadata($form['key'])->mimeType);

        $response = $this->register($form['key']);
        self::assertSame(201, $response->statusCode);
        self::assertIsArray($response->data);
        $id = $response->data['id'];
        self::assertSame($form['key'], get_post_meta($id, '_wp_attached_file', true));
        self::assertSame('image/png', get_post_mime_type($id));

        self::assertSame($id, $this->register($form['key'])->data['id'] ?? null, 'registration is idempotent');
    }

    /**
     * @return iterable<string, array{\Closure(array<string, string>, string): array{array<string, string>, string}, int, string}>
     */
    public static function policyViolations(): iterable
    {
        yield 'larger than announced' => [
            static fn(array $fields, string $contents): array => [$fields, $contents . 'x'],
            400,
            'EntityTooLarge',
        ];
        yield 'smaller than announced' => [
            static fn(array $fields, string $contents): array => [$fields, substr($contents, 1)],
            400,
            'EntityTooSmall',
        ];
        yield 'other content type' => [
            static fn(array $fields, string $contents): array => [['Content-Type' => 'text/html'] + $fields, $contents],
            403,
            'Content-Type',
        ];
        yield 'other name' => [
            static fn(array $fields, string $contents): array => [['key' => \dirname($fields['key']) . '/evil.php'] + $fields, $contents],
            403,
            '$key',
        ];
        yield 'outside the uploads path' => [
            static fn(array $fields, string $contents): array => [['key' => 'wp-content/plugins/evil.png'] + $fields, $contents],
            403,
            '$key',
        ];
    }

    /**
     * @param \Closure(array<string, string>, string): array{array<string, string>, string} $tamper
     */
    #[Test]
    #[DataProvider('policyViolations')]
    public function emulatorRejectsAnUploadOutsideThePolicy(\Closure $tamper, int $status, string $reason): void
    {
        $contents = 'twelve bytes';
        $form = $this->requestForm('photo.png', 'image/png', \strlen($contents));

        [$fields, $body] = $tamper($form['fields'], $contents);
        $upload = self::awsPostForm($form['url'], $fields, $body);

        self::assertSame($status, $upload->getStatusCode());
        self::assertStringContainsString($reason, $upload->getContent(false));
        self::assertSame(0, $this->client->listObjectsV2(['Bucket' => $this->bucket])->getKeyCount(), 'nothing was stored');
        self::assertSame(404, $this->register($form['key'])->statusCode);
    }

    #[Test]
    public function policyOfTheSiteIsCheckedBeforeAFormIsIssued(): void
    {
        self::assertSame(400, $this->requestFormResponse('page.html', 'text/html', 10)->statusCode);
        self::assertSame(400, $this->requestFormResponse('big.png', 'image/png', self::MAX_FILE_SIZE + 1)->statusCode);
    }

    #[Test]
    public function guardDutyScanGatesThePromotionIntoTheUploadsPath(): void
    {
        $this->protectBucket([self::STAGING]);
        $guard = $this->guard();
        $presign = $this->presignController($guard);
        $controller = $this->registerController($guard);

        $clean = $this->upload('clean.txt', 'text/plain', 'hello', $presign);
        self::assertStringStartsWith(self::STAGING . self::PREFIX . '/', $clean, 'uploaded under the staging prefix');
        $final = substr($clean, \strlen(self::STAGING));
        $relative = substr($final, \strlen(self::PREFIX) + 1);
        self::assertFalse($this->adapter->fileExists($relative), 'nothing is under the uploads path before the scan');

        $response = $this->registerOnceScanned($controller, $clean);
        self::assertSame(201, $response->statusCode, $response->content);
        self::assertIsArray($response->data);
        self::assertSame($relative, get_post_meta($response->data['id'], '_wp_attached_file', true), 'the attachment is the final key');
        self::assertSame('hello', $this->adapter->read($relative));
        self::assertSame('text/plain', $this->adapter->metadata($relative)->mimeType, 'the metadata is copied');
        self::assertSame('NO_THREATS_FOUND', $this->scanTag($final), 'the tag is copied');
        self::assertFalse($this->objectExists($clean), 'the staged object is deleted');

        $infected = $this->upload('eicar.txt', 'text/plain', self::eicar(), $presign);
        $response = $this->registerOnceScanned($controller, $infected);
        self::assertSame(422, $response->statusCode);
        self::assertSame('infected', $response->data['status'] ?? null);
        $infectedFinal = substr($infected, \strlen(self::STAGING));
        self::assertFalse($this->objectExists($infected), 'removed from staging');
        self::assertFalse($this->objectExists($infectedFinal), 'never in the uploads path');
        self::assertSame('THREATS_FOUND', $this->scanTag('quarantine/' . $infectedFinal), 'moved with its tag');
        self::assertSame([], $this->attachmentIds(substr($infectedFinal, \strlen(self::PREFIX) + 1)));
    }

    #[Test]
    public function stagedFormCannotWriteIntoTheUploadsPath(): void
    {
        $presign = $this->presignController($this->guard());
        $contents = 'png';
        $form = $this->requestForm('photo.png', 'image/png', \strlen($contents), $presign);

        $fields = ['key' => substr($form['fields']['key'], \strlen(self::STAGING))] + $form['fields'];
        $upload = self::awsPostForm($form['url'], $fields, $contents);

        self::assertSame(403, $upload->getStatusCode());
        self::assertSame(0, $this->client->listObjectsV2(['Bucket' => $this->bucket])->getKeyCount(), 'nothing was stored');
    }

    #[Test]
    public function uploadStaysInStagingUntilTheTagSaysClean(): void
    {
        // No protection plan on this bucket: the test writes the scan tag.
        $guard = $this->guard();
        $controller = $this->registerController($guard);
        $key = $this->upload('later.png', 'image/png', 'png', $this->presignController($guard));

        $response = $this->register($key, $controller);
        self::assertSame(202, $response->statusCode);
        self::assertSame('pending', $response->data['status'] ?? null);
        self::assertSame($key, $response->data['key'] ?? null);
        self::assertSame(0, $this->client->listObjectsV2(['Bucket' => $this->bucket, 'Prefix' => self::PREFIX . '/'])->getKeyCount());

        $this->tag($key, MalwareScanStatus::Unsupported);
        self::assertSame(422, $this->register($key, $controller)->statusCode);
        self::assertTrue($this->objectExists($key), 'an unscannable upload stays in staging');

        $this->tag($key, MalwareScanStatus::NoThreatsFound);
        $response = $this->register($key, $controller);
        self::assertSame(201, $response->statusCode);
        self::assertTrue($this->objectExists(substr($key, \strlen(self::STAGING))));
        self::assertFalse($this->objectExists($key));
    }

    #[Test]
    public function scanResultEventAndPollingPromoteOnce(): void
    {
        $guard = $this->guard(InfectedObjectAction::Delete);
        $presign = $this->presignController($guard);
        $controller = $this->registerController($guard);
        $handler = new MalwareScanResultHandler(
            $this->registrar,
            new S3StorageConfiguration(dsn: 's3://' . $this->bucket, bucket: $this->bucket, region: 'us-east-1', uploadsPath: self::PREFIX),
            $guard,
        );

        $clean = $this->upload('event.png', 'image/png', 'png', $presign);
        $relative = substr($clean, \strlen(self::STAGING . self::PREFIX) + 1);
        $this->tag($clean, MalwareScanStatus::NoThreatsFound);
        $handler(new MalwareScanResultMessage($this->bucket, $clean, 'NO_THREATS_FOUND'));
        self::assertCount(1, $ids = $this->attachmentIds($relative));
        // The browser asks after the handler promoted it; and the event is delivered again.
        $response = $this->register($clean, $controller);
        self::assertSame(201, $response->statusCode);
        self::assertSame($ids[0], $response->data['id'] ?? null);
        $handler(new MalwareScanResultMessage($this->bucket, $clean, 'NO_THREATS_FOUND'));
        self::assertSame($ids, $this->attachmentIds($relative));

        $infected = $this->upload('event-bad.png', 'image/png', 'png', $presign);
        $this->tag($infected, MalwareScanStatus::ThreatsFound);
        $handler(new MalwareScanResultMessage($this->bucket, $infected, 'THREATS_FOUND'));
        self::assertFalse($this->objectExists($infected), 'deleted');
        self::assertFalse($this->objectExists(substr($infected, \strlen(self::STAGING))));

        $unsupported = $this->upload('event-big.png', 'image/png', 'png', $presign);
        $this->tag($unsupported, MalwareScanStatus::Unsupported);
        $handler(new MalwareScanResultMessage($this->bucket, $unsupported, 'UNSUPPORTED'));
        self::assertTrue($this->objectExists($unsupported), 'kept in staging for review');
        self::assertFalse($this->objectExists(substr($unsupported, \strlen(self::STAGING))));
    }

    #[Test]
    public function noFormIsIssuedWhileTheStagingPrefixIsInvalid(): void
    {
        $guard = new MalwareScanGuard(
            new MalwareScanConfiguration(enabled: true, stagingPrefix: self::PREFIX . '/staging'),
            new S3MalwareScanObjectStore($this->client, $this->bucket),
            self::PREFIX,
        );
        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects(self::once())->method('error');

        $presign = new PreSignedUrlController(
            new PreSignedUrlGenerator($this->adapter, $guard),
            new UploadPolicy(maxFileSize: self::MAX_FILE_SIZE, allowedMimeTypes: ['image/png', 'text/plain']),
            $logger,
        );

        self::assertSame(503, $this->requestFormResponse('a.png', 'image/png', 3, $presign)->statusCode);
    }

    /**
     * @return array{url: string, key: string, method: string, fields: array<string, string>}
     */
    private function requestForm(string $filename, string $contentType, int $size, ?PreSignedUrlController $presign = null): array
    {
        $response = $this->requestFormResponse($filename, $contentType, $size, $presign);
        self::assertSame(200, $response->statusCode, $response->content);

        /** @var array{url: string, key: string, method: string, fields: array<string, string>} */
        return json_decode($response->content, true, flags: \JSON_THROW_ON_ERROR);
    }

    private function requestFormResponse(string $filename, string $contentType, int $size, ?PreSignedUrlController $presign = null): JsonResponse
    {
        return ($presign ?? $this->presign)(new Request(content: json_encode([
            'filename' => $filename,
            'content_type' => $contentType,
            'content_length' => (string) $size,
        ], \JSON_THROW_ON_ERROR)));
    }

    private function upload(string $filename, string $contentType, string $contents, ?PreSignedUrlController $presign = null): string
    {
        $form = $this->requestForm($filename, $contentType, \strlen($contents), $presign);
        $upload = self::awsPostForm($form['url'], $form['fields'], $contents);
        self::assertSame(204, $upload->getStatusCode(), $upload->getContent(false));

        return $form['key'];
    }

    private function presignController(MalwareScanGuard $guard): PreSignedUrlController
    {
        return new PreSignedUrlController(
            new PreSignedUrlGenerator($this->adapter, $guard),
            new UploadPolicy(maxFileSize: self::MAX_FILE_SIZE, allowedMimeTypes: ['image/png', 'text/plain']),
        );
    }

    private function registerController(?MalwareScanGuard $guard = null): RegisterAttachmentController
    {
        return new RegisterAttachmentController($this->registrar, $this->adapter, $this->attachment, $guard);
    }

    private function register(string $key, ?RegisterAttachmentController $controller = null): JsonResponse
    {
        return ($controller ?? $this->registerController())(new Request(content: json_encode(['key' => $key], \JSON_THROW_ON_ERROR)));
    }

    /**
     * Asks again while the scan is pending, as s3-upload.js does.
     */
    private function registerOnceScanned(RegisterAttachmentController $controller, string $key): JsonResponse
    {
        for ($i = 0; $i < 30; ++$i) {
            $response = $this->register($key, $controller);
            if ($response->statusCode !== 202) {
                return $response;
            }
            usleep(500_000);
        }

        self::fail(sprintf('"%s" was not scanned within 15 seconds.', $key));
    }

    private function guard(InfectedObjectAction $action = InfectedObjectAction::Quarantine): MalwareScanGuard
    {
        return new MalwareScanGuard(
            new MalwareScanConfiguration(enabled: true, infectedAction: $action),
            new S3MalwareScanObjectStore($this->client, $this->bucket),
            self::PREFIX,
        );
    }

    /**
     * Turns on GuardDuty Malware Protection for the bucket, with object
     * tagging, for the given prefixes only.
     *
     * @param list<string> $prefixes
     */
    private function protectBucket(array $prefixes = []): void
    {
        $role = self::uniqueName('wppack-guardduty');
        self::awsQuery('iam', '2010-05-08', 'CreateRole', [
            'RoleName' => $role,
            'AssumeRolePolicyDocument' => json_encode([
                'Version' => '2012-10-17',
                'Statement' => [[
                    'Effect' => 'Allow',
                    'Principal' => ['Service' => 'malware-protection-plan.guardduty.amazonaws.com'],
                    'Action' => 'sts:AssumeRole',
                ]],
            ], \JSON_THROW_ON_ERROR),
        ]);
        self::awsQuery('iam', '2010-05-08', 'PutRolePolicy', [
            'RoleName' => $role,
            'PolicyName' => 'malware-protection',
            'PolicyDocument' => json_encode([
                'Version' => '2012-10-17',
                'Statement' => [[
                    'Effect' => 'Allow',
                    'Action' => ['s3:*', 'events:*'],
                    'Resource' => '*',
                ]],
            ], \JSON_THROW_ON_ERROR),
        ]);

        $plan = self::awsRequest('guardduty', '/malware-protection-plan', ['content-type' => 'application/json'], json_encode([
            'role' => 'arn:aws:iam::000000000000:role/' . $role,
            'protectedResource' => ['s3Bucket' => ['bucketName' => $this->bucket] + ($prefixes !== [] ? ['objectPrefixes' => $prefixes] : [])],
            'actions' => ['tagging' => ['status' => 'ENABLED']],
        ], \JSON_THROW_ON_ERROR));
        self::assertSame(200, $plan->getStatusCode(), $plan->getContent(false));
    }

    private function tag(string $objectKey, MalwareScanStatus $status): void
    {
        $this->client->putObjectTagging([
            'Bucket' => $this->bucket,
            'Key' => $objectKey,
            'Tagging' => ['TagSet' => [['Key' => MalwareScanStatus::TAG_KEY, 'Value' => $status->value]]],
        ])->resolve();
    }

    private function objectExists(string $objectKey): bool
    {
        return $this->client->objectExists(['Bucket' => $this->bucket, 'Key' => $objectKey])->isSuccess();
    }

    private function scanTag(string $objectKey): ?string
    {
        foreach ($this->client->getObjectTagging(['Bucket' => $this->bucket, 'Key' => $objectKey])->getTagSet() as $tag) {
            if ($tag->getKey() === MalwareScanStatus::TAG_KEY) {
                return $tag->getValue();
            }
        }

        return null;
    }

    /**
     * @return list<int>
     */
    private function attachmentIds(string $key): array
    {
        return array_map('intval', get_posts([
            'post_type' => 'attachment',
            'post_status' => 'any',
            'meta_key' => '_wp_attached_file',
            'meta_value' => $key,
            'fields' => 'ids',
        ]));
    }

    /**
     * The EICAR anti-virus test file, assembled at run time so that the
     * source itself does not trip a virus scanner.
     */
    private static function eicar(): string
    {
        return 'X5O!P%@AP[4\PZX54(P^)7CC)7}$' . 'EICAR-STANDARD-ANTIVIRUS-' . 'TEST-FILE!$H+H*';
    }
}
