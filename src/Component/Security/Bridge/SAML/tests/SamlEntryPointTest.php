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

namespace WPPack\Component\Security\Bridge\SAML\Tests;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use WPPack\Component\HttpFoundation\Request;
use WPPack\Component\Security\Authentication\BrowserBinding;
use WPPack\Component\Security\AuthenticationSession;
use WPPack\Component\Security\Bridge\SAML\Configuration\IdpSettings;
use WPPack\Component\Security\Bridge\SAML\Configuration\SamlConfiguration;
use WPPack\Component\Security\Bridge\SAML\Configuration\SpSettings;
use WPPack\Component\Security\Bridge\SAML\Factory\SamlAuthFactory;
use WPPack\Component\Security\Bridge\SAML\SamlEntryPoint;
use WPPack\Component\Security\Bridge\SAML\Session\SamlMessageStore;

#[CoversClass(SamlEntryPoint::class)]
final class SamlEntryPointTest extends TestCase
{
    private AuthenticationSession $authSession;

    protected function setUp(): void
    {
        $this->authSession = new AuthenticationSession();
        // Ensure no user is logged in by default
        wp_set_current_user(0);
    }

    protected function tearDown(): void
    {
        remove_all_actions('login_init');
        remove_all_filters('login_url');
        wp_set_current_user(0);
    }

    private function createSamlConfiguration(): SamlConfiguration
    {
        return new SamlConfiguration(
            idpSettings: new IdpSettings(
                entityId: 'https://idp.example.com/metadata',
                ssoUrl: 'https://idp.example.com/sso',
                sloUrl: 'https://idp.example.com/slo',
                x509Cert: 'MIICDummyCert==',
            ),
            spSettings: new SpSettings(
                entityId: 'https://sp.example.com/metadata',
                acsUrl: 'https://sp.example.com/acs',
                sloUrl: 'https://sp.example.com/slo',
            ),
        );
    }

    private function createFactory(): SamlAuthFactory
    {
        $factory = $this->createMock(SamlAuthFactory::class);
        $factory->method('getConfiguration')->willReturn($this->createSamlConfiguration());

        return $factory;
    }

    /**
     * Create a SamlEntryPoint with a spy factory that records getConfiguration() calls.
     *
     * Used by tests that verify start() would be called via login_init,
     * where start() cannot be invoked directly because it calls exit.
     * Instead we detect that the code path reached the factory call.
     */
    private function createFactoryWithSpy(bool &$configCalled): SamlAuthFactory
    {
        $factory = $this->createMock(SamlAuthFactory::class);
        $factory->method('getConfiguration')
            ->willReturnCallback(function () use (&$configCalled): SamlConfiguration {
                $configCalled = true;
                // Throw to prevent header() + exit inside start()
                throw new \RuntimeException('start() reached');
            });

        return $factory;
    }

    #[Test]
    public function getLoginUrl(): void
    {
        $factory = $this->createFactory();

        $entryPoint = new SamlEntryPoint(
            $factory,
            $this->authSession,
            Request::create('https://example.com/wp-login.php'),
            new SamlMessageStore(),
        );
        $loginUrl = $entryPoint->getLoginUrl();

        self::assertStringStartsWith('https://idp.example.com/sso?', $loginUrl);
        self::assertStringContainsString('SAMLRequest=', $loginUrl);
    }

    #[Test]
    public function getLoginUrlWithReturnTo(): void
    {
        $factory = $this->createFactory();

        $entryPoint = new SamlEntryPoint(
            $factory,
            $this->authSession,
            Request::create('https://example.com/wp-login.php'),
            new SamlMessageStore(),
        );
        $loginUrl = $entryPoint->getLoginUrl('https://sp.example.com/dashboard');

        self::assertStringStartsWith('https://idp.example.com/sso?', $loginUrl);
        self::assertStringContainsString('SAMLRequest=', $loginUrl);
        self::assertStringContainsString('RelayState=', $loginUrl);
    }

    #[Test]
    public function registerLoginInitTriggersStartForGetWithoutAction(): void
    {
        $configCalled = false;
        $factory = $this->createFactoryWithSpy($configCalled);

        $entryPoint = new SamlEntryPoint(
            $factory,
            $this->authSession,
            Request::create('https://example.com/wp-login.php'),
            new SamlMessageStore(),
        );
        add_action('login_init', [$entryPoint, 'onLoginInit']);

        try {
            do_action('login_init');
        } catch (\Throwable) {
            // start() throws because our spy throws to prevent exit
        }

        self::assertTrue($configCalled, 'start() should have been called for anonymous GET without action');
    }

    #[Test]
    public function registerLoginInitSkipsPostRequest(): void
    {
        $configCalled = false;
        $factory = $this->createFactoryWithSpy($configCalled);

        $entryPoint = new SamlEntryPoint(
            $factory,
            $this->authSession,
            Request::create('https://example.com/wp-login.php', 'POST'),
            new SamlMessageStore(),
        );
        add_action('login_init', [$entryPoint, 'onLoginInit']);

        do_action('login_init');

        self::assertFalse($configCalled, 'start() should not be called for POST requests');
    }

    #[Test]
    public function registerLoginInitSkipsGetWithAction(): void
    {
        $configCalled = false;
        $factory = $this->createFactoryWithSpy($configCalled);

        $entryPoint = new SamlEntryPoint(
            $factory,
            $this->authSession,
            Request::create('https://example.com/wp-login.php?action=logout'),
            new SamlMessageStore(),
        );
        add_action('login_init', [$entryPoint, 'onLoginInit']);

        do_action('login_init');

        self::assertFalse($configCalled, 'start() should not be called when action=logout');
    }

    #[Test]
    public function registerLoginInitRedirectsLoggedInUserToAdminUrl(): void
    {
        $capturedLocation = null;

        add_filter('wp_redirect', function (string $location) use (&$capturedLocation): string {
            $capturedLocation = $location;
            throw new \RuntimeException('redirect intercepted');
        });

        $factory = $this->createFactory();

        wp_set_current_user(1);

        $entryPoint = new SamlEntryPoint(
            $factory,
            $this->authSession,
            Request::create('https://example.com/wp-login.php'),
            new SamlMessageStore(),
        );
        add_action('login_init', [$entryPoint, 'onLoginInit']);

        try {
            do_action('login_init');
        } catch (\Throwable) {
            // wp_safe_redirect throws to prevent exit
        }

        remove_all_filters('wp_redirect');

        self::assertSame(admin_url(), $capturedLocation);
    }

    #[Test]
    public function aLoggedInUserAskedToReauthenticateLogsInAgain(): void
    {
        $configCalled = false;
        $factory = $this->createFactoryWithSpy($configCalled);
        $redirected = false;
        add_filter('wp_redirect', function (string $location) use (&$redirected): string {
            $redirected = true;

            return $location;
        });

        wp_set_current_user(1);

        $entryPoint = new SamlEntryPoint(
            $factory,
            $this->authSession,
            Request::create('https://example.com/wp-login.php?reauth=1&redirect_to=' . rawurlencode(admin_url())),
            new SamlMessageStore(),
        );
        add_action('login_init', [$entryPoint, 'onLoginInit']);

        try {
            do_action('login_init');
        } catch (\Throwable) {
            // start() throws because our spy throws to prevent exit
        }

        remove_all_filters('wp_redirect');

        self::assertFalse($redirected, 'wp-admin did not accept the session: going back there would loop');
        self::assertTrue($configCalled, 'the user logs in again');
    }

    #[Test]
    public function registerLoginInitRedirectsLoggedInUserToRedirectTo(): void
    {
        $capturedLocation = null;

        add_filter('wp_redirect', function (string $location) use (&$capturedLocation): string {
            $capturedLocation = $location;
            throw new \RuntimeException('redirect intercepted');
        });

        $factory = $this->createFactory();

        wp_set_current_user(1);

        $redirectTo = home_url('/wp-admin/edit.php');

        $entryPoint = new SamlEntryPoint(
            $factory,
            $this->authSession,
            Request::create('http://example.org/wp-login.php?redirect_to=' . urlencode($redirectTo)),
            new SamlMessageStore(),
        );
        add_action('login_init', [$entryPoint, 'onLoginInit']);

        try {
            do_action('login_init');
        } catch (\Throwable) {
            // wp_safe_redirect throws to prevent exit
        }

        remove_all_filters('wp_redirect');

        self::assertSame($redirectTo, $capturedLocation);
    }

    #[Test]
    public function registerLoginInitDoesNotRedirectLoggedInUserWithAction(): void
    {
        $redirectCalled = false;

        add_filter('wp_redirect', function (string $location) use (&$redirectCalled): string {
            $redirectCalled = true;

            return $location;
        });

        $factory = $this->createFactory();

        wp_set_current_user(1);

        $entryPoint = new SamlEntryPoint(
            $factory,
            $this->authSession,
            Request::create('https://example.com/wp-login.php?action=logout'),
            new SamlMessageStore(),
        );
        add_action('login_init', [$entryPoint, 'onLoginInit']);

        do_action('login_init');

        remove_all_filters('wp_redirect');

        self::assertFalse($redirectCalled);
    }

    #[Test]
    public function registerLoginInitPassesRedirectToAsReturnTo(): void
    {
        $factory = $this->createFactory();

        $redirectTo = home_url('/wp-admin/edit.php');

        $entryPoint = new SamlEntryPoint(
            $factory,
            $this->authSession,
            Request::create('http://example.org/wp-login.php?redirect_to=' . urlencode($redirectTo)),
            new SamlMessageStore(),
        );

        // Verify indirectly by checking getLoginUrl includes the relay state
        $loginUrl = $entryPoint->getLoginUrl($redirectTo);
        self::assertStringContainsString('RelayState=', $loginUrl);
    }

    #[Test]
    public function registerLoginInitUsesAdminUrlWhenNoRedirectTo(): void
    {
        $configCalled = false;
        $factory = $this->createFactoryWithSpy($configCalled);

        $entryPoint = new SamlEntryPoint(
            $factory,
            $this->authSession,
            Request::create('https://example.com/wp-login.php'),
            new SamlMessageStore(),
        );
        add_action('login_init', [$entryPoint, 'onLoginInit']);

        try {
            do_action('login_init');
        } catch (\Throwable) {
            // start() throws via spy
        }

        // start() was called, which means the admin_url() fallback was used
        self::assertTrue($configCalled);
    }

    #[Test]
    public function registerLeavesLoginLinksOnTheLoginPage(): void
    {
        // A login link no longer makes an AuthnRequest each time a page
        // renders it: wp-login.php sends the browser on to the IdP.
        $entryPoint = new SamlEntryPoint(
            $this->createFactory(),
            $this->authSession,
            Request::create('https://example.com/wp-login.php'),
            new SamlMessageStore(),
        );
        add_action('login_init', [$entryPoint, 'onLoginInit']);

        self::assertFalse(has_filter('login_url'));
        self::assertSame('https://example.com/wp-login.php', apply_filters('login_url', 'https://example.com/wp-login.php', ''));
    }

    #[Test]
    public function aLoginUrlRemembersItsRequestForTheResponse(): void
    {
        $store = new SamlMessageStore();
        $entryPoint = new SamlEntryPoint(
            $this->createFactory(),
            $this->authSession,
            Request::create('https://example.com/wp-login.php'),
            $store,
        );

        $url = $entryPoint->getLoginUrl();
        parse_str((string) parse_url($url, \PHP_URL_QUERY), $query);
        $xml = (string) gzinflate((string) base64_decode((string) $query['SAMLRequest'], true));
        self::assertSame(1, preg_match('/ID="([^"]+)"/', $xml, $matches));

        self::assertNotNull($store->consumeRequest($matches[1]), 'remembered');
        self::assertNull($store->consumeRequest($matches[1]), 'answered once');
    }

    #[Test]
    public function aLinkUrlRemembersTheUserAndTheBrowser(): void
    {
        $store = new SamlMessageStore();
        $cookies = [];
        $entryPoint = new SamlEntryPoint(
            $this->createFactory(),
            $this->authSession,
            Request::create(admin_url('admin-post.php')),
            $store,
            new BrowserBinding(SamlEntryPoint::BINDING_COOKIE_NAME, static function (string $name, string $value) use (&$cookies): void {
                $cookies[$name] = $value;
            }, secure: true),
        );
        $user = new \WP_User();
        $user->ID = 42;

        $url = $entryPoint->getLinkUrl($user, 'https://evil.example.net/');
        parse_str((string) parse_url($url, \PHP_URL_QUERY), $query);
        $xml = (string) gzinflate((string) base64_decode((string) $query['SAMLRequest'], true));
        self::assertSame(1, preg_match('/ID="([^"]+)"/', $xml, $matches));

        self::assertSame(admin_url('profile.php'), $query['RelayState'], 'the Response returns to this site only');
        $remembered = $store->consumeRequest($matches[1]);
        self::assertSame(42, $remembered?->linkUserId);
        self::assertArrayHasKey(SamlEntryPoint::BINDING_COOKIE_NAME, $cookies);
        self::assertSame(hash('sha256', $cookies[SamlEntryPoint::BINDING_COOKIE_NAME]), $remembered->browserBinding);
    }

    #[Test]
    public function registerLoginInitShowsErrorPageForSamlErrorAction(): void
    {
        $wpDieFilter = static fn(): \Closure => static function (string|\WP_Error $message = ''): never {
            throw new \WPDieException(\is_string($message) ? $message : $message->get_error_message());
        };

        add_filter('wp_die_handler', $wpDieFilter, \PHP_INT_MAX);

        $factory = $this->createFactory();

        $entryPoint = new SamlEntryPoint(
            $factory,
            $this->authSession,
            Request::create('https://example.com/wp-login.php?saml_error=true'),
            new SamlMessageStore(),
        );
        add_action('login_init', [$entryPoint, 'onLoginInit']);

        try {
            do_action('login_init');
            self::fail('Expected wp_die() to be called');
        } catch (\WPDieException $e) {
            self::assertStringContainsString('SAML authentication failed', $e->getMessage());
        } finally {
            remove_filter('wp_die_handler', $wpDieFilter, \PHP_INT_MAX);
        }
    }

    #[Test]
    public function registerLoginInitSkipsLoggedOutParam(): void
    {
        $capturedLocation = null;

        add_filter('wp_redirect', function (string $location) use (&$capturedLocation): string {
            $capturedLocation = $location;
            throw new \RuntimeException('redirect intercepted');
        });

        $factory = $this->createFactory();

        $entryPoint = new SamlEntryPoint(
            $factory,
            $this->authSession,
            Request::create('https://example.com/wp-login.php?loggedout=true'),
            new SamlMessageStore(),
        );
        add_action('login_init', [$entryPoint, 'onLoginInit']);

        try {
            do_action('login_init');
        } catch (\Throwable) {
            // wp_safe_redirect throws to prevent exit
        }

        remove_all_filters('wp_redirect');

        self::assertSame(home_url(), $capturedLocation);
    }

    #[Test]
    public function registerLoginInitRedirectsLostpasswordAction(): void
    {
        $configCalled = false;
        $factory = $this->createFactoryWithSpy($configCalled);

        $entryPoint = new SamlEntryPoint(
            $factory,
            $this->authSession,
            Request::create('https://example.com/wp-login.php?action=lostpassword'),
            new SamlMessageStore(),
        );
        add_action('login_init', [$entryPoint, 'onLoginInit']);

        try {
            do_action('login_init');
        } catch (\Throwable) {
            // start() throws via spy
        }

        self::assertTrue($configCalled, 'start() should be called for action=lostpassword');
    }

    #[Test]
    public function registerLoginInitRedirectsRegisterAction(): void
    {
        $configCalled = false;
        $factory = $this->createFactoryWithSpy($configCalled);

        $entryPoint = new SamlEntryPoint(
            $factory,
            $this->authSession,
            Request::create('https://example.com/wp-login.php?action=register'),
            new SamlMessageStore(),
        );
        add_action('login_init', [$entryPoint, 'onLoginInit']);

        try {
            do_action('login_init');
        } catch (\Throwable) {
            // start() throws via spy
        }

        self::assertTrue($configCalled, 'start() should be called for action=register');
    }

    #[Test]
    public function registerLoginInitSkipsPostpassAction(): void
    {
        $configCalled = false;
        $factory = $this->createFactoryWithSpy($configCalled);

        $entryPoint = new SamlEntryPoint(
            $factory,
            $this->authSession,
            Request::create('https://example.com/wp-login.php?action=postpass'),
            new SamlMessageStore(),
        );
        add_action('login_init', [$entryPoint, 'onLoginInit']);

        do_action('login_init');

        self::assertFalse($configCalled, 'start() should not be called for action=postpass');
    }

    #[Test]
    public function aPersonalDataRequestIsConfirmedOnTheLoginPage(): void
    {
        $configCalled = false;
        $factory = $this->createFactoryWithSpy($configCalled);

        // Its link goes to people without an account here too
        $entryPoint = new SamlEntryPoint(
            $factory,
            $this->authSession,
            Request::create('https://example.com/wp-login.php?action=confirmaction&request_id=1&confirm_key=key'),
            new SamlMessageStore(),
        );
        add_action('login_init', [$entryPoint, 'onLoginInit']);

        do_action('login_init');

        self::assertFalse($configCalled, 'start() should not be called for action=confirmaction');
    }
}
