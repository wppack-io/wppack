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
use WPPack\Component\Media\AttachmentManager;
use WPPack\Component\Media\AttachmentManagerInterface;
use WPPack\Component\Messenger\Envelope;
use WPPack\Component\Messenger\MessageBusInterface;
use WPPack\Component\Mime\MimeTypesInterface;
use WPPack\Component\PostType\PostRepository;
use WPPack\Component\Site\BlogSwitcher;
use WPPack\Plugin\S3StoragePlugin\Attachment\AttachmentRegistrar;
use WPPack\Plugin\S3StoragePlugin\Attachment\RegistrationLock;
use WPPack\Plugin\S3StoragePlugin\Message\GenerateThumbnailsMessage;

#[CoversClass(AttachmentRegistrar::class)]
#[CoversClass(RegistrationLock::class)]
final class AttachmentRegistrarTest extends TestCase
{
    private AttachmentRegistrar $registrar;

    protected function setUp(): void
    {
        $bus = $this->createMock(MessageBusInterface::class);
        $this->registrar = new AttachmentRegistrar(
            bus: $bus,
            prefix: 'wp-content/uploads',
            blogSwitcher: new BlogSwitcher(),
            attachment: new AttachmentManager(new PostRepository()),
        );
    }

    #[Test]
    #[DataProvider('resizedImageProvider')]
    public function isResizedImageReturnsTrueForResizedImages(string $key): void
    {
        self::assertTrue($this->registrar->isResizedImage($key));
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function resizedImageProvider(): iterable
    {
        yield 'width x height' => ['wp-content/uploads/2024/01/photo-100x200.jpg'];
        yield 'large dimensions' => ['wp-content/uploads/2024/01/image-1920x1080.png'];
        yield 'small dimensions' => ['wp-content/uploads/2024/01/thumb-1x1.gif'];
        yield 'scaled' => ['wp-content/uploads/2024/01/photo-scaled.jpg'];
        yield 'rotated' => ['wp-content/uploads/2024/01/image-rotated.png'];
        yield 'edited timestamp' => ['wp-content/uploads/2024/01/photo-e1234567890.jpg'];
        yield 'edited long timestamp' => ['wp-content/uploads/2024/01/photo-e12345678901234.webp'];
        yield 'nested path with dimensions' => ['wp-content/uploads/sites/2/2024/01/photo-300x300.jpg'];
        yield 'nested path with scaled' => ['wp-content/uploads/sites/3/2024/01/photo-scaled.png'];
    }

    #[Test]
    #[DataProvider('nonResizedImageProvider')]
    public function isResizedImageReturnsFalseForOriginalImages(string $key): void
    {
        self::assertFalse($this->registrar->isResizedImage($key));
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function nonResizedImageProvider(): iterable
    {
        yield 'original image' => ['wp-content/uploads/2024/01/photo.jpg'];
        yield 'original png' => ['wp-content/uploads/2024/01/image.png'];
        yield 'pdf file' => ['wp-content/uploads/2024/01/document.pdf'];
        yield 'video file' => ['wp-content/uploads/2024/01/video.mp4'];
        yield 'dimensions in name' => ['wp-content/uploads/2024/01/100x200.jpg'];
        yield 'name with number' => ['wp-content/uploads/2024/01/photo-1.jpg'];
        yield 'name with text suffix' => ['wp-content/uploads/2024/01/photo-edited.jpg'];
        yield 'short e timestamp' => ['wp-content/uploads/2024/01/photo-e12345.jpg'];
        yield 'no extension' => ['wp-content/uploads/2024/01/README'];
        yield 'multiple dots' => ['wp-content/uploads/2024/01/file.backup.jpg'];
    }

    #[Test]
    public function parseBlogIdReturnsMainSiteIdForMainSite(): void
    {
        self::assertSame(get_main_site_id(), $this->registrar->parseBlogId('wp-content/uploads/2024/01/photo.jpg'));
    }

    #[Test]
    public function parseBlogIdFromMultisite(): void
    {
        self::assertSame(2, $this->registrar->parseBlogId('wp-content/uploads/sites/2/2024/01/photo.jpg'));
        self::assertSame(42, $this->registrar->parseBlogId('wp-content/uploads/sites/42/2024/01/photo.jpg'));
        self::assertSame(100, $this->registrar->parseBlogId('wp-content/uploads/sites/100/image.png'));
    }

    #[Test]
    public function parseBlogIdReturnsMainSiteIdForPathWithoutSitesPattern(): void
    {
        self::assertSame(get_main_site_id(), $this->registrar->parseBlogId('wp-content/uploads/2024/01/file.pdf'));
        self::assertSame(get_main_site_id(), $this->registrar->parseBlogId('other-prefix/image.jpg'));
        self::assertSame(get_main_site_id(), $this->registrar->parseBlogId('wp-content/uploads/sites/file.jpg'));
    }

    #[Test]
    public function registerReturnsNullForResizedImage(): void
    {
        $bus = $this->createMock(MessageBusInterface::class);
        $bus->expects(self::never())->method('dispatch');

        $registrar = new AttachmentRegistrar(
            bus: $bus,
            prefix: 'wp-content/uploads',
            blogSwitcher: new BlogSwitcher(),
            attachment: new AttachmentManager(new PostRepository()),
        );

        $result = $registrar->register('wp-content/uploads/2024/01/photo-100x200.jpg');

        self::assertNull($result);
    }

    #[Test]
    public function registerCreatesAttachmentForOriginalImage(): void
    {
        $bus = $this->createMock(MessageBusInterface::class);
        $bus->expects(self::once())->method('dispatch')
            ->with(self::isInstanceOf(GenerateThumbnailsMessage::class))
            ->willReturn(Envelope::wrap(new \stdClass()));

        $registrar = new AttachmentRegistrar(
            bus: $bus,
            prefix: 'wp-content/uploads',
            blogSwitcher: new BlogSwitcher(),
            attachment: new AttachmentManager(new PostRepository()),
        );

        $key = 'wp-content/uploads/2024/01/registrar-original-' . uniqid() . '.jpg';
        $result = $registrar->register($key);

        self::assertIsInt($result);
        self::assertGreaterThan(0, $result);
    }

    #[Test]
    public function registerPassesUserIdToAttachment(): void
    {
        $bus = $this->createMock(MessageBusInterface::class);
        $bus->expects(self::once())->method('dispatch')
            ->willReturn(Envelope::wrap(new \stdClass()));

        $registrar = new AttachmentRegistrar(
            bus: $bus,
            prefix: 'wp-content/uploads',
            blogSwitcher: new BlogSwitcher(),
            attachment: new AttachmentManager(new PostRepository()),
        );

        $key = 'wp-content/uploads/2024/01/registrar-user-' . uniqid() . '.jpg';
        $result = $registrar->register($key, 42);

        self::assertIsInt($result);
        self::assertGreaterThan(0, $result);
    }

    #[Test]
    public function registerReturnsExistingAttachmentForDuplicate(): void
    {
        $bus = $this->createMock(MessageBusInterface::class);
        $bus->expects(self::once())->method('dispatch')
            ->willReturn(Envelope::wrap(new \stdClass()));

        $registrar = new AttachmentRegistrar(
            bus: $bus,
            prefix: 'wp-content/uploads',
            blogSwitcher: new BlogSwitcher(),
            attachment: new AttachmentManager(new PostRepository()),
        );

        $key = 'wp-content/uploads/2024/01/registrar-dup-' . uniqid() . '.jpg';

        // First call creates
        $firstId = $registrar->register($key);
        self::assertIsInt($firstId);

        // Second call with fresh bus mock (should not dispatch)
        $bus2 = $this->createMock(MessageBusInterface::class);
        $bus2->expects(self::never())->method('dispatch');

        $registrar2 = new AttachmentRegistrar(
            bus: $bus2,
            prefix: 'wp-content/uploads',
            blogSwitcher: new BlogSwitcher(),
            attachment: new AttachmentManager(new PostRepository()),
        );

        $secondId = $registrar2->register($key);

        self::assertSame($firstId, $secondId);
    }

    #[Test]
    public function registerHandlesMultisitePath(): void
    {
        $currentBlogId = get_current_blog_id();
        $siteId = self::createSite();

        try {
            $bus = $this->createMock(MessageBusInterface::class);
            $bus->expects(self::once())->method('dispatch')
                ->with(self::callback(static function (object $msg) use ($siteId): bool {
                    return $msg instanceof GenerateThumbnailsMessage
                        && $msg->blogId === $siteId;
                }))
                ->willReturn(Envelope::wrap(new \stdClass()));

            $registrar = new AttachmentRegistrar(
                bus: $bus,
                prefix: 'wp-content/uploads',
                blogSwitcher: new BlogSwitcher(),
                attachment: new AttachmentManager(new PostRepository()),
            );

            $file = '2024/01/registrar-multi-' . uniqid() . '.jpg';
            $attachmentId = $registrar->register('wp-content/uploads/sites/' . $siteId . '/' . $file);

            self::assertNotNull($attachmentId);
            self::assertSame($currentBlogId, get_current_blog_id());
            switch_to_blog($siteId);
            try {
                self::assertSame($file, get_post_meta($attachmentId, '_wp_attached_file', true), 'registered in the site of the key');
            } finally {
                restore_current_blog();
            }
        } finally {
            self::deleteSite($siteId);
        }
    }

    #[Test]
    public function keysOfASiteThatDoesNotExistAreNotRegistered(): void
    {
        $bus = $this->createMock(MessageBusInterface::class);
        $bus->expects(self::never())->method('dispatch');

        $attachment = $this->createMock(AttachmentManagerInterface::class);
        $attachment->expects(self::never())->method('insert');
        $attachment->expects(self::never())->method('delete');

        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects(self::once())->method('warning');

        $registrar = new AttachmentRegistrar(
            bus: $bus,
            prefix: 'wp-content/uploads',
            blogSwitcher: new BlogSwitcher(),
            attachment: $attachment,
            logger: $logger,
        );

        $key = 'wp-content/uploads/sites/999999/2024/01/gone-' . uniqid() . '.jpg';

        self::assertNull($registrar->register($key));
        self::assertNull($registrar->unregister($key));
    }

    #[Test]
    public function registerRestoresBlogOnException(): void
    {
        $currentBlogId = get_current_blog_id();
        $siteId = self::createSite();

        try {
            $bus = $this->createMock(MessageBusInterface::class);
            $bus->expects(self::once())->method('dispatch')
                ->willThrowException(new \RuntimeException('Bus error'));

            $registrar = new AttachmentRegistrar(
                bus: $bus,
                prefix: 'wp-content/uploads',
                blogSwitcher: new BlogSwitcher(),
                attachment: new AttachmentManager(new PostRepository()),
            );

            $key = 'wp-content/uploads/sites/' . $siteId . '/2024/01/registrar-exc-' . uniqid() . '.jpg';

            try {
                $registrar->register($key);
                self::fail('the exception of the bus is not swallowed');
            } catch (\RuntimeException $e) {
                self::assertSame('Bus error', $e->getMessage());
            }

            self::assertSame($currentBlogId, get_current_blog_id());
        } finally {
            self::deleteSite($siteId);
        }
    }

    #[Test]
    public function registerWithCustomMimeTypes(): void
    {
        $bus = $this->createMock(MessageBusInterface::class);
        $bus->expects(self::once())->method('dispatch')
            ->willReturn(Envelope::wrap(new \stdClass()));

        $mimeTypes = $this->createMock(MimeTypesInterface::class);
        $mimeTypes->method('guessMimeType')->willReturn('image/webp');

        $registrar = new AttachmentRegistrar(
            bus: $bus,
            prefix: 'wp-content/uploads',
            blogSwitcher: new BlogSwitcher(),
            attachment: new AttachmentManager(new PostRepository()),
            mimeTypes: $mimeTypes,
        );

        $key = 'wp-content/uploads/2024/01/registrar-mime-' . uniqid() . '.webp';
        $result = $registrar->register($key);

        self::assertIsInt($result);
    }

    #[Test]
    public function registerWithNullMimeTypeFallsBackToOctetStream(): void
    {
        $bus = $this->createMock(MessageBusInterface::class);
        $bus->expects(self::once())->method('dispatch')
            ->willReturn(Envelope::wrap(new \stdClass()));

        $mimeTypes = $this->createMock(MimeTypesInterface::class);
        $mimeTypes->method('guessMimeType')->willReturn(null);

        $registrar = new AttachmentRegistrar(
            bus: $bus,
            prefix: 'wp-content/uploads',
            blogSwitcher: new BlogSwitcher(),
            attachment: new AttachmentManager(new PostRepository()),
            mimeTypes: $mimeTypes,
        );

        $key = 'wp-content/uploads/2024/01/registrar-null-' . uniqid() . '.xyz';
        $result = $registrar->register($key);

        self::assertIsInt($result);
    }

    #[Test]
    public function registerWithLogger(): void
    {
        $bus = $this->createMock(MessageBusInterface::class);
        $bus->expects(self::once())->method('dispatch')
            ->willReturn(Envelope::wrap(new \stdClass()));

        $logger = $this->createMock(LoggerInterface::class);

        $registrar = new AttachmentRegistrar(
            bus: $bus,
            prefix: 'wp-content/uploads',
            blogSwitcher: new BlogSwitcher(),
            attachment: new AttachmentManager(new PostRepository()),
            logger: $logger,
        );

        $key = 'wp-content/uploads/2024/01/registrar-log-' . uniqid() . '.jpg';
        $result = $registrar->register($key);

        self::assertIsInt($result);
    }

    #[Test]
    public function registerWithPrefixTrailingSlash(): void
    {
        $bus = $this->createMock(MessageBusInterface::class);
        $bus->expects(self::once())->method('dispatch')
            ->willReturn(Envelope::wrap(new \stdClass()));

        $registrar = new AttachmentRegistrar(
            bus: $bus,
            prefix: 'wp-content/uploads/',
            blogSwitcher: new BlogSwitcher(),
            attachment: new AttachmentManager(new PostRepository()),
        );

        $key = 'wp-content/uploads/2024/01/registrar-trail-' . uniqid() . '.jpg';
        $result = $registrar->register($key);

        self::assertIsInt($result);
    }

    #[Test]
    public function unregisterDeletesExistingAttachment(): void
    {
        $bus = $this->createMock(MessageBusInterface::class);
        $bus->method('dispatch')
            ->willReturn(Envelope::wrap(new \stdClass()));

        $registrar = new AttachmentRegistrar(
            bus: $bus,
            prefix: 'wp-content/uploads',
            blogSwitcher: new BlogSwitcher(),
            attachment: new AttachmentManager(new PostRepository()),
        );

        $key = 'wp-content/uploads/2024/01/unregister-' . uniqid() . '.jpg';
        $createdId = $registrar->register($key);
        self::assertIsInt($createdId);

        $deletedId = $registrar->unregister($key);

        self::assertSame($createdId, $deletedId);
        self::assertNull(get_post($deletedId), 'Attachment should have been deleted from the database.');
    }

    #[Test]
    public function unregisterReturnsNullForNonExistentAttachment(): void
    {
        $bus = $this->createMock(MessageBusInterface::class);
        $bus->expects(self::never())->method('dispatch');

        $registrar = new AttachmentRegistrar(
            bus: $bus,
            prefix: 'wp-content/uploads',
            blogSwitcher: new BlogSwitcher(),
            attachment: new AttachmentManager(new PostRepository()),
        );

        $key = 'wp-content/uploads/2024/01/nonexistent-' . uniqid() . '.jpg';
        $result = $registrar->unregister($key);

        self::assertNull($result);
    }

    #[Test]
    public function unregisterReturnsNullForResizedImage(): void
    {
        $bus = $this->createMock(MessageBusInterface::class);
        $bus->expects(self::never())->method('dispatch');

        $registrar = new AttachmentRegistrar(
            bus: $bus,
            prefix: 'wp-content/uploads',
            blogSwitcher: new BlogSwitcher(),
            attachment: new AttachmentManager(new PostRepository()),
        );

        $result = $registrar->unregister('wp-content/uploads/2024/01/photo-100x200.jpg');

        self::assertNull($result);
    }

    #[Test]
    public function unregisterHandlesMultisitePath(): void
    {
        $currentBlogId = get_current_blog_id();
        $siteId = self::createSite();

        try {
            $bus = $this->createMock(MessageBusInterface::class);
            $bus->method('dispatch')
                ->willReturn(Envelope::wrap(new \stdClass()));

            $registrar = new AttachmentRegistrar(
                bus: $bus,
                prefix: 'wp-content/uploads',
                blogSwitcher: new BlogSwitcher(),
                attachment: new AttachmentManager(new PostRepository()),
            );

            $key = 'wp-content/uploads/sites/' . $siteId . '/2024/01/unregister-multi-' . uniqid() . '.jpg';
            $attachmentId = $registrar->register($key);

            self::assertNotNull($attachmentId);
            self::assertSame($attachmentId, $registrar->unregister($key));
            self::assertSame($currentBlogId, get_current_blog_id());
        } finally {
            self::deleteSite($siteId);
        }
    }

    #[Test]
    public function unregisterWithLoggerLogsWhenAttachmentNotFound(): void
    {
        $bus = $this->createMock(MessageBusInterface::class);
        $bus->expects(self::never())->method('dispatch');

        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects(self::once())->method('debug')
            ->with(
                'No attachment found for "{path}", skipping deletion.',
                self::isType('array'),
            );

        $registrar = new AttachmentRegistrar(
            bus: $bus,
            prefix: 'wp-content/uploads',
            blogSwitcher: new BlogSwitcher(),
            attachment: new AttachmentManager(new PostRepository()),
            logger: $logger,
        );

        $key = 'wp-content/uploads/2024/01/unregister-log-' . uniqid() . '.jpg';
        $result = $registrar->unregister($key);

        self::assertNull($result);
    }

    private static function lockOption(string $relativePath): string
    {
        return 'wppack_storage_lock_' . md5('attachment:' . get_main_site_id() . ':' . $relativePath);
    }

    private static function holdLock(string $relativePath, int $since): void
    {
        global $wpdb;

        $wpdb->insert($wpdb->options, ['option_name' => self::lockOption($relativePath), 'option_value' => (string) $since, 'autoload' => 'off']);
    }

    private static function lockValue(string $relativePath): ?string
    {
        global $wpdb;

        $value = $wpdb->get_var($wpdb->prepare("SELECT option_value FROM {$wpdb->options} WHERE option_name = %s", self::lockOption($relativePath)));

        return \is_string($value) ? $value : null;
    }

    private function lockedRegistrar(AttachmentManagerInterface $attachment, int $waitFor = 10_000): AttachmentRegistrar
    {
        $bus = $this->createStub(MessageBusInterface::class);
        $bus->method('dispatch')->willReturn(Envelope::wrap(new \stdClass()));

        return new AttachmentRegistrar(
            bus: $bus,
            prefix: 'wp-content/uploads',
            blogSwitcher: new BlogSwitcher(),
            attachment: $attachment,
            lock: new RegistrationLock(waitFor: $waitFor),
        );
    }

    #[Test]
    public function lookupAndInsertRunUnderALock(): void
    {
        $path = '2026/12/locked-' . uniqid() . '.jpg';
        $attachment = $this->createMock(AttachmentManagerInterface::class);
        $attachment->method('findByMeta')->willReturnCallback(static function () use ($path): ?int {
            self::assertNotNull(self::lockValue($path), 'held while looking up');

            return null;
        });
        $attachment->expects(self::once())->method('insert')->willReturnCallback(static function () use ($path): int {
            self::assertNotNull(self::lockValue($path), 'held while inserting');

            return 4242;
        });

        self::assertSame(4242, $this->lockedRegistrar($attachment)->register('wp-content/uploads/' . $path));
        self::assertNull(self::lockValue($path), 'released');
    }

    #[Test]
    public function registrationWaitsForALockHeldByAnotherProcess(): void
    {
        $path = '2026/12/busy-' . uniqid() . '.jpg';
        self::holdLock($path, time());

        $attachment = $this->createMock(AttachmentManagerInterface::class);
        $attachment->expects(self::never())->method('insert');
        // The other process registered it meanwhile.
        $attachment->method('findByMeta')->willReturn(77);

        try {
            self::assertSame(77, $this->lockedRegistrar($attachment, waitFor: 200)->register('wp-content/uploads/' . $path));
            self::assertNotNull(self::lockValue($path), 'the lock of the other process is left alone');
        } finally {
            delete_option(self::lockOption($path));
        }
    }

    #[Test]
    public function lockLeftByADeadProcessIsTakenOver(): void
    {
        $path = '2026/12/stale-' . uniqid() . '.jpg';
        self::holdLock($path, time() - 3600);

        $attachment = $this->createMock(AttachmentManagerInterface::class);
        $attachment->method('findByMeta')->willReturn(null);
        $attachment->expects(self::once())->method('insert')->willReturn(4343);

        self::assertSame(4343, $this->lockedRegistrar($attachment, waitFor: 200)->register('wp-content/uploads/' . $path));
        self::assertNull(self::lockValue($path));
    }

    #[Test]
    public function aLockThatAnotherProcessTookOverIsNotReleased(): void
    {
        $path = '2026/12/outlived-' . uniqid() . '.jpg';

        $attachment = $this->createMock(AttachmentManagerInterface::class);
        $attachment->method('findByMeta')->willReturn(null);
        $attachment->method('insert')->willReturnCallback(static function () use ($path): int {
            // This process outlived the expiry, and another one took the lock over.
            global $wpdb;
            $wpdb->update($wpdb->options, ['option_value' => '9999999999:other'], ['option_name' => self::lockOption($path)]);

            return 4444;
        });

        try {
            self::assertSame(4444, $this->lockedRegistrar($attachment)->register('wp-content/uploads/' . $path));
            self::assertSame('9999999999:other', self::lockValue($path), 'the lock of the other process is left alone');
        } finally {
            delete_option(self::lockOption($path));
        }
    }

    #[Test]
    public function thumbnailsAreRequestedOnlyByTheRegistrationThatInserted(): void
    {
        $bus = $this->createMock(MessageBusInterface::class);
        $bus->expects(self::once())->method('dispatch')->willReturn(Envelope::wrap(new \stdClass()));
        $registrar = new AttachmentRegistrar(
            bus: $bus,
            prefix: 'wp-content/uploads',
            blogSwitcher: new BlogSwitcher(),
            attachment: new AttachmentManager(new PostRepository()),
        );
        $key = 'wp-content/uploads/2026/12/twice-' . uniqid() . '.jpg';

        $id = $registrar->register($key);

        self::assertNotNull($id);
        self::assertSame($id, $registrar->register($key));
    }

    #[Test]
    public function parseBlogIdFromAKeyRelativeToTheUploadsPath(): void
    {
        self::assertSame(2, $this->registrar->parseBlogId('sites/2/2024/01/photo.jpg'));
        self::assertSame(get_main_site_id(), $this->registrar->parseBlogId('2024/01/photo.jpg'));
        self::assertSame(get_main_site_id(), $this->registrar->parseBlogId('2024/01/sites/2/photo.jpg'));
        self::assertSame(get_main_site_id(), $this->registrar->parseBlogId('wp-content/uploads/2024/sites/2/photo.jpg'));
    }

    #[Test]
    public function aKeyIsOfTheCurrentSiteOnlyInItsUploads(): void
    {
        self::assertTrue($this->registrar->isOfCurrentSite('2024/01/photo.jpg'));
        self::assertTrue($this->registrar->isOfCurrentSite('wp-content/uploads/2024/01/photo.jpg'));
        self::assertFalse($this->registrar->isOfCurrentSite('sites/2/2024/01/photo.jpg'));
        self::assertFalse($this->registrar->isOfCurrentSite('wp-content/uploads/sites/2/2024/01/photo.jpg'));
    }

    /**
     * A site of the network, for the tests of keys under `sites/{id}/`;
     * those are not a site's on a single site.
     */
    private static function createSite(): int
    {
        if (!is_multisite()) {
            self::markTestSkipped('Needs a multisite: run with WP_MULTISITE=1.');
        }

        $siteId = wp_insert_site([
            'domain' => 'registrar-' . uniqid() . '.example.org',
            'path' => '/',
        ]);
        if ($siteId instanceof \WP_Error) {
            self::fail($siteId->get_error_message());
        }

        return $siteId;
    }

    private static function deleteSite(int $siteId): void
    {
        wp_delete_site($siteId);
    }
}
