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

use WPPack\Component\Site\BlogContext;
use WPPack\Component\Site\BlogContextInterface;

/**
 * Where uploads are in the storage.
 *
 * A key is a path as the storage adapter takes it: relative to the adapter's
 * root, which already holds any prefix such as "wp-content/uploads". A stream
 * wrapper path names the bucket before the key ("s3://my-bucket/2024/01/a.jpg"),
 * so the wrapper must be registered with the bucket as its root.
 */
final readonly class StorageLocator
{
    public function __construct(
        private StorageConfiguration $config,
        private BlogContextInterface $blogContext = new BlogContext(),
    ) {}

    /**
     * The stream wrapper path of a key; of the root when the key is empty.
     */
    public function path(string $key = ''): string
    {
        $root = sprintf('%s://%s', $this->config->protocol, $this->config->bucket);
        $key = ltrim($key, '/');

        return $key === '' ? $root : $root . '/' . $key;
    }

    /**
     * The key of a stream wrapper path of this storage, or null for any
     * other path.
     */
    public function key(string $path): ?string
    {
        $root = $this->path();

        if ($path === $root) {
            return '';
        }

        if (!str_starts_with($path, $root . '/')) {
            return null;
        }

        return substr($path, \strlen($root) + 1);
    }

    /**
     * The directory of the current site's uploads: "" on the main site,
     * "sites/{id}" on another site of a network.
     */
    public function siteDirectory(): string
    {
        if (!$this->blogContext->isMultisite()) {
            return '';
        }

        $blogId = $this->blogContext->getCurrentBlogId();

        return $blogId === $this->blogContext->getMainSiteId() ? '' : 'sites/' . $blogId;
    }

    /**
     * The key of a path relative to the current site's uploads directory,
     * such as an attachment's _wp_attached_file.
     */
    public function uploadKey(string $relativePath): string
    {
        $relativePath = ltrim($relativePath, '/');
        $siteDirectory = $this->siteDirectory();

        return $siteDirectory === '' ? $relativePath : $siteDirectory . '/' . $relativePath;
    }
}
