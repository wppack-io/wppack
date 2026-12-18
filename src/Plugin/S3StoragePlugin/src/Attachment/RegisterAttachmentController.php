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
        private readonly ?LoggerInterface $logger = null,
    ) {}

    public function __invoke(Request $request): JsonResponse
    {
        $payload = $request->getPayload();
        $key = ltrim($payload->getString('key'), '/');

        if ($key === '') {
            return $this->json(['error' => 'The "key" parameter is required.'], 400);
        }

        if (!MalwareScanGuard::isPlainKey($key)) {
            return $this->json(['error' => 'The "key" parameter is not a valid object key.'], 400);
        }

        if ($this->registrar->isResizedImage($key)) {
            return $this->json(['error' => 'Resized images cannot be registered as attachments.'], 400);
        }

        if ($this->guard !== null && $this->guard->isEnabled()) {
            $error = $this->guard->configurationError();

            if ($error !== null) {
                $this->logError($error);

                return $this->json(['error' => 'Uploads are unavailable: the malware scan is misconfigured.'], 503);
            }

            // A direct upload: it is moved into the uploads path once it is
            // scanned clean, and registered there.
            if ($this->guard->isStagedKey($key)) {
                try {
                    $finalKey = $this->guard->finalKeyFor($key);
                } catch (\InvalidArgumentException) {
                    return $this->json(['error' => 'The "key" parameter is not a staged upload.'], 400);
                }

                return $this->respond($this->guard->promote($key), $key) ?? $this->registerKey($finalKey);
            }
        }

        // Otherwise the key is relative to the uploads path, to which the
        // storage adapter adds it.
        if (!$this->adapter->fileExists($key)) {
            return $this->json(['error' => sprintf('File "%s" does not exist in storage.', $key)], 404);
        }

        if ($this->guard !== null) {
            $response = $this->respond($this->guard->inspect($key), $key);

            if ($response !== null) {
                return $response;
            }
        }

        return $this->registerKey($key);
    }

    /**
     * The response to a verdict that does not allow registering; null when
     * it does.
     */
    private function respond(MalwareScanVerdict $verdict, string $key): ?JsonResponse
    {
        return match ($verdict) {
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
    }

    private function registerKey(string $key): JsonResponse
    {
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

    private function logError(string $error): void
    {
        $message = sprintf('WPPack Storage: direct uploads are refused because the malware scan is misconfigured: %s', $error);

        if ($this->logger !== null) {
            $this->logger->error($message);

            return;
        }

        error_log($message);
    }
}
