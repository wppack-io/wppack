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

namespace WPPack\Plugin\SamlLoginPlugin\Tests;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use WPPack\Component\EventDispatcher\Attribute\AsEventListener;
use WPPack\Component\EventDispatcher\WordPressEvent;
use WPPack\Component\HttpFoundation\Request;
use WPPack\Component\Security\AuthenticationSession;
use WPPack\Component\Security\Bridge\SAML\Configuration\IdpSettings;
use WPPack\Component\Security\Bridge\SAML\Configuration\SamlConfiguration;
use WPPack\Component\Security\Bridge\SAML\Configuration\SpSettings;
use WPPack\Component\Security\Bridge\SAML\Factory\SamlAuthFactory;
use WPPack\Component\Security\Bridge\SAML\SamlEntryPoint;
use WPPack\Component\Security\Bridge\SAML\Session\SamlMessageStore;
use WPPack\Plugin\SamlLoginPlugin\SamlLoginForm;

#[CoversClass(SamlLoginForm::class)]
final class SamlLoginFormTest extends TestCase
{
    private AuthenticationSession $authSession;

    protected function setUp(): void
    {
        $this->authSession = new AuthenticationSession();
        wp_set_current_user(0);
    }

    protected function tearDown(): void
    {
        remove_all_actions('login_init');
        remove_all_actions('login_footer');
        remove_all_filters('wp_login_errors');
        remove_all_filters('wp_redirect');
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

    private function createEntryPoint(): SamlEntryPoint
    {
        $factory = $this->createMock(SamlAuthFactory::class);
        $factory->method('getConfiguration')->willReturn($this->createSamlConfiguration());

        return new SamlEntryPoint(
            $factory,
            $this->authSession,
            Request::create('https://example.com/wp-login.php'),
            new SamlMessageStore(),
        );
    }

    #[Test]
    public function theFormListensToTheLoginPage(): void
    {
        $listeners = [];
        $priorities = [];

        foreach ((new \ReflectionClass(SamlLoginForm::class))->getMethods() as $method) {
            foreach ($method->getAttributes(AsEventListener::class) as $attribute) {
                $listener = $attribute->newInstance();
                $listeners[$method->getName()] = $listener->event;
                $priorities[$method->getName()] = $listener->priority;
            }
        }

        // The SSO-only redirect first: ?saml_error shows its error page
        self::assertSame([
            'redirectToIdp' => 'login_init',
            'redirectLoggedInUser' => 'login_init',
            'startLogin' => 'login_init',
            'renderButton' => 'login_footer',
            'addSamlError' => 'wp_login_errors',
        ], $listeners);

        // Whatever the order of the methods
        self::assertLessThan($priorities['redirectLoggedInUser'], $priorities['redirectToIdp']);
    }

    #[Test]
    public function untilSamlIsConfiguredTheFormDoesNothing(): void
    {
        $form = new SamlLoginForm($this->createEntryPoint(), $this->authSession, Request::create('https://example.com/wp-login.php?saml_error=true'), enabled: false);

        ob_start();
        $form->renderButton();
        self::assertSame('', ob_get_clean());
        self::assertSame([], self::errorsAfter($form, new \WP_Error())->get_error_codes());
    }

    private static function errorsAfter(SamlLoginForm $form, \WP_Error $errors): \WP_Error
    {
        $event = new WordPressEvent('wp_login_errors', [$errors]);
        $form->addSamlError($event);

        return $event->filterValue;
    }

    #[Test]
    public function renderButtonOutputsSsoButton(): void
    {
        $entryPoint = $this->createEntryPoint();
        $request = Request::create('https://example.com/wp-login.php');

        $form = new SamlLoginForm($entryPoint, $this->authSession, $request);

        ob_start();
        $form->renderButton();
        $output = ob_get_clean();

        self::assertStringContainsString('wppack-saml-login', $output);
        self::assertStringContainsString('Login with SSO', $output);
        // The AuthnRequest is made when the button is followed, not as the page renders
        self::assertStringContainsString('action=saml_login', $output);
        self::assertStringNotContainsString('https://idp.example.com/sso', $output);
        self::assertStringContainsString('height:36px', $output);
    }

    #[Test]
    public function renderButtonPassesRedirectToAsReturnTo(): void
    {
        $entryPoint = $this->createEntryPoint();

        $request = Request::create('https://example.com/wp-login.php?redirect_to=' . urlencode('https://example.com/wp-admin/edit.php'));

        $form = new SamlLoginForm($entryPoint, $this->authSession, $request);

        ob_start();
        $form->renderButton();
        $output = ob_get_clean();

        self::assertStringContainsString('redirect_to=' . rawurlencode('https://example.com/wp-admin/edit.php'), (string) $output);
    }

    #[Test]
    public function renderButtonDefaultsToAdminUrlWhenNoRedirectTo(): void
    {
        $entryPoint = $this->createEntryPoint();

        $request = Request::create('https://example.com/wp-login.php');

        $form = new SamlLoginForm($entryPoint, $this->authSession, $request);

        ob_start();
        $form->renderButton();
        $output = ob_get_clean();

        self::assertStringContainsString('action=saml_login', (string) $output);
        self::assertStringNotContainsString('redirect_to', (string) $output);
    }

    #[Test]
    public function redirectLoggedInUserRedirectsToAdminUrl(): void
    {
        $capturedLocation = null;

        add_filter('wp_redirect', function (string $location) use (&$capturedLocation): string {
            $capturedLocation = $location;
            throw new \RuntimeException('redirect intercepted');
        });

        $entryPoint = $this->createEntryPoint();
        $request = Request::create('https://example.com/wp-login.php');

        wp_set_current_user(1);

        $form = new SamlLoginForm($entryPoint, $this->authSession, $request);

        try {
            $form->redirectLoggedInUser();
        } catch (\Throwable) {
            // wp_safe_redirect throws to prevent exit
        }

        self::assertSame(admin_url(), $capturedLocation);
    }

    #[Test]
    public function redirectLoggedInUserRedirectsToRedirectTo(): void
    {
        $capturedLocation = null;

        add_filter('wp_redirect', function (string $location) use (&$capturedLocation): string {
            $capturedLocation = $location;
            throw new \RuntimeException('redirect intercepted');
        });

        $entryPoint = $this->createEntryPoint();
        $redirectTo = home_url('/wp-admin/edit.php');
        $request = Request::create('https://example.com/wp-login.php?redirect_to=' . urlencode($redirectTo));

        wp_set_current_user(1);

        $form = new SamlLoginForm($entryPoint, $this->authSession, $request);

        try {
            $form->redirectLoggedInUser();
        } catch (\Throwable) {
            // wp_safe_redirect throws to prevent exit
        }

        self::assertSame($redirectTo, $capturedLocation);
    }

    #[Test]
    public function redirectLoggedInUserSkipsAnonymousUser(): void
    {
        $redirectCalled = false;

        add_filter('wp_redirect', function (string $location) use (&$redirectCalled): string {
            $redirectCalled = true;

            return $location;
        });

        $entryPoint = $this->createEntryPoint();
        $request = Request::create('https://example.com/wp-login.php');

        $form = new SamlLoginForm($entryPoint, $this->authSession, $request);
        $form->redirectLoggedInUser();

        self::assertFalse($redirectCalled);
    }

    #[Test]
    public function redirectLoggedInUserSkipsPostRequest(): void
    {
        $redirectCalled = false;

        add_filter('wp_redirect', function (string $location) use (&$redirectCalled): string {
            $redirectCalled = true;

            return $location;
        });

        $entryPoint = $this->createEntryPoint();
        $request = Request::create('https://example.com/wp-login.php', 'POST');

        wp_set_current_user(1);

        $form = new SamlLoginForm($entryPoint, $this->authSession, $request);
        $form->redirectLoggedInUser();

        self::assertFalse($redirectCalled);
    }

    #[Test]
    public function aUserAskedToReauthenticateIsNotSentBack(): void
    {
        // wp-admin did not accept the session: sending the user back would loop
        $redirectCalled = false;
        add_filter('wp_redirect', function (string $location) use (&$redirectCalled): string {
            $redirectCalled = true;

            return $location;
        });
        wp_set_current_user(1);

        $form = new SamlLoginForm($this->createEntryPoint(), $this->authSession, Request::create('https://example.com/wp-login.php?reauth=1&redirect_to=' . rawurlencode(admin_url())));
        $form->redirectLoggedInUser();

        self::assertFalse($redirectCalled);
    }

    #[Test]
    public function redirectLoggedInUserSkipsWithAction(): void
    {
        $redirectCalled = false;

        add_filter('wp_redirect', function (string $location) use (&$redirectCalled): string {
            $redirectCalled = true;

            return $location;
        });

        $entryPoint = $this->createEntryPoint();
        $request = Request::create('https://example.com/wp-login.php?action=logout');

        wp_set_current_user(1);

        $form = new SamlLoginForm($entryPoint, $this->authSession, $request);
        $form->redirectLoggedInUser();

        self::assertFalse($redirectCalled);
    }

    #[Test]
    public function redirectLoggedInUserSkipsWithLoggedout(): void
    {
        $redirectCalled = false;

        add_filter('wp_redirect', function (string $location) use (&$redirectCalled): string {
            $redirectCalled = true;

            return $location;
        });

        $entryPoint = $this->createEntryPoint();
        $request = Request::create('https://example.com/wp-login.php?loggedout=true');

        wp_set_current_user(1);

        $form = new SamlLoginForm($entryPoint, $this->authSession, $request);
        $form->redirectLoggedInUser();

        self::assertFalse($redirectCalled);
    }

    #[Test]
    public function addSamlErrorAddsErrorOnSamlError(): void
    {
        $entryPoint = $this->createEntryPoint();
        $request = Request::create('https://example.com/wp-login.php?saml_error=true');

        $form = new SamlLoginForm($entryPoint, $this->authSession, $request);
        $errors = self::errorsAfter($form, new \WP_Error());

        self::assertSame('SAML authentication failed. Please try again.', $errors->get_error_message('saml_error'));
    }

    #[Test]
    public function addSamlErrorDoesNothingWithoutSamlError(): void
    {
        $entryPoint = $this->createEntryPoint();
        $request = Request::create('https://example.com/wp-login.php');

        $form = new SamlLoginForm($entryPoint, $this->authSession, $request);
        $errors = self::errorsAfter($form, new \WP_Error());

        self::assertEmpty($errors->get_error_codes());
    }

    #[Test]
    public function addSamlErrorPreservesExistingErrors(): void
    {
        $entryPoint = $this->createEntryPoint();
        $request = Request::create('https://example.com/wp-login.php?saml_error=true');

        $form = new SamlLoginForm($entryPoint, $this->authSession, $request);
        $existing = new \WP_Error('invalid_username', 'Unknown username.');
        $errors = self::errorsAfter($form, $existing);

        self::assertSame('Unknown username.', $errors->get_error_message('invalid_username'));
        self::assertSame('SAML authentication failed. Please try again.', $errors->get_error_message('saml_error'));
    }
}
