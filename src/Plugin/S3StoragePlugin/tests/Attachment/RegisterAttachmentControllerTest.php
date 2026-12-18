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

namespace WPPack\Plugin\S3StoragePlugin\Tests\Attachment;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use WPPack\Component\HttpFoundation\Request;
use WPPack\Component\Media\AttachmentManager;
use WPPack\Component\Messenger\MessageBusInterface;
use WPPack\Component\PostType\PostRepository;
use WPPack\Component\Site\BlogSwitcher;
use WPPack\Component\Storage\Adapter\StorageAdapterInterface;
use WPPack\Plugin\S3StoragePlugin\Attachment\AttachmentRegistrar;
use WPPack\Plugin\S3StoragePlugin\Attachment\RegisterAttachmentController;
use WPPack\Plugin\S3StoragePlugin\Configuration\S3StorageConfiguration;
use WPPack\Plugin\S3StoragePlugin\Handler\MalwareScanResultHandler;
use WPPack\Plugin\S3StoragePlugin\MalwareScan\InfectedObjectAction;
use WPPack\Plugin\S3StoragePlugin\MalwareScan\MalwareScanConfiguration;
use WPPack\Plugin\S3StoragePlugin\MalwareScan\MalwareScanGuard;
use WPPack\Plugin\S3StoragePlugin\MalwareScan\MalwareScanStatus;
use WPPack\Plugin\S3StoragePlugin\Message\MalwareScanResultMessage;
use WPPack\Plugin\S3StoragePlugin\Tests\MalwareScan\InMemoryMalwareScanObjectStore;

#[CoversClass(RegisterAttachmentController::class)]
final class RegisterAttachmentControllerTest extends TestCase
{
    private function createController(
        ?AttachmentRegistrar $registrar = null,
        ?StorageAdapterInterface $adapter = null,
    ): RegisterAttachmentController {
        $attachment = new AttachmentManager(new PostRepository());
        $registrar ??= new AttachmentRegistrar(
            bus: $this->createMock(MessageBusInterface::class),
            prefix: 'uploads',
            blogSwitcher: new BlogSwitcher(),
            attachment: $attachment,
        );
        $adapter ??= $this->createMock(StorageAdapterInterface::class);

        return new RegisterAttachmentController($registrar, $adapter, $attachment);
    }

    #[Test]
    public function returnsErrorWhenKeyIsMissing(): void
    {
        $controller = $this->createController();

        $request = new Request(
            content: '{}',
        );

        $response = $controller->__invoke($request);

        self::assertSame(400, $response->statusCode);
    }

    #[Test]
    public function returnsErrorWhenKeyIsEmpty(): void
    {
        $controller = $this->createController();

        $request = new Request(
            content: '{"key":""}',
        );

        $response = $controller->__invoke($request);

        self::assertSame(400, $response->statusCode);
    }

    #[Test]
    public function returnsNotFoundWhenFileDoesNotExist(): void
    {
        $adapter = $this->createMock(StorageAdapterInterface::class);
        $adapter->method('fileExists')->willReturn(false);

        $controller = $this->createController(adapter: $adapter);

        $request = new Request(
            content: '{"key":"uploads/2024/01/nonexistent.jpg"}',
        );

        $response = $controller->__invoke($request);

        self::assertSame(404, $response->statusCode);
    }

    #[Test]
    public function returnsCreatedForSuccessfulRegistration(): void
    {
        $adapter = $this->createMock(StorageAdapterInterface::class);
        $adapter->method('fileExists')->willReturn(true);

        $bus = $this->createMock(MessageBusInterface::class);
        $bus->method('dispatch')
            ->willReturn(\WPPack\Component\Messenger\Envelope::wrap(new \stdClass()));

        $registrar = new AttachmentRegistrar(
            bus: $bus,
            prefix: 'uploads',
            blogSwitcher: new BlogSwitcher(),
            attachment: new AttachmentManager(new PostRepository()),
        );

        $controller = $this->createController(registrar: $registrar, adapter: $adapter);

        $key = 'uploads/2024/01/ctrl-test-' . uniqid() . '.jpg';
        $request = new Request(
            content: json_encode(['key' => $key]),
        );

        $response = $controller->__invoke($request);

        self::assertSame(201, $response->statusCode);
    }

    #[Test]
    public function returnsErrorForResizedImage(): void
    {
        $adapter = $this->createMock(StorageAdapterInterface::class);
        $adapter->expects(self::never())->method('fileExists');

        $bus = $this->createMock(MessageBusInterface::class);
        $bus->expects(self::never())->method('dispatch');

        $registrar = new AttachmentRegistrar(
            bus: $bus,
            prefix: 'uploads',
            blogSwitcher: new BlogSwitcher(),
            attachment: new AttachmentManager(new PostRepository()),
        );

        $controller = $this->createController(registrar: $registrar, adapter: $adapter);

        $request = new Request(
            content: '{"key":"uploads/2024/01/photo-100x200.jpg"}',
        );

        $response = $controller->__invoke($request);

        self::assertSame(400, $response->statusCode);
    }

    #[Test]
    public function worksWithPostData(): void
    {
        $adapter = $this->createMock(StorageAdapterInterface::class);
        $adapter->method('fileExists')->willReturn(true);

        $bus = $this->createMock(MessageBusInterface::class);
        $bus->method('dispatch')
            ->willReturn(\WPPack\Component\Messenger\Envelope::wrap(new \stdClass()));

        $registrar = new AttachmentRegistrar(
            bus: $bus,
            prefix: 'uploads',
            blogSwitcher: new BlogSwitcher(),
            attachment: new AttachmentManager(new PostRepository()),
        );

        $controller = $this->createController(registrar: $registrar, adapter: $adapter);

        $key = 'uploads/2024/01/ctrl-post-' . uniqid() . '.jpg';
        $request = new Request(
            post: ['key' => $key],
        );

        $response = $controller->__invoke($request);

        self::assertSame(201, $response->statusCode);
    }

    #[Test]
    public function malwareScanGatesTheRegistration(): void
    {
        $adapter = $this->createMock(StorageAdapterInterface::class);
        $adapter->method('fileExists')->willReturn(true);

        $bus = $this->createMock(MessageBusInterface::class);
        $bus->expects(self::once())->method('dispatch')
            ->willReturn(\WPPack\Component\Messenger\Envelope::wrap(new \stdClass()));

        $attachment = new AttachmentManager(new PostRepository());
        $registrar = new AttachmentRegistrar(
            bus: $bus,
            prefix: 'uploads',
            blogSwitcher: new BlogSwitcher(),
            attachment: $attachment,
        );
        $store = new InMemoryMalwareScanObjectStore();
        $guard = new MalwareScanGuard(new MalwareScanConfiguration(enabled: true), $store, 'uploads');
        $controller = new RegisterAttachmentController($registrar, $adapter, $attachment, $guard);

        $key = '2024/01/ctrl-scan-' . uniqid() . '.jpg';
        $request = new Request(content: json_encode(['key' => $key], \JSON_THROW_ON_ERROR));

        $store->put('uploads/' . $key);
        $response = $controller($request);
        self::assertSame(202, $response->statusCode);
        self::assertSame(['status' => 'pending', 'key' => $key, 'retry_after' => RegisterAttachmentController::RETRY_AFTER], $response->data);
        self::assertSame((string) RegisterAttachmentController::RETRY_AFTER, $response->headers['Retry-After'] ?? null);

        $store->put('uploads/' . $key, MalwareScanStatus::Failed);
        self::assertSame(422, $controller($request)->statusCode);

        $store->put('uploads/' . $key, MalwareScanStatus::NoThreatsFound);
        self::assertSame(201, $controller($request)->statusCode);
    }

    #[Test]
    public function infectedUploadIsRejectedAndRemoved(): void
    {
        $adapter = $this->createMock(StorageAdapterInterface::class);
        $adapter->method('fileExists')->willReturn(true);

        $bus = $this->createMock(MessageBusInterface::class);
        $bus->expects(self::never())->method('dispatch');

        $attachment = new AttachmentManager(new PostRepository());
        $registrar = new AttachmentRegistrar(
            bus: $bus,
            prefix: 'uploads',
            blogSwitcher: new BlogSwitcher(),
            attachment: $attachment,
        );
        $store = new InMemoryMalwareScanObjectStore();
        $store->put('uploads/2024/01/infected.jpg', MalwareScanStatus::ThreatsFound);
        $guard = new MalwareScanGuard(
            new MalwareScanConfiguration(enabled: true, infectedAction: InfectedObjectAction::Delete),
            $store,
            'uploads',
        );
        $controller = new RegisterAttachmentController($registrar, $adapter, $attachment, $guard);

        $response = $controller(new Request(content: '{"key":"2024/01/infected.jpg"}'));

        self::assertSame(422, $response->statusCode);
        self::assertSame('infected', $response->data['status'] ?? null);
        self::assertSame([], $store->objects);
    }

    /**
     * @return array{RegisterAttachmentController, InMemoryMalwareScanObjectStore, AttachmentRegistrar, MalwareScanGuard}
     */
    private function stagingController(
        MalwareScanConfiguration $config = new MalwareScanConfiguration(enabled: true),
        ?StorageAdapterInterface $adapter = null,
        ?LoggerInterface $logger = null,
    ): array {
        $bus = $this->createStub(MessageBusInterface::class);
        $bus->method('dispatch')->willReturn(\WPPack\Component\Messenger\Envelope::wrap(new \stdClass()));

        $attachment = new AttachmentManager(new PostRepository());
        $registrar = new AttachmentRegistrar(
            bus: $bus,
            prefix: 'uploads',
            blogSwitcher: new BlogSwitcher(),
            attachment: $attachment,
        );
        $store = new InMemoryMalwareScanObjectStore();
        $guard = new MalwareScanGuard($config, $store, 'uploads');

        if ($adapter === null) {
            // Staged keys are not looked up through the adapter, which adds the uploads path.
            $adapter = $this->createMock(StorageAdapterInterface::class);
            $adapter->expects(self::never())->method('fileExists');
        }

        return [new RegisterAttachmentController($registrar, $adapter, $attachment, $guard, $logger), $store, $registrar, $guard];
    }

    private static function request(string $key): Request
    {
        return new Request(content: json_encode(['key' => $key], \JSON_THROW_ON_ERROR));
    }

    /**
     * @return list<int>
     */
    private static function attachmentIds(string $relativePath): array
    {
        return array_map('intval', get_posts([
            'post_type' => 'attachment',
            'post_status' => 'any',
            'meta_key' => '_wp_attached_file',
            'meta_value' => $relativePath,
            'fields' => 'ids',
        ]));
    }

    #[Test]
    public function stagedUploadIsRegisteredUnderTheFinalKeyOnceClean(): void
    {
        [$controller, $store] = $this->stagingController();
        $path = '2024/01/staged-' . uniqid() . '.jpg';
        $staged = 'malware-scan-staging/uploads/' . $path;

        $store->put($staged);
        $response = $controller(self::request($staged));
        self::assertSame(202, $response->statusCode);
        self::assertSame($staged, $response->data['key'] ?? null);
        self::assertSame([], self::attachmentIds($path));

        $store->put($staged, MalwareScanStatus::NoThreatsFound);
        $response = $controller(self::request($staged));
        self::assertSame(201, $response->statusCode);
        self::assertSame(['uploads/' . $path => MalwareScanStatus::NoThreatsFound], $store->objects, 'moved out of staging');
        self::assertSame([$response->data['id'] ?? null], self::attachmentIds($path), 'the attachment is the final key');

        // Asked again, e.g. after a lost response: the promoted file is found.
        self::assertSame($response->data['id'] ?? null, $controller(self::request($staged))->data['id'] ?? null);
        self::assertCount(1, self::attachmentIds($path));
    }

    #[Test]
    public function stagedUploadPromotedByTheScanResultHandlerIsRegisteredOnce(): void
    {
        [$controller, $store, $registrar, $guard] = $this->stagingController();
        $path = '2024/01/raced-' . uniqid() . '.jpg';
        $staged = 'malware-scan-staging/uploads/' . $path;
        $store->put($staged, MalwareScanStatus::NoThreatsFound);

        $handler = new MalwareScanResultHandler(
            $registrar,
            new S3StorageConfiguration(dsn: 's3://b', bucket: 'b', region: 'us-east-1', uploadsPath: 'uploads'),
            $guard,
        );
        $handler(new MalwareScanResultMessage('b', $staged, 'NO_THREATS_FOUND'));
        $ids = self::attachmentIds($path);
        self::assertCount(1, $ids);

        $response = $controller(self::request($staged));
        self::assertSame(201, $response->statusCode);
        self::assertSame($ids[0], $response->data['id'] ?? null);
        self::assertSame($ids, self::attachmentIds($path));
    }

    #[Test]
    public function infectedStagedUploadIsQuarantined(): void
    {
        [$controller, $store] = $this->stagingController();
        $staged = 'malware-scan-staging/uploads/2024/01/bad.jpg';
        $store->put($staged, MalwareScanStatus::ThreatsFound);

        $response = $controller(self::request($staged));

        self::assertSame(422, $response->statusCode);
        self::assertSame('infected', $response->data['status'] ?? null);
        self::assertSame(['quarantine/uploads/2024/01/bad.jpg'], array_keys($store->objects));
    }

    /**
     * @return iterable<string, array{string, int}>
     */
    public static function keysThatAreNotPromoted(): iterable
    {
        yield 'staged key of a file outside the uploads path' => ['malware-scan-staging/wp-config.php', 400];
        yield 'staged key with a dot segment' => ['malware-scan-staging/uploads/../wp-config.php', 400];
        yield 'dot segment' => ['../wp-config.php', 400];
        yield 'empty segment' => ['2024//a.jpg', 400];
        yield 'quarantined file' => ['quarantine/uploads/2024/01/bad.jpg', 404];
    }

    #[Test]
    #[DataProvider('keysThatAreNotPromoted')]
    public function onlyStagedUploadsArePromoted(string $key, int $status): void
    {
        $adapter = $this->createStub(StorageAdapterInterface::class);
        $adapter->method('fileExists')->willReturn(false);
        [$controller, $store] = $this->stagingController(adapter: $adapter);
        $store->put($key, MalwareScanStatus::NoThreatsFound);

        self::assertSame($status, $controller(self::request($key))->statusCode);
        self::assertSame([], $store->copies);
    }

    #[Test]
    public function misconfiguredScanRefusesAndLogs(): void
    {
        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects(self::once())->method('error')->with(self::stringContains('outside the uploads path'));
        [$controller, $store] = $this->stagingController(
            new MalwareScanConfiguration(enabled: true, stagingPrefix: 'uploads/staging'),
            logger: $logger,
        );
        $store->put('uploads/staging/uploads/2024/01/a.jpg', MalwareScanStatus::NoThreatsFound);

        self::assertSame(503, $controller(self::request('uploads/staging/uploads/2024/01/a.jpg'))->statusCode);
        self::assertSame([], $store->copies);
    }
}
