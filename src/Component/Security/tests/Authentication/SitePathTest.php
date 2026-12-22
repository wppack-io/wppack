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

namespace WPPack\Component\Security\Tests\Authentication;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;
use WPPack\Component\HttpFoundation\Request;
use WPPack\Component\Security\Authentication\SitePath;

#[CoversClass(SitePath::class)]
final class SitePathTest extends TestCase
{
    #[Test]
    #[TestWith(['https://example.com', '/saml/acs?x=1', '/saml/acs'])]
    #[TestWith(['https://example.com/blog', '/blog/saml/acs', '/saml/acs'])]
    #[TestWith(['https://example.com/blog/', '/blog/saml/acs', '/saml/acs'])]
    #[TestWith(['https://example.com/blog', '/blogger/saml/acs', '/blogger/saml/acs'])]
    public function leavesOutTheDirectoryOfTheSite(string $home, string $uri, string $expected): void
    {
        $filter = static fn(): string => $home;
        add_filter('home_url', $filter);

        try {
            self::assertSame($expected, SitePath::of(new Request(server: ['REQUEST_URI' => $uri])));
        } finally {
            remove_filter('home_url', $filter);
        }
    }
}
