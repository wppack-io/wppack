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

namespace WPPack\Plugin\S3StoragePlugin\Attachment;

use Psr\Log\LoggerInterface;
use WPPack\Component\Media\AttachmentManagerInterface;
use WPPack\Component\Media\Exception\AttachmentException;
use WPPack\Component\Messenger\MessageBusInterface;
use WPPack\Component\Mime\MimeTypes;
use WPPack\Component\Mime\MimeTypesInterface;
use WPPack\Component\Site\BlogContext;
use WPPack\Component\Site\BlogContextInterface;
use WPPack\Component\Site\BlogSwitcherInterface;
use WPPack\Component\Site\SiteRepository;
use WPPack\Component\Site\SiteRepositoryInterface;
use WPPack\Plugin\S3StoragePlugin\Message\GenerateThumbnailsMessage;

final readonly class AttachmentRegistrar
{
    private MimeTypesInterface $mimeTypes;

    public function __construct(
        private MessageBusInterface $bus,
        private string $prefix,
        private BlogSwitcherInterface $blogSwitcher,
        private AttachmentManagerInterface $attachment,
        ?MimeTypesInterface $mimeTypes = null,
        private ?LoggerInterface $logger = null,
        private BlogContextInterface $blogContext = new BlogContext(),
        private RegistrationLock $lock = new RegistrationLock(),
        private SiteRepositoryInterface $sites = new SiteRepository(),
    ) {
        $this->mimeTypes = $mimeTypes ?? MimeTypes::getDefault();
    }

    public function register(string $key, ?int $userId = null): ?int
    {
        if ($this->isResizedImage($key)) {
            return null;
        }

        $blogId = $this->parseBlogId($key);

        if (!$this->siteExists($blogId)) {
            $this->logger?->warning('Not registering "{key}": site {blog_id} does not exist.', [
                'key' => $key,
                'blog_id' => $blogId,
            ]);

            return null;
        }

        return $this->blogSwitcher->runInBlogIfNeeded($blogId, function () use ($key, $blogId, $userId): ?int {
            $relativePath = $this->extractRelativePath($key, $blogId);

            // Looking up and inserting is one step: the browser and the event
            // handlers may register the same file at the same time.
            try {
                [$attachmentId, $inserted] = $this->lock->run(
                    'attachment:' . $blogId . ':' . $relativePath,
                    fn(): array => $this->insertUnlessExists($key, $relativePath, $userId),
                );
            } catch (RegistrationLockTimeoutException $e) {
                $this->logger?->error('Could not register "{key}": {error}', [
                    'key' => $key,
                    'error' => $e->getMessage(),
                ]);

                return $this->findExistingAttachment($relativePath);
            }

            if ($inserted && $attachmentId !== null) {
                $this->bus->dispatch(new GenerateThumbnailsMessage(
                    attachmentId: $attachmentId,
                    blogId: $blogId,
                ));
            }

            return $attachmentId;
        });
    }

    public function unregister(string $key): ?int
    {
        if ($this->isResizedImage($key)) {
            return null;
        }

        $blogId = $this->parseBlogId($key);

        if (!$this->siteExists($blogId)) {
            $this->logger?->debug('Not unregistering "{key}": site {blog_id} does not exist.', [
                'key' => $key,
                'blog_id' => $blogId,
            ]);

            return null;
        }

        return $this->blogSwitcher->runInBlogIfNeeded($blogId, function () use ($key, $blogId): ?int {
            $relativePath = $this->extractRelativePath($key, $blogId);
            $existingId = $this->findExistingAttachment($relativePath);

            if ($existingId === null) {
                $this->logger?->debug('No attachment found for "{path}", skipping deletion.', [
                    'path' => $relativePath,
                ]);

                return null;
            }

            $result = $this->attachment->delete($existingId, true);

            if ($result === null) {
                $this->logger?->error('wp_delete_attachment failed for attachment ID {id}.', [
                    'id' => $existingId,
                ]);

                return null;
            }

            return $existingId;
        });
    }

    /**
     * Detect resized/derivative images that should not create new attachments.
     *
     * Matches patterns:
     * - `-{width}x{height}` (e.g., `-100x200.jpg`)
     * - `-scaled` (e.g., `image-scaled.jpg`)
     * - `-rotated` (e.g., `image-rotated.png`)
     * - `-e{timestamp}` with 10+ digits (e.g., `image-e1234567890.jpg`)
     */
    public function isResizedImage(string $key): bool
    {
        $filename = pathinfo($key, \PATHINFO_FILENAME);

        if (preg_match('/-\d+x\d+$/', $filename) === 1) {
            return true;
        }

        if (str_ends_with($filename, '-scaled')) {
            return true;
        }

        if (str_ends_with($filename, '-rotated')) {
            return true;
        }

        if (preg_match('/-e\d{10,}$/', $filename) === 1) {
            return true;
        }

        return false;
    }

    /**
     * The blog a key belongs to: the one of its `sites/{blog_id}/` directory,
     * else the main site. A key is relative to the uploads path, as the
     * adapter takes it, or a whole S3 key from an event.
     */
    public function parseBlogId(string $key): int
    {
        if (preg_match('#^sites/(\d+)/#', $this->stripPrefix($key), $matches) === 1) {
            return (int) $matches[1];
        }

        return $this->blogContext->getMainSiteId();
    }

    /**
     * Whether a key is in the uploads of the current site.
     */
    public function isOfCurrentSite(string $key): bool
    {
        return $this->parseBlogId($key) === $this->blogContext->getCurrentBlogId();
    }

    /**
     * Whether the blog of a key is a site of this install. switch_to_blog()
     * does not check, so a key of a deleted site, or a `sites/{id}/` key on a
     * single site, would be written to tables that do not exist or to the
     * wrong site.
     */
    private function siteExists(int $blogId): bool
    {
        if ($blogId === $this->blogContext->getMainSiteId()) {
            return true;
        }

        return $this->blogContext->isMultisite() && $this->sites->find($blogId) !== null;
    }

    private function stripPrefix(string $key): string
    {
        $prefix = rtrim($this->prefix, '/') . '/';

        return $prefix !== '/' && str_starts_with($key, $prefix) ? substr($key, \strlen($prefix)) : $key;
    }

    private function extractRelativePath(string $key, int $blogId): string
    {
        $relativePath = $this->stripPrefix($key);

        if ($blogId !== $this->blogContext->getMainSiteId()) {
            $sitePrefix = 'sites/' . $blogId . '/';
            if (str_starts_with($relativePath, $sitePrefix)) {
                $relativePath = substr($relativePath, \strlen($sitePrefix));
            }
        }

        return $relativePath;
    }

    /**
     * @return array{?int, bool} the attachment ID, and whether it was inserted now
     */
    private function insertUnlessExists(string $key, string $relativePath, ?int $userId): array
    {
        $existingId = $this->findExistingAttachment($relativePath);
        if ($existingId !== null) {
            $this->logger?->debug('Attachment already exists for "{path}" (ID: {id}), skipping.', [
                'path' => $relativePath,
                'id' => $existingId,
            ]);

            return [$existingId, false];
        }

        $mimeType = $this->mimeTypes->guessMimeType($relativePath) ?? 'application/octet-stream';

        $attachmentData = [
            'post_title' => pathinfo($relativePath, \PATHINFO_FILENAME),
            'post_mime_type' => $mimeType,
            'post_status' => 'inherit',
        ];

        if ($userId !== null) {
            $attachmentData['post_author'] = $userId;
        }

        try {
            $attachmentId = $this->attachment->insert($attachmentData, $relativePath);
        } catch (AttachmentException $e) {
            $this->logger?->error('wp_insert_attachment failed for key "{key}": {error}', [
                'key' => $key,
                'error' => $e->getMessage(),
            ]);

            return [null, false];
        }

        return $attachmentId > 0 ? [$attachmentId, true] : [null, false];
    }

    private function findExistingAttachment(string $relativePath): ?int
    {
        return $this->attachment->findByMeta('_wp_attached_file', $relativePath);
    }
}
