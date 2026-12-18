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

use WPPack\Component\Storage\Adapter\StorageAdapterInterface;
use WPPack\Component\Storage\Bridge\S3\S3StorageAdapter;
use WPPack\Plugin\S3StoragePlugin\MalwareScan\MalwareScanConfigurationException;
use WPPack\Plugin\S3StoragePlugin\MalwareScan\MalwareScanGuard;

final readonly class PreSignedUrlGenerator
{
    public function __construct(
        private StorageAdapterInterface $storage,
        private ?MalwareScanGuard $guard = null,
    ) {}

    /**
     * @throws MalwareScanConfigurationException if the malware scan is on but cannot keep the upload out of the
     *                                           uploads path until it is scanned
     */
    public function generate(
        string $filename,
        string $contentType,
        int $contentLength,
        int $expiresIn = 3600,
    ): PreSignedUrlResult {
        $path = $this->buildPath($filename);

        $expiration = new \DateTimeImmutable(sprintf('+%d seconds', $expiresIn));

        // With the malware scan on, the file goes under the staging prefix,
        // outside the uploads path; it is moved to its final key once it is
        // scanned clean. The key returned is then the full staged key.
        if ($this->guard !== null && $this->guard->isEnabled()) {
            if (!$this->storage instanceof S3StorageAdapter) {
                throw new MalwareScanConfigurationException('The malware scan needs the S3 storage, whose upload form pins the key.');
            }

            $key = $this->guard->stagedKeyFor($path);
            $form = $this->storage->withPrefix('')->temporaryUploadForm($key, $expiration, [
                'Content-Type' => $contentType,
                'content-length-range' => [$contentLength, $contentLength],
            ]);

            return new PreSignedUrlResult(
                url: $form->url,
                key: $key,
                expiresIn: $expiresIn,
                method: 'POST',
                fields: $form->fields,
            );
        }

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

        return sprintf('%s/%s-%s', $datePath, $uniqueId, $sanitizedFilename);
    }

    private function sanitizeFilename(string $filename): string
    {
        return sanitize_file_name($filename);
    }
}
