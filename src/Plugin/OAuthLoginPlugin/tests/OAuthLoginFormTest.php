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

namespace WPPack\Plugin\OAuthLoginPlugin\Tests;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use WPPack\Component\EventDispatcher\Attribute\AsEventListener;
use WPPack\Component\EventDispatcher\WordPressEvent;
use WPPack\Component\HttpFoundation\Request;
use WPPack\Component\Security\AuthenticationSession;
use WPPack\Plugin\OAuthLoginPlugin\Configuration\OAuthLoginConfiguration;
use WPPack\Plugin\OAuthLoginPlugin\Configuration\ProviderConfiguration;
use WPPack\Plugin\OAuthLoginPlugin\OAuthLoginForm;

#[CoversClass(OAuthLoginForm::class)]
final class OAuthLoginFormTest extends TestCase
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

    private function createProviders(): array
    {
        return [
            new ProviderConfiguration(
                name: 'google',
                type: 'google',
                clientId: 'google-id',
                clientSecret: 'google-secret',
                label: 'Google',
            ),
            new ProviderConfiguration(
                name: 'github',
                type: 'github',
                clientId: 'github-id',
                clientSecret: 'github-secret',
                label: 'GitHub',
            ),
        ];
    }

    private function createConfig(): OAuthLoginConfiguration
    {
        $google = new ProviderConfiguration(
            name: 'google',
            type: 'google',
            clientId: 'google-id',
            clientSecret: 'google-secret',
            label: 'Google',
        );

        $github = new ProviderConfiguration(
            name: 'github',
            type: 'github',
            clientId: 'github-id',
            clientSecret: 'github-secret',
            label: 'GitHub',
        );

        return new OAuthLoginConfiguration(
            providers: ['google' => $google, 'github' => $github],
        );
    }

    #[Test]
    public function theFormListensToTheLoginPage(): void
    {
        $listeners = [];
        $priorities = [];

        foreach ((new \ReflectionClass(OAuthLoginForm::class))->getMethods() as $method) {
            foreach ($method->getAttributes(AsEventListener::class) as $attribute) {
                $listener = $attribute->newInstance();
                $listeners[$method->getName()] = $listener->event;
                $priorities[$method->getName()] = $listener->priority;
            }
        }

        // The SSO-only redirect first: ?oauth_error shows its error page
        self::assertSame([
            'redirectToIdp' => 'login_init',
            'redirectLoggedInUser' => 'login_init',
            'renderButtons' => 'login_footer',
            'addOAuthError' => 'wp_login_errors',
        ], $listeners);

        // Whatever the order of the methods
        self::assertLessThan($priorities['redirectLoggedInUser'], $priorities['redirectToIdp']);
    }

    private static function errorsAfter(OAuthLoginForm $form, \WP_Error $errors): \WP_Error
    {
        $event = new WordPressEvent('wp_login_errors', [$errors]);
        $form->addOAuthError($event);

        return $event->filterValue;
    }

    #[Test]
    public function renderButtonsOutputsProviderButtons(): void
    {
        $providers = $this->createProviders();
        $config = $this->createConfig();
        $request = Request::create('https://example.com/wp-login.php');

        $form = new OAuthLoginForm($providers, $config, $this->authSession, $request);

        ob_start();
        $form->renderButtons();
        $output = ob_get_clean();

        self::assertStringContainsString('wppack-oauth-login', $output);
        self::assertStringContainsString('Login with Google', $output);
        self::assertStringContainsString('Login with GitHub', $output);
        self::assertStringContainsString('/oauth/google/authorize', $output);
        self::assertStringContainsString('/oauth/github/authorize', $output);
    }

    #[Test]
    public function renderButtonsOutputsNothingWhenProvidersEmpty(): void
    {
        $config = new OAuthLoginConfiguration(providers: []);
        $request = Request::create('https://example.com/wp-login.php');

        $form = new OAuthLoginForm([], $config, $this->authSession, $request);

        ob_start();
        $form->renderButtons();
        $output = ob_get_clean();

        self::assertSame('', $output);
    }

    #[Test]
    public function addOAuthErrorAddsErrorWhenOauthErrorPresent(): void
    {
        $providers = $this->createProviders();
        $config = $this->createConfig();
        $request = Request::create('https://example.com/wp-login.php?oauth_error=1');

        $form = new OAuthLoginForm($providers, $config, $this->authSession, $request);
        $errors = self::errorsAfter($form, new \WP_Error());

        self::assertSame('OAuth authentication failed. Please try again.', $errors->get_error_message('oauth_error'));
    }

    #[Test]
    public function addOAuthErrorPassesThroughWhenNoError(): void
    {
        $providers = $this->createProviders();
        $config = $this->createConfig();
        $request = Request::create('https://example.com/wp-login.php');

        $form = new OAuthLoginForm($providers, $config, $this->authSession, $request);
        $errors = self::errorsAfter($form, new \WP_Error());

        self::assertEmpty($errors->get_error_codes());
    }

    #[Test]
    public function addOAuthErrorPreservesExistingErrors(): void
    {
        $providers = $this->createProviders();
        $config = $this->createConfig();
        $request = Request::create('https://example.com/wp-login.php?oauth_error=1');

        $form = new OAuthLoginForm($providers, $config, $this->authSession, $request);
        $existing = new \WP_Error('invalid_username', 'Unknown username.');
        $errors = self::errorsAfter($form, $existing);

        self::assertSame('Unknown username.', $errors->get_error_message('invalid_username'));
        self::assertSame('OAuth authentication failed. Please try again.', $errors->get_error_message('oauth_error'));
    }

    #[Test]
    public function renderButtonsIncludesReturnToParam(): void
    {
        $providers = $this->createProviders();
        $config = $this->createConfig();
        $redirectTo = admin_url('edit.php?post_type=page&paged=2');
        $request = Request::create('https://example.com/wp-login.php?redirect_to=' . urlencode($redirectTo));

        $form = new OAuthLoginForm($providers, $config, $this->authSession, $request);

        ob_start();
        $form->renderButtons();
        $output = ob_get_clean();

        self::assertStringContainsString('return_to=' . rawurlencode($redirectTo) . '"', $output);
    }

    #[Test]
    public function redirectLoggedInUserRedirectsToAdminUrl(): void
    {
        $capturedLocation = null;

        add_filter('wp_redirect', function (string $location) use (&$capturedLocation): string {
            $capturedLocation = $location;
            throw new \RuntimeException('redirect intercepted');
        });

        $providers = $this->createProviders();
        $config = $this->createConfig();
        $request = Request::create('https://example.com/wp-login.php');

        wp_set_current_user(1);

        $form = new OAuthLoginForm($providers, $config, $this->authSession, $request);

        try {
            $form->redirectLoggedInUser();
        } catch (\Throwable) {
            // wp_safe_redirect throws to prevent exit
        }

        self::assertSame(admin_url(), $capturedLocation);
    }

    #[Test]
    public function redirectLoggedInUserSkipsAnonymousUser(): void
    {
        $redirectCalled = false;

        add_filter('wp_redirect', function (string $location) use (&$redirectCalled): string {
            $redirectCalled = true;

            return $location;
        });

        $providers = $this->createProviders();
        $config = $this->createConfig();
        $request = Request::create('https://example.com/wp-login.php');

        $form = new OAuthLoginForm($providers, $config, $this->authSession, $request);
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

        $providers = $this->createProviders();
        $config = $this->createConfig();
        $request = Request::create('https://example.com/wp-login.php', 'POST');

        wp_set_current_user(1);

        $form = new OAuthLoginForm($providers, $config, $this->authSession, $request);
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

        $form = new OAuthLoginForm($this->createProviders(), $this->createConfig(), $this->authSession, Request::create('https://example.com/wp-login.php?reauth=1&redirect_to=' . rawurlencode(admin_url())));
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

        $providers = $this->createProviders();
        $config = $this->createConfig();
        $request = Request::create('https://example.com/wp-login.php?action=logout');

        wp_set_current_user(1);

        $form = new OAuthLoginForm($providers, $config, $this->authSession, $request);
        $form->redirectLoggedInUser();

        self::assertFalse($redirectCalled);
    }

    private function createFormWithButtonDisplay(string $buttonDisplay): OAuthLoginForm
    {
        $providers = $this->createProviders();
        $google = new ProviderConfiguration(
            name: 'google',
            type: 'google',
            clientId: 'google-id',
            clientSecret: 'google-secret',
            label: 'Google',
        );

        $github = new ProviderConfiguration(
            name: 'github',
            type: 'github',
            clientId: 'github-id',
            clientSecret: 'github-secret',
            label: 'GitHub',
        );

        $config = new OAuthLoginConfiguration(
            providers: ['google' => $google, 'github' => $github],
            buttonDisplay: $buttonDisplay,
        );
        $request = Request::create('https://example.com/wp-login.php');

        return new OAuthLoginForm($providers, $config, $this->authSession, $request);
    }

    #[Test]
    public function renderButtonsWithIconLeftMode(): void
    {
        $form = $this->createFormWithButtonDisplay('icon-left');

        ob_start();
        $form->renderButtons();
        $output = ob_get_clean();

        self::assertStringContainsString('wol-icon-left', $output);
    }

    #[Test]
    public function renderButtonsWithIconOnlyMode(): void
    {
        $form = $this->createFormWithButtonDisplay('icon-only');

        ob_start();
        $form->renderButtons();
        $output = ob_get_clean();

        self::assertStringContainsString('wol-icon-only', $output);
        self::assertStringContainsString('title=', $output);
    }

    #[Test]
    public function renderButtonsWithTextOnlyMode(): void
    {
        $form = $this->createFormWithButtonDisplay('text-only');

        ob_start();
        $form->renderButtons();
        $output = ob_get_clean();

        // The CSS class definitions always contain 'wol-icon', but the actual
        // button markup should not contain <span class="wol-icon">.
        self::assertStringNotContainsString('<span class="wol-icon"', $output);
    }

    #[Test]
    public function renderButtonsWithButtonStyle(): void
    {
        $google = new ProviderConfiguration(
            name: 'google',
            type: 'google',
            clientId: 'google-id',
            clientSecret: 'google-secret',
            label: 'Google',
            buttonStyle: 'light',
        );

        $config = new OAuthLoginConfiguration(
            providers: ['google' => $google],
        );
        $request = Request::create('https://example.com/wp-login.php');

        $form = new OAuthLoginForm([$google], $config, $this->authSession, $request);

        ob_start();
        $form->renderButtons();
        $output = ob_get_clean();

        self::assertStringContainsString('Login with Google', $output);
        // Light style should have specific background
        self::assertStringContainsString('background:', $output);
    }

    #[Test]
    public function redirectLoggedInUserSkipsWithLoggedout(): void
    {
        $redirectCalled = false;

        add_filter('wp_redirect', function (string $location) use (&$redirectCalled): string {
            $redirectCalled = true;

            return $location;
        });

        $providers = $this->createProviders();
        $config = $this->createConfig();
        $request = Request::create('https://example.com/wp-login.php?loggedout=true');

        wp_set_current_user(1);

        $form = new OAuthLoginForm($providers, $config, $this->authSession, $request);
        $form->redirectLoggedInUser();

        self::assertFalse($redirectCalled);
    }
}
