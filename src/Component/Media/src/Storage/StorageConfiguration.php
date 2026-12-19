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

namespace WPPack\Component\Media\Storage;

/**
 * The storage that holds the uploads. The adapter's root is the uploads
 * directory: a prefix such as "wp-content/uploads" belongs to the adapter.
 * The stream wrapper for the protocol names the bucket as its root (see
 * StorageLocator).
 */
final readonly class StorageConfiguration
{
    public function __construct(
        public string $protocol,
        public string $bucket,
        public ?string $cdnUrl = null,
    ) {}
}
