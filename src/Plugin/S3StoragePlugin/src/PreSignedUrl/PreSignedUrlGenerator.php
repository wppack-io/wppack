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

use WPPack\Component\Media\Storage\StorageLocator;
use WPPack\Component\Storage\Adapter\StorageAdapterInterface;
use WPPack\Component\Storage\Bridge\S3\S3StorageAdapter;

final readonly class PreSignedUrlGenerator
{
    public function __construct(
        private StorageAdapterInterface $storage,
        private ?StorageLocator $locator = null,
    ) {}

    public function generate(
        string $filename,
        string $contentType,
        int $contentLength,
        int $expiresIn = 3600,
    ): PreSignedUrlResult {
        $path = $this->buildPath($filename);

        $expiration = new \DateTimeImmutable(sprintf('+%d seconds', $expiresIn));

        // S3 checks a POST policy on upload: key, Content-Type and size. A
        // pre-signed PUT URL signs only the host, so it is the fallback for
        // other storages.
        if ($this->storage instanceof S3StorageAdapter) {
            $form = $this->storage->temporaryUploadForm($path, $expiration, [
                'Content-Type' => $contentType,
                'content-length-range' => [$contentLength, $contentLength],
            ]);

            return new PreSignedUrlResult(
                url: $form->url,
                key: $path,
                expiresIn: $expiresIn,
                method: 'POST',
                fields: $form->fields,
            );
        }

        $url = $this->storage->temporaryUploadUrl($path, $expiration, [
            'Content-Type' => $contentType,
            'Content-Length' => $contentLength,
        ]);

        return new PreSignedUrlResult(
            url: $url,
            key: $path,
            expiresIn: $expiresIn,
        );
    }

    private function buildPath(string $filename): string
    {
        $filename = basename($filename);
        $datePath = gmdate('Y/m');
        $uniqueId = bin2hex(random_bytes(8));
        $sanitizedFilename = $this->sanitizeFilename($filename);

        $path = sprintf('%s/%s-%s', $datePath, $uniqueId, $sanitizedFilename);

        // In the current site's uploads, as WordPress puts an upload:
        // sites/{id}/ on another site of a network.
        return $this->locator?->uploadKey($path) ?? $path;
    }

    private function sanitizeFilename(string $filename): string
    {
        return sanitize_file_name($filename);
    }
}
