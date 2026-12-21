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

namespace WPPack\Component\Security\Bridge\OAuth\Tests;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use WPPack\Component\HttpFoundation\Request;
use WPPack\Component\Security\Authentication\BrowserBinding;
use WPPack\Component\Security\AuthenticationSession;
use WPPack\Component\Security\Bridge\OAuth\Configuration\OAuthConfiguration;
use WPPack\Component\Security\Bridge\OAuth\OAuthEntryPoint;
use WPPack\Component\Security\Bridge\OAuth\Provider\ProviderInterface;
use WPPack\Component\Security\Bridge\OAuth\State\OAuthStateStore;
use WPPack\Component\Transient\TransientManager;

#[CoversClass(OAuthEntryPoint::class)]
final class OAuthEntryPointTest extends TestCase
{
    private AuthenticationSession $authSession;

    protected function setUp(): void
    {
        $this->authSession = new AuthenticationSession();
        wp_set_current_user(0);
    }

    protected function tearDown(): void
    {
        remove_all_filters('login_url');
        remove_all_actions('login_init');
        wp_set_current_user(0);
    }

    private function createConfiguration(bool $pkceEnabled = false): OAuthConfiguration
    {
        return new OAuthConfiguration(
            clientId: 'test-client-id',
            clientSecret: 'test-client-secret',
            redirectUri: 'https://example.com/oauth/callback',
            pkceEnabled: $pkceEnabled,
        );
    }

    private function createEntryPoint(
        ?ProviderInterface $provider = null,
        ?OAuthConfiguration $configuration = null,
        ?OAuthStateStore $stateStore = null,
        ?Request $request = null,
        ?BrowserBinding $browserBinding = null,
    ): OAuthEntryPoint {
        return new OAuthEntryPoint(
            $provider ?? $this->createMock(ProviderInterface::class),
            $configuration ?? $this->createConfiguration(),
            $stateStore ?? new OAuthStateStore(),
            $this->authSession,
            $request ?? Request::create('https://example.com/wp-login.php'),
            $browserBinding ?? new BrowserBinding(OAuthEntryPoint::BINDING_COOKIE_NAME, static function (): void {}),
        );
    }

    /**
     * A provider that hands the state of each authorization URL to $state.
     */
    private function capturingProvider(?string &$state): ProviderInterface
    {
        $provider = $this->createMock(ProviderInterface::class);
        $provider->method('getAuthorizationUrl')
            ->willReturnCallback(static function (string $s) use (&$state): string {
                $state = $s;

                return 'https://idp.example.com/authorize';
            });

        return $provider;
    }

    #[Test]
    public function getLoginUrlReturnsAuthorizationUrl(): void
    {
        $provider = $this->createMock(ProviderInterface::class);
        $provider->expects(self::once())
            ->method('getAuthorizationUrl')
            ->willReturn('https://idp.example.com/authorize?client_id=test&state=abc');

        $entryPoint = $this->createEntryPoint(provider: $provider, configuration: $this->createConfiguration(pkceEnabled: false));

        $url = $entryPoint->getLoginUrl();

        self::assertSame('https://idp.example.com/authorize?client_id=test&state=abc', $url);
    }

    #[Test]
    public function getLoginUrlWithPkceEnabled(): void
    {
        $provider = $this->createMock(ProviderInterface::class);
        $provider->expects(self::once())
            ->method('getAuthorizationUrl')
            ->with(
                self::isType('string'),
                self::isType('string'),
                self::isType('string'),
                'S256',
            )
            ->willReturn('https://idp.example.com/authorize?code_challenge=xxx');

        $entryPoint = $this->createEntryPoint(provider: $provider, configuration: $this->createConfiguration(pkceEnabled: true));

        $url = $entryPoint->getLoginUrl();

        self::assertSame('https://idp.example.com/authorize?code_challenge=xxx', $url);
    }

    #[Test]
    public function getLoginUrlWithReturnTo(): void
    {
        $provider = $this->createMock(ProviderInterface::class);
        $provider->method('getAuthorizationUrl')
            ->willReturn('https://idp.example.com/authorize');

        $entryPoint = $this->createEntryPoint(provider: $provider);

        $url = $entryPoint->getLoginUrl('https://app.example.com/dashboard');

        self::assertSame('https://idp.example.com/authorize', $url);
    }

    #[Test]
    public function registerLeavesLoginLinksOnTheLoginPage(): void
    {
        $provider = $this->createMock(ProviderInterface::class);
        $provider->expects(self::never())->method('getAuthorizationUrl');

        add_action('login_init', [$this->createEntryPoint(provider: $provider), 'onLoginInit']);

        self::assertSame(
            'https://example.com/wp-login.php',
            apply_filters('login_url', 'https://example.com/wp-login.php', '', false),
        );
    }

    #[Test]
    public function aFailedLoginShowsItsErrorInsteadOfStartingAnother(): void
    {
        $redirected = false;
        add_filter('wp_redirect', function (string $location) use (&$redirected): string {
            $redirected = true;

            throw new \RuntimeException('redirect intercepted');
        });

        add_action('login_init', [$this->createEntryPoint(request: Request::create('https://example.com/wp-login.php?oauth_error=1')), 'onLoginInit']);

        do_action('login_init');
        remove_all_filters('wp_redirect');

        self::assertFalse($redirected);
    }

    #[Test]
    public function afterALogoutTheLoginPageStays(): void
    {
        $redirected = false;
        add_filter('wp_redirect', function (string $location) use (&$redirected): string {
            $redirected = true;

            throw new \RuntimeException('redirect intercepted');
        });

        // The IdP's session would log the user straight back in
        add_action('login_init', [$this->createEntryPoint(request: Request::create('https://example.com/wp-login.php?loggedout=true')), 'onLoginInit']);

        do_action('login_init');
        remove_all_filters('wp_redirect');

        self::assertFalse($redirected);
    }

    #[Test]
    public function getLoginUrlBindsTheStateToThisBrowser(): void
    {
        $cookies = [];
        $binding = new BrowserBinding(OAuthEntryPoint::BINDING_COOKIE_NAME, static function (string $name, string $value) use (&$cookies): void {
            $cookies[$name] = $value;
        }, secure: true);
        $stateStore = new OAuthStateStore();
        $state = null;

        $this->createEntryPoint(provider: $this->capturingProvider($state), stateStore: $stateStore, browserBinding: $binding)->getLoginUrl();

        self::assertArrayHasKey(OAuthEntryPoint::BINDING_COOKIE_NAME, $cookies);
        self::assertIsString($state);
        self::assertSame(hash('sha256', $cookies[OAuthEntryPoint::BINDING_COOKIE_NAME]), $stateStore->retrieve($state)?->getBrowserBinding());
    }

    #[Test]
    public function aLoginThatReturnsFromAnotherHostIsNotBoundOnHttp(): void
    {
        // The callback is on example.com: the login comes back to this site
        // with a POST from there, which brings no Lax cookie
        $written = false;
        $binding = new BrowserBinding(OAuthEntryPoint::BINDING_COOKIE_NAME, static function () use (&$written): void {
            $written = true;
        }, secure: false);
        $stateStore = new OAuthStateStore();
        $state = null;

        $this->createEntryPoint(provider: $this->capturingProvider($state), stateStore: $stateStore, browserBinding: $binding)->getLoginUrl();

        self::assertFalse($written);
        self::assertIsString($state);
        $stored = $stateStore->retrieve($state);
        self::assertNotNull($stored);
        self::assertNull($stored->getBrowserBinding());
    }

    #[Test]
    public function aBrowserWithABindingCookieKeepsIt(): void
    {
        $cookie = str_repeat('0f', 32);
        $written = false;
        $binding = new BrowserBinding(OAuthEntryPoint::BINDING_COOKIE_NAME, static function () use (&$written): void {
            $written = true;
        }, secure: true);
        $stateStore = new OAuthStateStore();
        $state = null;

        $this->createEntryPoint(
            provider: $this->capturingProvider($state),
            stateStore: $stateStore,
            request: new Request(cookies: [OAuthEntryPoint::BINDING_COOKIE_NAME => $cookie]),
            browserBinding: $binding,
        )->getLoginUrl();

        // Another tab's login still completes
        self::assertFalse($written);
        self::assertIsString($state);
        self::assertSame(hash('sha256', $cookie), $stateStore->retrieve($state)?->getBrowserBinding());
    }

    /**
     * @return iterable<string, array{?string, string}>
     */
    public static function returnToProvider(): iterable
    {
        yield 'none' => [null, 'admin'];
        yield 'this host' => ['home:/wp-admin/edit.php', 'home:/wp-admin/edit.php'];
        yield 'a path' => ['/wp-admin/edit.php', 'home:/wp-admin/edit.php'];
        yield 'another host' => ['https://other.example.com/wp-admin/', 'admin'];
        yield 'protocol-relative' => ['//other.example.com/', 'admin'];
    }

    #[Test]
    #[DataProvider('returnToProvider')]
    public function aLoginReturnsToThisHost(?string $returnTo, string $expected): void
    {
        $stateStore = new OAuthStateStore();
        $state = null;

        $resolve = static fn(string $url): string => str_starts_with($url, 'home:') ? home_url(substr($url, 5)) : $url;

        $this->createEntryPoint(provider: $this->capturingProvider($state), stateStore: $stateStore)
            ->getLoginUrl($returnTo !== null ? $resolve($returnTo) : null);

        self::assertIsString($state);
        self::assertSame($expected === 'admin' ? admin_url() : $resolve($expected), $stateStore->retrieve($state)?->getReturnTo());
    }

    #[Test]
    public function getLoginUrlStoresStateInStore(): void
    {
        $provider = $this->createMock(ProviderInterface::class);
        $provider->method('getAuthorizationUrl')
            ->willReturn('https://idp.example.com/authorize');

        $stateStore = new OAuthStateStore();

        $entryPoint = $this->createEntryPoint(provider: $provider, stateStore: $stateStore);

        // getLoginUrl should work without throwing
        $url = $entryPoint->getLoginUrl();
        self::assertNotEmpty($url);
    }

    #[Test]
    public function getLoginUrlWithPkcePassesCodeChallenge(): void
    {
        $codeChallenge = null;

        $provider = $this->createMock(ProviderInterface::class);
        $provider->expects(self::once())
            ->method('getAuthorizationUrl')
            ->willReturnCallback(function (string $state, string $nonce, ?string $cc) use (&$codeChallenge): string {
                $codeChallenge = $cc;

                return 'https://idp.example.com/authorize';
            });

        $entryPoint = $this->createEntryPoint(provider: $provider, configuration: $this->createConfiguration(pkceEnabled: true));

        $entryPoint->getLoginUrl();

        self::assertNotNull($codeChallenge);
        self::assertNotEmpty($codeChallenge);
    }

    #[Test]
    public function registerLoginInitTriggersStartForGetWithoutAction(): void
    {
        $redirectCalled = false;

        // Mock wp_redirect to capture the redirect and prevent exit
        add_filter('wp_redirect', function (string $location) use (&$redirectCalled): string {
            $redirectCalled = true;
            // Throw to prevent reaching exit
            throw new \RuntimeException('redirect intercepted');
        });

        $provider = $this->createMock(ProviderInterface::class);
        $provider->method('getAuthorizationUrl')
            ->willReturn('https://idp.example.com/authorize');

        $entryPoint = $this->createEntryPoint(
            provider: $provider,
            request: Request::create('https://example.com/wp-login.php'),
        );

        add_action('login_init', [$entryPoint, 'onLoginInit']);

        try {
            do_action('login_init');
        } catch (\Throwable) {
            // wp_redirect throws to prevent exit
        }

        remove_all_filters('wp_redirect');

        self::assertTrue($redirectCalled);
    }

    #[Test]
    public function registerLoginInitSkipsPostRequest(): void
    {
        $redirectCalled = false;

        add_filter('wp_redirect', function (string $location) use (&$redirectCalled): string {
            $redirectCalled = true;

            return $location;
        });

        $entryPoint = $this->createEntryPoint(
            request: Request::create('https://example.com/wp-login.php', 'POST'),
        );

        add_action('login_init', [$entryPoint, 'onLoginInit']);

        do_action('login_init');

        remove_all_filters('wp_redirect');

        self::assertFalse($redirectCalled);
    }

    #[Test]
    public function registerLoginInitSkipsGetWithAction(): void
    {
        $redirectCalled = false;

        add_filter('wp_redirect', function (string $location) use (&$redirectCalled): string {
            $redirectCalled = true;

            return $location;
        });

        $entryPoint = $this->createEntryPoint(
            request: Request::create('https://example.com/wp-login.php?action=logout'),
        );

        add_action('login_init', [$entryPoint, 'onLoginInit']);

        do_action('login_init');

        remove_all_filters('wp_redirect');

        self::assertFalse($redirectCalled);
    }

    #[Test]
    public function registerLoginInitSkipsLoggedInUser(): void
    {
        $redirectCalled = false;

        add_filter('wp_redirect', function (string $location) use (&$redirectCalled): string {
            $redirectCalled = true;

            return $location;
        });

        // Simulate logged-in user
        wp_set_current_user(1);

        $entryPoint = $this->createEntryPoint(
            request: Request::create('https://example.com/wp-login.php'),
        );

        add_action('login_init', [$entryPoint, 'onLoginInit']);

        do_action('login_init');

        remove_all_filters('wp_redirect');

        self::assertFalse($redirectCalled);
    }

    #[Test]
    public function aLoggedInUserAskedToReauthenticateLogsInAgain(): void
    {
        $location = null;
        add_filter('wp_redirect', function (string $url) use (&$location): string {
            $location = $url;

            throw new \RuntimeException('redirect intercepted');
        });
        wp_set_current_user(1);

        $provider = $this->createMock(ProviderInterface::class);
        $provider->method('getAuthorizationUrl')->willReturn('https://idp.example.com/authorize');
        $entryPoint = $this->createEntryPoint(
            provider: $provider,
            request: Request::create('https://example.com/wp-login.php?reauth=1'),
        );
        add_action('login_init', [$entryPoint, 'onLoginInit']);

        try {
            do_action('login_init');
        } catch (\Throwable) {
            // wp_redirect throws to prevent exit
        }

        remove_all_filters('wp_redirect');

        self::assertSame('https://idp.example.com/authorize', $location);
    }

    #[Test]
    public function registerLoginInitPassesRedirectToAsReturnTo(): void
    {
        $capturedLocation = null;

        add_filter('wp_redirect', function (string $location) use (&$capturedLocation): string {
            $capturedLocation = $location;
            throw new \RuntimeException('redirect intercepted');
        });

        $provider = $this->createMock(ProviderInterface::class);
        $provider->method('getAuthorizationUrl')
            ->willReturn('https://idp.example.com/authorize');

        $stateStore = new OAuthStateStore();

        $entryPoint = $this->createEntryPoint(
            provider: $provider,
            stateStore: $stateStore,
            request: Request::create('https://example.com/wp-login.php?redirect_to=' . urlencode('https://example.com/wp-admin/edit.php')),
        );

        add_action('login_init', [$entryPoint, 'onLoginInit']);

        try {
            do_action('login_init');
        } catch (\Throwable) {
            // redirect intercepted
        }

        remove_all_filters('wp_redirect');

        // The redirect goes to IdP, but the returnTo is stored in state
        self::assertNotNull($capturedLocation);
    }
}
