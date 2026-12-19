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

namespace WPPack\Component\Media\Storage\Subscriber;

use WPPack\Component\EventDispatcher\Attribute\AsEventListener;
use WPPack\Component\EventDispatcher\WordPressEvent;
use WPPack\Component\Media\Storage\StorageConfiguration;
use WPPack\Component\Media\Storage\StorageLocator;
use WPPack\Component\Media\Storage\UrlResolver;
use WPPack\Component\Site\BlogContext;
use WPPack\Component\Site\BlogContextInterface;

final readonly class UploadDirSubscriber
{
    private StorageLocator $locator;

    public function __construct(
        StorageConfiguration $config,
        private UrlResolver $urlResolver,
        BlogContextInterface $blogContext = new BlogContext(),
    ) {
        $this->locator = new StorageLocator($config, $blogContext);
    }

    /**
     * Rewrite upload directory paths and URLs to use object storage.
     */
    #[AsEventListener(event: 'upload_dir')]
    public function filterUploadDir(WordPressEvent $event): void
    {
        /** @var array<string, string> $dirs */
        $dirs = $event->filterValue;

        // Uploads of another site of a network are under sites/{id}, as
        // WordPress keeps them.
        $siteDirectory = $this->locator->siteDirectory();

        // subdir contains date-based subdirectory (e.g., /2024/01)
        $subdir = $dirs['subdir'] ?? '';

        $dirs['path'] = $this->locator->path($siteDirectory . $subdir);
        $dirs['url'] = $this->url($siteDirectory . $subdir);
        $dirs['basedir'] = $this->locator->path($siteDirectory);
        $dirs['baseurl'] = $this->url($siteDirectory);

        $event->filterValue = $dirs;
    }

    /**
     * The URL of a directory, without a trailing slash.
     */
    private function url(string $key): string
    {
        $url = $this->urlResolver->resolve(ltrim($key, '/'));

        return str_ends_with($url, '/') && !str_ends_with($url, '://') ? substr($url, 0, -1) : $url;
    }
}
