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

namespace WPPack\Component\Security\Authentication;

use WPPack\Component\HttpFoundation\Request;

/**
 * The path of a request as the site's routes name it: without the directory
 * of a site at https://example.com/blog.
 */
final class SitePath
{
    private function __construct() {}

    public static function of(Request $request): string
    {
        $path = $request->getPathInfo();
        $home = rtrim((string) parse_url(home_url(), \PHP_URL_PATH), '/');

        return $home !== '' && str_starts_with($path, $home . '/') ? substr($path, \strlen($home)) : $path;
    }
}
