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

namespace WPPack\Component\Security\Tests\Authentication\Authenticator;

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use WPPack\Component\HttpFoundation\Request;
use WPPack\Component\Security\Authentication\Authenticator\CookieAuthenticator;
use WPPack\Component\Security\Authentication\Passport\Badge\UserBadge;
use WPPack\Component\Security\Authentication\Passport\SelfValidatingPassport;
use WPPack\Component\Security\Authentication\Token\PostAuthenticationToken;
use WPPack\Component\Security\AuthenticationSession;
use WPPack\Component\Security\Exception\AuthenticationException;
use WPPack\Component\Site\BlogContext;
use WPPack\Component\User\UserRepository;

final class CookieAuthenticatorTest extends TestCase
{
    private CookieAuthenticator $authenticator;

    protected function setUp(): void
    {
        $this->authenticator = new CookieAuthenticator(new AuthenticationSession(), new BlogContext(), new UserRepository());
    }

    #[Test]
    public function supportsRequestWithAuthCookie(): void
    {
        $cookieName = LOGGED_IN_COOKIE;

        $request = new Request(
            cookies: [$cookieName => 'some_cookie_value'],
            server: ['REQUEST_METHOD' => 'GET'],
        );

        self::assertTrue($this->authenticator->supports($request));
    }

    #[Test]
    public function doesNotSupportRequestWithoutCookie(): void
    {
        $request = new Request(
            server: ['REQUEST_METHOD' => 'GET'],
        );

        self::assertFalse($this->authenticator->supports($request));
    }

    #[Test]
    public function authenticateThrowsExceptionForInvalidCookie(): void
    {
        // wp_validate_auth_cookie returns false for invalid cookies
        $request = new Request(
            cookies: [LOGGED_IN_COOKIE => 'invalid_cookie_value'],
            server: ['REQUEST_METHOD' => 'GET'],
        );

        $this->expectException(AuthenticationException::class);
        $this->expectExceptionMessage('Invalid authentication cookie.');

        $this->authenticator->authenticate($request);
    }

    #[Test]
    public function authenticateReturnsPassportForValidUser(): void
    {
        $userId = wp_insert_user([
            'user_login' => 'cookie_auth_test_' . uniqid(),
            'user_email' => 'cookie_auth_' . uniqid() . '@example.com',
            'user_pass' => wp_generate_password(),
        ]);

        self::assertIsInt($userId);

        try {
            // Generate a valid auth cookie for this user
            $expiration = time() + DAY_IN_SECONDS;
            $cookie = wp_generate_auth_cookie($userId, $expiration, 'logged_in');

            // Set the cookie in the global so wp_validate_auth_cookie can find it
            $_COOKIE[LOGGED_IN_COOKIE] = $cookie;

            $request = new Request(
                cookies: [LOGGED_IN_COOKIE => $cookie],
                server: ['REQUEST_METHOD' => 'GET'],
            );

            $passport = $this->authenticator->authenticate($request);

            self::assertInstanceOf(SelfValidatingPassport::class, $passport);
            self::assertTrue($passport->hasBadge(UserBadge::class));

            $userBadge = $passport->getBadge(UserBadge::class);
            self::assertInstanceOf(UserBadge::class, $userBadge);
            self::assertSame((string) $userId, $userBadge->getUserIdentifier());

            // Trigger user loading
            $user = $passport->getUser();
            self::assertInstanceOf(\WP_User::class, $user);
            self::assertSame($userId, $user->ID);
        } finally {
            unset($_COOKIE[LOGGED_IN_COOKIE]);
            (new UserRepository())->deleteFromNetwork($userId);
        }
    }

    #[Test]
    public function theAdminNeedsTheAuthCookieNotTheLoggedInCookie(): void
    {
        $userId = wp_insert_user([
            'user_login' => 'cookie_admin_' . uniqid(),
            'user_email' => 'cookie_admin_' . uniqid() . '@example.com',
            'user_pass' => wp_generate_password(),
        ]);
        self::assertIsInt($userId);
        $previousScreen = $GLOBALS['current_screen'] ?? null;
        $GLOBALS['current_screen'] = \WP_Screen::get(is_multisite() ? 'dashboard-network' : 'dashboard');

        try {
            $loggedIn = new Request(
                cookies: [LOGGED_IN_COOKIE => wp_generate_auth_cookie($userId, time() + DAY_IN_SECONDS, 'logged_in')],
                server: ['REQUEST_METHOD' => 'GET'],
            );
            self::assertFalse($this->authenticator->supports($loggedIn), 'a logged_in cookie does not open the admin');

            $auth = new Request(
                cookies: [AUTH_COOKIE => wp_generate_auth_cookie($userId, time() + DAY_IN_SECONDS, 'auth')],
                server: ['REQUEST_METHOD' => 'GET'],
            );
            self::assertTrue($this->authenticator->supports($auth));
            self::assertSame($userId, $this->authenticator->authenticate($auth)->getUser()->ID);

            // A logged_in cookie under the auth cookie's name is not one
            $swapped = new Request(
                cookies: [AUTH_COOKIE => $loggedIn->cookies->getString(LOGGED_IN_COOKIE)],
                server: ['REQUEST_METHOD' => 'GET'],
            );
            $this->expectException(AuthenticationException::class);
            $this->authenticator->authenticate($swapped);
        } finally {
            $GLOBALS['current_screen'] = $previousScreen;
            (new UserRepository())->deleteFromNetwork($userId);
        }
    }

    #[Test]
    public function createTokenReturnsPostAuthenticationToken(): void
    {
        $userId = wp_insert_user([
            'user_login' => 'cookie_token_test_' . uniqid(),
            'user_email' => 'cookie_token_' . uniqid() . '@example.com',
            'user_pass' => wp_generate_password(),
            'role' => 'editor',
        ]);

        self::assertIsInt($userId);

        try {
            $user = get_user_by('id', $userId);
            self::assertInstanceOf(\WP_User::class, $user);

            $userBadge = new UserBadge((string) $userId, static fn() => $user);
            $passport = new SelfValidatingPassport($userBadge);

            $token = $this->authenticator->createToken($passport);

            self::assertInstanceOf(PostAuthenticationToken::class, $token);
            self::assertSame($user, $token->getUser());
            self::assertContains('editor', $token->getRoles());
            self::assertSame(get_current_blog_id(), $token->getBlogId());
        } finally {
            (new UserRepository())->deleteFromNetwork($userId);
        }
    }

    #[Test]
    public function onAuthenticationSuccessReturnsNull(): void
    {
        $request = new Request(server: ['REQUEST_METHOD' => 'GET']);
        $user = $this->createMock(\WP_User::class);
        $user->roles = ['subscriber'];
        $token = new PostAuthenticationToken($user, ['subscriber']);

        self::assertNull($this->authenticator->onAuthenticationSuccess($request, $token));
    }

    #[Test]
    public function onAuthenticationFailureReturnsNull(): void
    {
        $request = new Request(server: ['REQUEST_METHOD' => 'GET']);
        $exception = new AuthenticationException('test');

        self::assertNull($this->authenticator->onAuthenticationFailure($request, $exception));
    }

    #[Test]
    public function authenticateUserLoaderThrowsWhenUserNotFound(): void
    {
        // Create a user, generate auth cookie, then delete the user
        $userId = wp_insert_user([
            'user_login' => 'cookie_deleted_' . uniqid(),
            'user_email' => 'cookie_deleted_' . uniqid() . '@example.com',
            'user_pass' => wp_generate_password(),
        ]);

        self::assertIsInt($userId);

        $expiration = time() + DAY_IN_SECONDS;
        $cookie = wp_generate_auth_cookie($userId, $expiration, 'logged_in');
        $_COOKIE[LOGGED_IN_COOKIE] = $cookie;

        $request = new Request(
            cookies: [LOGGED_IN_COOKIE => $cookie],
            server: ['REQUEST_METHOD' => 'GET'],
        );

        try {
            $passport = $this->authenticator->authenticate($request);

            // Delete user before calling getUser()
            (new UserRepository())->deleteFromNetwork($userId);

            $this->expectException(AuthenticationException::class);
            $this->expectExceptionMessage('User not found.');

            $passport->getUser();
        } finally {
            unset($_COOKIE[LOGGED_IN_COOKIE]);
            // Ensure cleanup
            if (get_user_by('id', $userId)) {
                (new UserRepository())->deleteFromNetwork($userId);
            }
        }
    }
}
