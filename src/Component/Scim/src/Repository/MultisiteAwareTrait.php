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

namespace WPPack\Component\Scim\Repository;

trait MultisiteAwareTrait
{
    /**
     * Runs the callback in every site of the network, or once in the current
     * site on a single site (get_sites() only exists on a multisite).
     */
    private function forEachSite(callable $callback): void
    {
        if ($this->blogSwitcher === null || $this->siteRepository === null || !is_multisite()) {
            $callback();

            return;
        }

        // get_sites() returns 100 sites unless told otherwise.
        foreach ($this->siteRepository->findAll(['number' => 0]) as $site) {
            $this->blogSwitcher->runInBlog((int) $site->blog_id, $callback);
        }
    }
}
