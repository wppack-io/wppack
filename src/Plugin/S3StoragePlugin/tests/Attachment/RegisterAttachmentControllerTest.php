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
use WPPack\Component\HttpFoundation\Request;
use WPPack\Component\Media\AttachmentManager;
use WPPack\Component\Messenger\MessageBusInterface;
use WPPack\Component\PostType\PostRepository;
use WPPack\Component\Site\BlogSwitcher;
use WPPack\Component\Storage\Adapter\StorageAdapterInterface;
use WPPack\Plugin\S3StoragePlugin\Attachment\AttachmentRegistrar;
use WPPack\Plugin\S3StoragePlugin\Attachment\RegisterAttachmentController;
use WPPack\Plugin\S3StoragePlugin\MalwareScan\InfectedObjectAction;
use WPPack\Plugin\S3StoragePlugin\MalwareScan\MalwareScanConfiguration;
use WPPack\Plugin\S3StoragePlugin\MalwareScan\MalwareScanGuard;
use WPPack\Plugin\S3StoragePlugin\MalwareScan\MalwareScanStatus;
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

    /**
     * @return iterable<string, array{string}>
     */
    public static function unsafeKeys(): iterable
    {
        yield 'parent segment' => ['uploads/2026/12/../../../wp-config.php'];
        yield 'current segment' => ['uploads/./2026/a.jpg'];
        yield 'empty segment' => ['uploads//a.jpg'];
        yield 'backslash' => ['uploads/2026\\a.jpg'];
        yield 'control character' => ["uploads/a\nb.jpg"];
    }

    #[Test]
    #[DataProvider('unsafeKeys')]
    public function refusesAKeyThatIsNotAPlainPath(string $key): void
    {
        $adapter = $this->createMock(StorageAdapterInterface::class);
        $adapter->expects(self::never())->method('fileExists');
        $controller = $this->createController(adapter: $adapter);

        $response = $controller->__invoke(new Request(content: (string) json_encode(['key' => $key])));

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

    #[Test]
    public function refusesAKeyOfAnotherSite(): void
    {
        $adapter = $this->createMock(StorageAdapterInterface::class);
        $adapter->expects(self::never())->method('fileExists');
        $controller = $this->createController(adapter: $adapter);

        $response = $controller->__invoke(new Request(content: '{"key":"sites/2/2024/01/photo.jpg"}'));

        self::assertSame(403, $response->statusCode);
    }
}
