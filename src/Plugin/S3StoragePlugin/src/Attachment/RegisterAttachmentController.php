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

use WPPack\Component\HttpFoundation\JsonResponse;
use WPPack\Component\HttpFoundation\Request;
use WPPack\Component\Media\AttachmentManagerInterface;
use WPPack\Component\Rest\AbstractRestController;
use WPPack\Component\Rest\Attribute\RestRoute;
use WPPack\Component\Rest\HttpMethod;
use WPPack\Component\Role\Attribute\IsGranted;
use WPPack\Component\Storage\Adapter\StorageAdapterInterface;
use WPPack\Plugin\S3StoragePlugin\MalwareScan\MalwareScanGuard;
use WPPack\Plugin\S3StoragePlugin\MalwareScan\MalwareScanVerdict;

#[RestRoute(route: '/s3/register-attachment', methods: HttpMethod::POST, namespace: 'wppack/v1')]
#[IsGranted('upload_files')]
final class RegisterAttachmentController extends AbstractRestController
{
    /** Seconds the client waits before it asks again while a malware scan is pending. */
    public const RETRY_AFTER = 2;

    public function __construct(
        private readonly AttachmentRegistrar $registrar,
        private readonly StorageAdapterInterface $adapter,
        private readonly AttachmentManagerInterface $attachment,
        private readonly ?MalwareScanGuard $guard = null,
    ) {}

    public function __invoke(Request $request): JsonResponse
    {
        $payload = $request->getPayload();
        $key = $payload->getString('key');

        if ($key === '') {
            return $this->json(['error' => 'The "key" parameter is required.'], 400);
        }

        if (!self::isPlainKey($key)) {
            return $this->json(['error' => 'The "key" parameter is not a valid object key.'], 400);
        }

        // The key names the site it is registered in: only the current one.
        if (!$this->registrar->isOfCurrentSite($key)) {
            return $this->json(['error' => 'The file is not in the uploads of this site.'], 403);
        }

        if ($this->registrar->isResizedImage($key)) {
            return $this->json(['error' => 'Resized images cannot be registered as attachments.'], 400);
        }

        if (!$this->adapter->fileExists($key)) {
            return $this->json(['error' => sprintf('File "%s" does not exist in storage.', $key)], 404);
        }

        if ($this->guard !== null) {
            $response = match ($this->guard->inspect($key)) {
                MalwareScanVerdict::Clean => null,
                // Accepted: the client asks again until the scan is done.
                MalwareScanVerdict::Pending => $this->json([
                    'status' => MalwareScanVerdict::Pending->value,
                    'key' => $key,
                    'retry_after' => self::RETRY_AFTER,
                ], 202, ['Retry-After' => (string) self::RETRY_AFTER]),
                MalwareScanVerdict::Infected => $this->json([
                    'status' => MalwareScanVerdict::Infected->value,
                    'error' => 'The file was rejected by the malware scan.',
                ], 422),
                MalwareScanVerdict::Unscannable => $this->json([
                    'status' => MalwareScanVerdict::Unscannable->value,
                    'error' => 'The file could not be scanned for malware.',
                ], 422),
                MalwareScanVerdict::Missing => $this->json(['error' => sprintf('File "%s" does not exist in storage.', $key)], 404),
            };

            if ($response !== null) {
                return $response;
            }
        }

        $attachmentId = $this->registrar->register($key, $this->getUserId());

        if ($attachmentId === null) {
            return $this->json(['error' => 'Failed to register attachment.'], 500);
        }

        $attachment = $this->attachment->prepareForJs($attachmentId);

        if ($attachment === null) {
            return $this->json(['error' => 'Failed to prepare attachment data.'], 500);
        }

        return $this->created($attachment);
    }

    /**
     * Whether a key has no empty, "." or ".." segment and no backslash or
     * control character, so that it names the same file wherever WordPress
     * uses it as a path.
     */
    private static function isPlainKey(string $key): bool
    {
        if (preg_match('/[\\\\\x00-\x1F\x7F]/', $key) === 1) {
            return false;
        }

        foreach (explode('/', ltrim($key, '/')) as $segment) {
            if ($segment === '' || $segment === '.' || $segment === '..') {
                return false;
            }
        }

        return true;
    }
}
