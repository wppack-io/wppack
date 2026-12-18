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

namespace WPPack\Plugin\S3StoragePlugin\PreSignedUrl;

use Psr\Log\LoggerInterface;
use WPPack\Component\HttpFoundation\JsonResponse;
use WPPack\Component\HttpFoundation\Request;
use WPPack\Component\Rest\AbstractRestController;
use WPPack\Component\Rest\Attribute\RestRoute;
use WPPack\Component\Rest\HttpMethod;
use WPPack\Component\Role\Attribute\IsGranted;
use WPPack\Plugin\S3StoragePlugin\MalwareScan\MalwareScanConfigurationException;

#[RestRoute(route: '/s3/presigned-url', methods: HttpMethod::POST, namespace: 'wppack/v1')]
#[IsGranted('upload_files')]
final class PreSignedUrlController extends AbstractRestController
{
    public function __construct(
        private readonly PreSignedUrlGenerator $generator,
        private readonly UploadPolicy $policy,
        private readonly ?LoggerInterface $logger = null,
    ) {}

    public function __invoke(Request $request): JsonResponse
    {
        $payload = $request->getPayload();
        $filename = $payload->getString('filename');
        $contentType = $payload->getString('content_type');
        $contentLength = $payload->getString('content_length');

        if ($filename === '') {
            return $this->json(['error' => 'The "filename" parameter is required.'], 400);
        }

        if ($contentType === '') {
            return $this->json(['error' => 'The "content_type" parameter is required.'], 400);
        }

        if ($contentLength === '' || !ctype_digit($contentLength)) {
            return $this->json(['error' => 'The "content_length" parameter must be a positive integer.'], 400);
        }

        $contentLength = (int) $contentLength;

        if (!$this->policy->isAllowedType($contentType)) {
            return $this->json(['error' => sprintf('Content type "%s" is not allowed.', $contentType)], 400);
        }

        if (!$this->policy->isAllowedSize($contentLength)) {
            return $this->json([
                'error' => sprintf(
                    'Content length %d exceeds the maximum allowed size of %d bytes.',
                    $contentLength,
                    $this->policy->getMaxFileSize(),
                ),
            ], 400);
        }

        try {
            $result = $this->generator->generate($filename, $contentType, $contentLength);
        } catch (MalwareScanConfigurationException $e) {
            // Fails closed: an upload outside the staging prefix would skip the scan.
            $message = sprintf('WPPack Storage: direct uploads are refused because the malware scan is misconfigured: %s', $e->getMessage());

            if ($this->logger !== null) {
                $this->logger->error($message);
            } else {
                error_log($message);
            }

            return $this->json(['error' => 'Uploads are unavailable: the malware scan is misconfigured.'], 503);
        }

        return $this->json([
            'url' => $result->url,
            'key' => $result->key,
            'expires_in' => $result->expiresIn,
            'method' => $result->method,
            'fields' => (object) $result->fields,
        ]);
    }
}
