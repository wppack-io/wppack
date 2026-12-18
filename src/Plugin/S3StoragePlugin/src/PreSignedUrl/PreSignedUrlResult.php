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

final readonly class PreSignedUrlResult
{
    /**
     * @param 'PUT'|'POST'          $method PUT: send the file as the body to $url; POST: send
     *                                      multipart/form-data with $fields, then the file as "file"
     * @param array<string, string> $fields form fields of a POST upload
     */
    public function __construct(
        public string $url,
        public string $key,
        public int $expiresIn,
        public string $method = 'PUT',
        public array $fields = [],
    ) {}
}
