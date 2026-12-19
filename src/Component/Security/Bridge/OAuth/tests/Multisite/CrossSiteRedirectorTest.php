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

namespace WPPack\Component\Security\Bridge\OAuth\Tests\Multisite;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use WPPack\Component\HttpFoundation\Request;
use WPPack\Component\Security\Authentication\BrowserBinding;
use WPPack\Component\Security\Bridge\OAuth\Multisite\CrossSiteRedirector;
use WPPack\Component\Security\Bridge\OAuth\OAuthEntryPoint;
use WPPack\Component\Site\BlogContext;
use WPPack\Component\Site\BlogContextInterface;
use WPPack\Component\Site\SiteRepository;
use WPPack\Component\Site\SiteRepositoryInterface;
use WPPack\Component\Transient\SiteTransientManager;

#[CoversClass(CrossSiteRedirector::class)]
final class CrossSiteRedirectorTest extends TestCase
{
    private function multisiteContext(): BlogContextInterface
    {
        return new class implements BlogContextInterface {
            public function getCurrentBlogId(): int
            {
                return 1;
            }

            public function isMultisite(): bool
            {
                return true;
            }

            public function getMainSiteId(): int
            {
                return 1;
            }

            public function isSwitched(): bool
            {
                return false;
            }

            public function isMainSite(): bool
            {
                return true;
            }

            public function isSubdomainInstall(): bool
            {
                return false;
            }
        };
    }

    /**
     * @param array<string, \WP_Site> $sitesByUrl
     * @param list<string> $domains
     */
    private function fixtureSiteRepository(array $sitesByUrl = [], array $domains = []): SiteRepositoryInterface
    {
        return new class ($sitesByUrl, $domains) implements SiteRepositoryInterface {
            /**
             * @param array<string, \WP_Site> $sitesByUrl
             * @param list<string> $domains
             */
            public function __construct(
                private array $sitesByUrl,
                private array $domains,
            ) {}

            public function findAll(array $args = []): array
            {
                return [];
            }

            public function find(int $blogId): ?\WP_Site
            {
                return null;
            }

            public function findByUrl(string $domain, string $path = '/'): ?\WP_Site
            {
                return $this->sitesByUrl[$domain . '|' . $path] ?? null;
            }

            public function findBySlug(string $slug): ?\WP_Site
            {
                return null;
            }

            public function getAllDomains(): array
            {
                return $this->domains;
            }

            public function getMeta(int $blogId, string $key = '', bool $single = false): mixed
            {
                return $single ? '' : [];
            }

            public function addMeta(int $blogId, string $key, mixed $value, bool $unique = false): ?int
            {
                return null;
            }

            public function updateMeta(int $blogId, string $key, mixed $value, mixed $previousValue = ''): int|bool
            {
                return false;
            }

            public function deleteMeta(int $blogId, string $key, mixed $value = ''): bool
            {
                return false;
            }
        };
    }

    #[Test]
    public function needsRedirectReturnsFalseForSameHost(): void
    {
        $redirector = new CrossSiteRedirector(new BlogContext(), new SiteRepository(), new SiteTransientManager());

        self::assertFalse($redirector->needsRedirect(site_url('/some-path')));
    }

    #[Test]
    public function needsRedirectReturnsFalseForInvalidUrl(): void
    {
        $redirector = new CrossSiteRedirector(new BlogContext(), new SiteRepository(), new SiteTransientManager());

        self::assertFalse($redirector->needsRedirect('not-a-url'));
    }

    #[Test]
    public function needsRedirectReturnsTrueForDifferentHost(): void
    {
        $redirector = new CrossSiteRedirector(new BlogContext(), new SiteRepository(), new SiteTransientManager());

        self::assertTrue($redirector->needsRedirect('https://different.example.com/path'));
    }

    #[Test]
    public function redirectThrowsForInvalidTargetUrl(): void
    {
        $redirector = new CrossSiteRedirector(new BlogContext(), new SiteRepository(), new SiteTransientManager());

        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('Invalid target URL');

        $redirector->redirect('not-a-valid-url', 1, '/return', self::binding());
    }

    #[Test]
    public function redirectThrowsForDisallowedHost(): void
    {
        $redirector = new CrossSiteRedirector(new BlogContext(), new SiteRepository(), new SiteTransientManager());

        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('is not allowed');

        $redirector->redirect('https://evil.example.com/path', 1, '/return', self::binding());
    }

    #[Test]
    public function redirectThrowsForLocalDomain(): void
    {
        $redirector = new CrossSiteRedirector(new BlogContext(), new SiteRepository(), new SiteTransientManager());

        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('is not allowed');

        $redirector->redirect('https://evil.local/path', 1, '/return', self::binding());
    }

    #[Test]
    public function redirectThrowsForLocalhostDomain(): void
    {
        $redirector = new CrossSiteRedirector(new BlogContext(), new SiteRepository(), new SiteTransientManager());

        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('is not allowed');

        $redirector->redirect('https://evil.localhost/path', 1, '/return', self::binding());
    }

    #[Test]
    public function localDomainAllowedWhenExplicitlyConfigured(): void
    {
        $redirector = new CrossSiteRedirector(
            new BlogContext(),
            new SiteRepository(),
            new SiteTransientManager(),
            allowedHosts: ['myapp.local'],
            verifyPath: '/oauth/verify',
        );

        $method = new \ReflectionMethod($redirector, 'isHostAllowed');

        self::assertTrue($method->invoke($redirector, 'myapp.local'));
    }

    #[Test]
    public function anHttpsSitePostsOnlyToHttps(): void
    {
        $redirector = new CrossSiteRedirector(new BlogContext(), new SiteRepository(), new SiteTransientManager(), verifyPath: '/oauth/verify');
        $method = new \ReflectionMethod($redirector, 'resolveVerifyUrl');
        $_SERVER['HTTPS'] = 'on';

        try {
            self::assertSame('https://example.com/oauth/verify', $method->invoke($redirector, 'http://example.com/path'));
        } finally {
            unset($_SERVER['HTTPS']);
        }
    }

    #[Test]
    public function aNetworkThatIsNotHttpsPostsToHttp(): void
    {
        $redirector = new CrossSiteRedirector(new BlogContext(), new SiteRepository(), new SiteTransientManager(), verifyPath: '/oauth/verify');
        $method = new \ReflectionMethod($redirector, 'resolveVerifyUrl');
        unset($_SERVER['HTTPS']);

        self::assertSame('http://example.com/oauth/verify', $method->invoke($redirector, 'http://example.com/path'));
        self::assertSame('https://example.com/oauth/verify', $method->invoke($redirector, 'https://example.com/path'));
    }

    #[Test]
    public function resolveVerifyUrlPreservesPort(): void
    {
        $redirector = new CrossSiteRedirector(new BlogContext(), new SiteRepository(), new SiteTransientManager(), verifyPath: '/oauth/verify');

        $method = new \ReflectionMethod($redirector, 'resolveVerifyUrl');

        $result = $method->invoke($redirector, 'https://example.com:8443/path');
        self::assertSame('https://example.com:8443/oauth/verify', $result);
    }

    private const BROWSER = 'abababababababababababababababababababababababababababababababab';

    private static function binding(): string
    {
        return hash('sha256', self::BROWSER);
    }

    /**
     * A request from the browser that started the login.
     */
    private static function browser(string $cookie = self::BROWSER): Request
    {
        return new Request(
            cookies: [OAuthEntryPoint::BINDING_COOKIE_NAME => $cookie],
            server: ['REQUEST_METHOD' => 'POST', 'REQUEST_URI' => '/oauth/verify'],
        );
    }

    private static function storeToken(string $token, int $userId = 42): void
    {
        $timestamp = time();
        set_site_transient(
            '_wppack_oauth_xsite_' . hash('sha256', $token),
            [
                'user_id' => $userId,
                'hmac' => wp_hash($userId . '|' . $timestamp . '|' . self::binding() . '|' . $token),
                'created_at' => $timestamp,
                'browser_binding' => self::binding(),
            ],
            120,
        );
    }

    #[Test]
    public function aTokenIsValidOnlyInTheBrowserThatStartedTheLogin(): void
    {
        $redirector = new CrossSiteRedirector(new BlogContext(), new SiteRepository(), new SiteTransientManager());

        self::storeToken('token-other-browser');
        self::assertNull($redirector->verifyToken('token-other-browser', self::browser(str_repeat('cd', 32))));

        self::storeToken('token-no-cookie');
        self::assertNull($redirector->verifyToken('token-no-cookie', new Request()));
    }

    #[Test]
    public function aRejectedTokenCannotBeRetried(): void
    {
        $redirector = new CrossSiteRedirector(new BlogContext(), new SiteRepository(), new SiteTransientManager());

        self::storeToken('token-retried');

        self::assertNull($redirector->verifyToken('token-retried', new Request()));
        self::assertNull($redirector->verifyToken('token-retried', self::browser()));
    }

    #[Test]
    public function verifyTokenReturnsNullForInvalidToken(): void
    {
        $redirector = new CrossSiteRedirector(new BlogContext(), new SiteRepository(), new SiteTransientManager());

        self::assertNull($redirector->verifyToken('invalid-token', self::browser()));
    }

    #[Test]
    public function verifyTokenSucceedsWithValidToken(): void
    {
        $token = 'test-valid-token-abc123';
        $userId = 42;
        $timestamp = time();
        $payload = $userId . '|' . $timestamp . '|' . self::binding() . '|' . $token;
        $hmac = wp_hash($payload);

        set_site_transient(
            '_wppack_oauth_xsite_' . hash('sha256', $token),
            [
                'user_id' => $userId,
                'hmac' => $hmac,
                'created_at' => $timestamp,
                'browser_binding' => self::binding(),
            ],
            120,
        );

        $redirector = new CrossSiteRedirector(new BlogContext(), new SiteRepository(), new SiteTransientManager());

        self::assertSame($userId, $redirector->verifyToken($token, self::browser()));
    }

    #[Test]
    public function verifyTokenReturnsNullForExpiredToken(): void
    {
        $token = 'test-expired-token-abc123';
        $userId = 42;
        $timestamp = time() - 121;
        $payload = $userId . '|' . $timestamp . '|' . self::binding() . '|' . $token;
        $hmac = wp_hash($payload);

        $key = '_wppack_oauth_xsite_' . hash('sha256', $token);

        set_site_transient(
            $key,
            [
                'user_id' => $userId,
                'hmac' => $hmac,
                'created_at' => $timestamp,
                'browser_binding' => self::binding(),
            ],
            300,
        );

        $redirector = new CrossSiteRedirector(new BlogContext(), new SiteRepository(), new SiteTransientManager());

        self::assertNull($redirector->verifyToken($token, self::browser()));
        self::assertFalse(get_site_transient($key));
    }

    #[Test]
    public function verifyTokenEnforcesOneTimeUse(): void
    {
        $token = 'test-onetime-token-abc123';
        $userId = 42;
        $timestamp = time();
        $payload = $userId . '|' . $timestamp . '|' . self::binding() . '|' . $token;
        $hmac = wp_hash($payload);

        set_site_transient(
            '_wppack_oauth_xsite_' . hash('sha256', $token),
            [
                'user_id' => $userId,
                'hmac' => $hmac,
                'created_at' => $timestamp,
                'browser_binding' => self::binding(),
            ],
            120,
        );

        $redirector = new CrossSiteRedirector(new BlogContext(), new SiteRepository(), new SiteTransientManager());

        self::assertSame($userId, $redirector->verifyToken($token, self::browser()));
        self::assertNull($redirector->verifyToken($token, self::browser()));
    }

    #[Test]
    public function verifyTokenReturnsNullForTamperedHmac(): void
    {
        $token = 'test-tampered-token-abc123';
        $userId = 42;
        $timestamp = time();

        set_site_transient(
            '_wppack_oauth_xsite_' . hash('sha256', $token),
            [
                'user_id' => $userId,
                'hmac' => 'tampered-invalid-hmac-value',
                'created_at' => $timestamp,
                'browser_binding' => self::binding(),
            ],
            120,
        );

        $redirector = new CrossSiteRedirector(new BlogContext(), new SiteRepository(), new SiteTransientManager());

        self::assertNull($redirector->verifyToken($token, self::browser()));
    }

    #[Test]
    public function resolveBlogIdReturnsNullWhenNotMultisite(): void
    {
        if (is_multisite()) {
            self::markTestSkipped('This test requires a non-multisite installation.');
        }

        $redirector = new CrossSiteRedirector(new BlogContext(), new SiteRepository(), new SiteTransientManager());

        self::assertNull($redirector->resolveBlogId('https://sub.example.com'));
    }

    #[Test]
    public function resolveBlogIdReturnsNullForInvalidUrl(): void
    {
        $redirector = new CrossSiteRedirector(new BlogContext(), new SiteRepository(), new SiteTransientManager());

        self::assertNull($redirector->resolveBlogId('not-a-url'));
    }

    #[Test]
    public function buildAutoSubmitFormContainsFormElements(): void
    {
        $redirector = new CrossSiteRedirector(new BlogContext(), new SiteRepository(), new SiteTransientManager());

        $method = new \ReflectionMethod($redirector, 'buildAutoSubmitForm');

        $html = $method->invoke(
            $redirector,
            'https://target.example.com/oauth/verify',
            'test-token-value',
            'https://target.example.com/dashboard',
        );

        self::assertStringContainsString('method="POST"', $html);
        self::assertStringContainsString('action="https://target.example.com/oauth/verify"', $html);
        self::assertStringContainsString('name="_wppack_oauth_token"', $html);
        self::assertStringContainsString('value="test-token-value"', $html);
        self::assertStringContainsString('name="returnTo"', $html);
        self::assertStringContainsString('value="https://target.example.com/dashboard"', $html);
        self::assertStringContainsString('document.getElementById', $html);
    }

    #[Test]
    public function buildAutoSubmitFormEscapesHtmlEntities(): void
    {
        $redirector = new CrossSiteRedirector(new BlogContext(), new SiteRepository(), new SiteTransientManager());

        $method = new \ReflectionMethod($redirector, 'buildAutoSubmitForm');

        $html = $method->invoke(
            $redirector,
            'https://target.example.com/oauth/verify?param=value&other=1',
            'token<script>alert(1)</script>',
            'return"onclick="hack',
        );

        // Injected XSS payloads must be HTML-escaped in attribute values
        self::assertStringContainsString('&lt;script&gt;', $html);
        self::assertStringNotContainsString('token<script>', $html);
        self::assertStringContainsString('&amp;', $html);
        self::assertStringContainsString('&quot;', $html);
    }

    #[Test]
    public function customVerifyPath(): void
    {
        $redirector = new CrossSiteRedirector(new BlogContext(), new SiteRepository(), new SiteTransientManager(), verifyPath: '/custom/verify/path');

        $method = new \ReflectionMethod($redirector, 'resolveVerifyUrl');

        $result = $method->invoke($redirector, 'https://example.com/anything');
        self::assertSame('https://example.com/custom/verify/path', $result);
    }

    #[Test]
    public function verifyTokenReturnsNullForZeroUserId(): void
    {
        $token = 'test-zero-user-token';
        $userId = 0;
        $timestamp = time();
        $payload = $userId . '|' . $timestamp . '|' . self::binding() . '|' . $token;
        $hmac = wp_hash($payload);

        set_site_transient(
            '_wppack_oauth_xsite_' . hash('sha256', $token),
            [
                'user_id' => $userId,
                'hmac' => $hmac,
                'created_at' => $timestamp,
                'browser_binding' => self::binding(),
            ],
            120,
        );

        $redirector = new CrossSiteRedirector(new BlogContext(), new SiteRepository(), new SiteTransientManager());

        self::assertNull($redirector->verifyToken($token, self::browser()));
    }

    #[Test]
    public function needsRedirectReturnsFalseForUrlWithoutHost(): void
    {
        $redirector = new CrossSiteRedirector(new BlogContext(), new SiteRepository(), new SiteTransientManager());

        self::assertFalse($redirector->needsRedirect('/relative/path'));
    }

    #[Test]
    public function verifyTokenReturnsNullForMissingTransientData(): void
    {
        $redirector = new CrossSiteRedirector(new BlogContext(), new SiteRepository(), new SiteTransientManager());

        // Token with no corresponding transient
        self::assertNull($redirector->verifyToken('completely-nonexistent-token', self::browser()));
    }

    #[Test]
    public function verifyTokenReturnsNullForNonArrayTransient(): void
    {
        $token = 'test-non-array-token';
        set_site_transient(
            '_wppack_oauth_xsite_' . hash('sha256', $token),
            'string-value',
            120,
        );

        $redirector = new CrossSiteRedirector(new BlogContext(), new SiteRepository(), new SiteTransientManager());

        self::assertNull($redirector->verifyToken($token, self::browser()));

        // Clean up
        delete_site_transient('_wppack_oauth_xsite_' . hash('sha256', $token));
    }

    #[Test]
    public function resolveBlogIdReturnsBlogIdFromSiteRepositoryOnMultisite(): void
    {
        if (!class_exists(\WP_Site::class)) {
            self::markTestSkipped('WP_Site is not loaded in this runtime.');
        }

        $site = new \WP_Site((object) ['blog_id' => '11']);
        $repo = $this->fixtureSiteRepository(['sub.example.com|/app' => $site]);

        $redirector = new CrossSiteRedirector(
            $this->multisiteContext(),
            $repo,
            new SiteTransientManager(),
        );

        self::assertSame(11, $redirector->resolveBlogId('https://sub.example.com/app'));
    }

    #[Test]
    public function resolveBlogIdReturnsNullWhenSiteRepositoryFindsNothing(): void
    {
        if (!class_exists(\WP_Site::class)) {
            self::markTestSkipped('WP_Site is not loaded in this runtime.');
        }

        $redirector = new CrossSiteRedirector(
            $this->multisiteContext(),
            $this->fixtureSiteRepository(),
            new SiteTransientManager(),
        );

        self::assertNull($redirector->resolveBlogId('https://sub.example.com/unknown'));
    }

    #[Test]
    public function resolveBlogIdReturnsNullForUrlWithoutHostOnMultisite(): void
    {
        $redirector = new CrossSiteRedirector(
            $this->multisiteContext(),
            $this->fixtureSiteRepository(),
            new SiteTransientManager(),
        );

        self::assertNull($redirector->resolveBlogId('/relative/path'));
    }

    #[Test]
    public function isHostAllowedAcceptsNetworkDomainsOnMultisite(): void
    {
        $redirector = new CrossSiteRedirector(
            $this->multisiteContext(),
            $this->fixtureSiteRepository(domains: ['a.example.com', 'b.example.com']),
            new SiteTransientManager(),
        );

        $method = new \ReflectionMethod($redirector, 'isHostAllowed');

        self::assertTrue($method->invoke($redirector, 'a.example.com'));
        self::assertTrue($method->invoke($redirector, 'b.example.com'));
        self::assertFalse($method->invoke($redirector, 'unknown.example.com'));
    }
}
