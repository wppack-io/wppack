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

namespace WPPack\Component\Storage\Bridge\S3;

/**
 * A browser-based upload form (S3 POST Object with a SigV4-signed policy).
 *
 * The client sends `multipart/form-data` to {@see $url} with every entry of
 * {@see $fields} followed by the file in a field named `file`, which must
 * come last.
 */
final readonly class S3PresignedPost
{
    /**
     * @param array<string, string> $fields
     */
    public function __construct(
        public string $url,
        public array $fields,
    ) {}
}
