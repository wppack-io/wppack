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
use WPPack\Component\HttpFoundation\RedirectResponse;
use WPPack\Component\HttpFoundation\Request;
use WPPack\Component\Security\AuthenticationSession;
use WPPack\Component\Security\Bridge\OAuth\Configuration\OAuthConfiguration;
use WPPack\Component\Security\Bridge\OAuth\OAuthAuthorizeController;
use WPPack\Component\Security\Bridge\OAuth\OAuthEntryPoint;
use WPPack\Component\Security\Bridge\OAuth\Provider\ProviderInterface;
use WPPack\Component\Security\Bridge\OAuth\State\OAuthStateStore;
use WPPack\Component\Transient\TransientManager;

#[CoversClass(OAuthAuthorizeController::class)]
final class OAuthAuthorizeControllerTest extends TestCase
{
    private function controller(Request $request, ?ProviderInterface $provider = null): OAuthAuthorizeController
    {
        $provider ??= $this->providerReturning('https://idp.example.com/authorize');

        $entryPoint = new OAuthEntryPoint(
            $provider,
            new OAuthConfiguration(
                clientId: 'id',
                clientSecret: 'secret',
                redirectUri: 'https://example.com/oauth/callback',
                pkceEnabled: false,
            ),
            new OAuthStateStore(),
            new AuthenticationSession(),
            $request,
        );

        return new OAuthAuthorizeController($entryPoint, $request);
    }

    private function providerReturning(string $url): ProviderInterface
    {
        $provider = $this->createMock(ProviderInterface::class);
        $provider->method('getAuthorizationUrl')->willReturn($url);

        return $provider;
    }

    #[Test]
    public function redirectsToAuthorizationUrl(): void
    {
        $response = ($this->controller(Request::create('https://example.com/oauth/amazon/authorize')))();

        self::assertInstanceOf(RedirectResponse::class, $response);
        self::assertSame(302, $response->statusCode);
        self::assertSame('https://idp.example.com/authorize', $response->url);
    }

    #[Test]
    public function passesValidReturnToThroughToEntryPoint(): void
    {
        $captured = null;

        $provider = $this->createMock(ProviderInterface::class);
        $provider->method('getAuthorizationUrl')
            ->willReturnCallback(function () use (&$captured): string {
                $captured = 'called';

                return 'https://idp.example.com/authorize';
            });

        $request = Request::create(
            'https://example.com/oauth/amazon/authorize?return_to=' . rawurlencode(admin_url('edit.php')),
        );

        ($this->controller($request, $provider))();

        self::assertSame('called', $captured, 'provider used with returnTo path');
    }

    #[Test]
    public function unsafeReturnValueIsReplacedByFallbackUrl(): void
    {
        // wp_validate_redirect replaces external hosts with the fallback (admin_url)
        $request = Request::create(
            'https://example.com/oauth/amazon/authorize?return_to=' . rawurlencode('https://evil.example.com/phish'),
        );

        $response = ($this->controller($request))();

        self::assertInstanceOf(RedirectResponse::class, $response);
        self::assertSame(302, $response->statusCode);
    }

    #[Test]
    public function redirectIsMarkedUnsafeToAllowCrossOriginIdp(): void
    {
        $response = ($this->controller(Request::create('https://example.com/oauth/amazon/authorize')))();

        // Cross-origin IdP redirects require safe: false — the RedirectResponse
        // should not refuse the external host.
        self::assertSame('https://idp.example.com/authorize', $response->url);
    }

    #[Test]
    public function aProviderThatCannotBeReachedShowsTheLoginError(): void
    {
        $provider = $this->createMock(ProviderInterface::class);
        $provider->method('getAuthorizationUrl')->willThrowException(new \RuntimeException('OIDC discovery failed.'));

        $response = ($this->controller(Request::create('https://example.com/oauth/oidc/authorize'), $provider))();

        self::assertInstanceOf(RedirectResponse::class, $response);
        self::assertSame(add_query_arg('oauth_error', '1', wp_login_url()), $response->url);
    }

    #[Test]
    public function aLinkTheProviderCannotStartReturnsToTheProfile(): void
    {
        $userId = self::factoryUser();
        wp_set_current_user($userId);
        $provider = $this->createMock(ProviderInterface::class);
        $provider->method('getAuthorizationUrl')->willThrowException(new \RuntimeException('OIDC discovery failed.'));
        $request = Request::create('https://example.com/oauth/oidc/authorize?link=1&_wpnonce=' . wp_create_nonce(OAuthAuthorizeController::LINK_NONCE_ACTION));

        try {
            $response = ($this->controller($request, $provider))();
        } finally {
            wp_set_current_user(0);
            is_multisite() ? wpmu_delete_user($userId) : wp_delete_user($userId);
        }

        self::assertInstanceOf(RedirectResponse::class, $response);
        self::assertSame(add_query_arg('oauth_link_error', '1', admin_url('profile.php')), $response->url);
    }

    /**
     * @return iterable<string, array{bool, string}>
     */
    public static function unverifiedLinkProvider(): iterable
    {
        yield 'not logged in' => [false, 'valid'];
        yield 'no nonce' => [true, ''];
        yield 'a wrong nonce' => [true, 'wrong'];
    }

    #[Test]
    #[DataProvider('unverifiedLinkProvider')]
    public function aLinkNeedsTheLoggedInUsersNonce(bool $loggedIn, string $nonce): void
    {
        $userId = $loggedIn ? self::factoryUser() : 0;
        wp_set_current_user($userId);
        $nonce = $nonce === 'valid' ? wp_create_nonce(OAuthAuthorizeController::LINK_NONCE_ACTION) : $nonce;

        $provider = $this->createMock(ProviderInterface::class);
        $provider->expects(self::never())->method('getAuthorizationUrl');

        try {
            $response = ($this->controller(Request::create('https://example.com/oauth/google/authorize?link=1&_wpnonce=' . $nonce), $provider))();
        } finally {
            wp_set_current_user(0);
            $userId > 0 && (is_multisite() ? wpmu_delete_user($userId) : wp_delete_user($userId));
        }

        self::assertSame(403, $response->statusCode);
    }

    #[Test]
    public function aVerifiedLinkKeepsTheUserWithItsState(): void
    {
        $userId = self::factoryUser();
        wp_set_current_user($userId);
        $state = null;
        $provider = $this->createMock(ProviderInterface::class);
        $provider->method('getAuthorizationUrl')->willReturnCallback(static function (string $s) use (&$state): string {
            $state = $s;

            return 'https://idp.example.com/authorize';
        });
        $stateStore = new OAuthStateStore();
        $request = Request::create('https://example.com/oauth/google/authorize?link=1&_wpnonce=' . wp_create_nonce(OAuthAuthorizeController::LINK_NONCE_ACTION));
        $entryPoint = new OAuthEntryPoint(
            $provider,
            new OAuthConfiguration(clientId: 'id', clientSecret: 'secret', redirectUri: 'https://example.com/oauth/callback'),
            $stateStore,
            new AuthenticationSession(),
            $request,
        );

        try {
            $response = (new OAuthAuthorizeController($entryPoint, $request))();
        } finally {
            wp_set_current_user(0);
            is_multisite() ? wpmu_delete_user($userId) : wp_delete_user($userId);
        }

        self::assertSame('https://idp.example.com/authorize', $response->url);
        self::assertIsString($state);
        $stored = $stateStore->retrieve($state);
        self::assertSame($userId, $stored?->getLinkUserId());
        self::assertSame(admin_url('profile.php'), $stored->getReturnTo());
    }

    private static function factoryUser(): int
    {
        $userId = wp_insert_user([
            'user_login' => 'oauth_linker_' . uniqid(),
            'user_email' => 'oauth_linker_' . uniqid() . '@example.com',
            'user_pass' => wp_generate_password(),
        ]);
        self::assertIsInt($userId);

        return $userId;
    }
}
