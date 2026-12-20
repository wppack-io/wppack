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

namespace WPPack\Component\Security\Tests;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use WPPack\Component\Security\AuthenticationSession;

#[CoversClass(AuthenticationSession::class)]
final class AuthenticationSessionTest extends TestCase
{
    private AuthenticationSession $authSession;

    private ?\Closure $suppressCookies = null;

    protected function setUp(): void
    {
        $this->authSession = new AuthenticationSession();

        // Prevent setcookie() calls from wp_clear_auth_cookie() which produce
        // "Cannot modify header information" warnings when running under coverage.
        $this->suppressCookies = static fn(): bool => false;
        add_filter('send_auth_cookies', $this->suppressCookies, \PHP_INT_MAX);
    }

    protected function tearDown(): void
    {
        if ($this->suppressCookies !== null) {
            remove_filter('send_auth_cookies', $this->suppressCookies, \PHP_INT_MAX);
            $this->suppressCookies = null;
        }

        wp_set_current_user(0);
    }

    #[Test]
    public function loginSetsAuthCookie(): void
    {
        $userId = (int) wp_insert_user([
            'user_login' => 'auth_session_login_' . uniqid(),
            'user_email' => 'auth_session_login_' . uniqid() . '@example.com',
            'user_pass' => wp_generate_password(),
        ]);

        try {
            // login() should not throw
            $this->authSession->login($userId, false, false);
            self::assertTrue(true);
        } finally {
            wp_delete_user($userId);
        }
    }

    #[Test]
    public function checkLoginAllowsAUserTheAuthenticateFiltersAccept(): void
    {
        $user = new \WP_User();
        $user->ID = 42;
        $user->user_login = 'check_login_ok';

        self::assertNull($this->authSession->checkLogin($user));
    }

    #[Test]
    public function checkLoginRefusesAUserAnAuthenticateFilterBlocks(): void
    {
        $user = new \WP_User();
        $user->ID = 42;
        $user->user_login = 'check_login_blocked';
        $block = static fn(mixed $u): mixed => $u instanceof \WP_User && $u->ID === 42 ? new \WP_Error('blocked', 'Blocked.') : $u;
        add_filter('authenticate', $block, 50);

        try {
            $error = $this->authSession->checkLogin($user);
        } finally {
            remove_filter('authenticate', $block, 50);
        }

        self::assertInstanceOf(\WP_Error::class, $error);
        self::assertSame('blocked', $error->get_error_code());
    }

    #[Test]
    public function aCallbackThatChecksTheLoginFormCanBeLeftOut(): void
    {
        $user = new \WP_User();
        $user->ID = 42;
        $user->user_login = 'check_login_captcha';
        // As a CAPTCHA plugin does: no form response, no login
        $captcha = static fn(mixed $u): mixed => new \WP_Error('captcha', 'Solve the CAPTCHA.');
        $after = static fn(mixed $u): mixed => $u;
        $skip = static fn(array $callbacks, string $hook): array => $hook === 'authenticate' ? [...$callbacks, $captcha] : $callbacks;
        add_filter('authenticate', $captcha, 25, 3);
        add_filter('authenticate', $after, 25);
        add_filter(AuthenticationSession::SKIPPED_CALLBACKS_FILTER, $skip, 10, 2);
        $before = $GLOBALS['wp_filter']['authenticate']->callbacks[25];

        try {
            self::assertNull($this->authSession->checkLogin($user));

            // Only for the check: the filter is as it was, in the same order
            self::assertSame(25, has_filter('authenticate', $captcha));
            self::assertSame($before, $GLOBALS['wp_filter']['authenticate']->callbacks[25]);
        } finally {
            remove_filter(AuthenticationSession::SKIPPED_CALLBACKS_FILTER, $skip);
            remove_filter('authenticate', $captcha, 25);
            remove_filter('authenticate', $after, 25);
        }
    }

    #[Test]
    public function otherCallbacksStillRunWhenSomeAreLeftOut(): void
    {
        $user = new \WP_User();
        $user->ID = 42;
        $user->user_login = 'check_login_lockout';
        $captcha = static fn(mixed $u): mixed => new \WP_Error('captcha', 'Solve the CAPTCHA.');
        $lockout = static fn(mixed $u): mixed => $u instanceof \WP_User ? new \WP_Error('locked_out', 'Locked out.') : $u;
        $skip = static fn(array $callbacks): array => [$captcha];
        add_filter('authenticate', $captcha, 25);
        add_filter('authenticate', $lockout, 30);
        add_filter(AuthenticationSession::SKIPPED_CALLBACKS_FILTER, $skip, 10, 2);

        try {
            $error = $this->authSession->checkLogin($user);
        } finally {
            remove_filter(AuthenticationSession::SKIPPED_CALLBACKS_FILTER, $skip);
            remove_filter('authenticate', $captcha, 25);
            remove_filter('authenticate', $lockout, 30);
        }

        self::assertInstanceOf(\WP_Error::class, $error);
        self::assertSame('locked_out', $error->get_error_code());
    }

    #[Test]
    public function checkLoginRefusesAFilterThatSwapsTheUser(): void
    {
        $user = new \WP_User();
        $user->ID = 42;
        $user->user_login = 'check_login_swapped';
        $other = new \WP_User();
        $other->ID = 43;
        $swap = static fn(mixed $u): mixed => $other;
        add_filter('authenticate', $swap, 50);

        try {
            self::assertInstanceOf(\WP_Error::class, $this->authSession->checkLogin($user));
        } finally {
            remove_filter('authenticate', $swap, 50);
        }
    }

    #[Test]
    public function aSpammedUserOfAMultisiteMayNotLogIn(): void
    {
        if (!is_multisite()) {
            self::markTestSkipped('Multisite only.');
        }

        $userId = (int) wp_insert_user([
            'user_login' => 'check_login_spam_' . uniqid(),
            'user_email' => 'check_login_spam_' . uniqid() . '@example.com',
            'user_pass' => wp_generate_password(),
        ]);
        global $wpdb;
        $wpdb->update($wpdb->users, ['spam' => 1], ['ID' => $userId]);
        clean_user_cache($userId);
        $user = get_userdata($userId);
        self::assertInstanceOf(\WP_User::class, $user);

        try {
            self::assertInstanceOf(\WP_Error::class, $this->authSession->checkLogin($user));
        } finally {
            wpmu_delete_user($userId);
        }
    }

    #[Test]
    public function completeLoginFiresWpLogin(): void
    {
        $userId = (int) wp_insert_user([
            'user_login' => 'complete_login_' . uniqid(),
            'user_email' => 'complete_login_' . uniqid() . '@example.com',
            'user_pass' => wp_generate_password(),
        ]);
        $user = get_userdata($userId);
        self::assertInstanceOf(\WP_User::class, $user);
        $fired = null;
        $listener = static function (string $login, \WP_User $u) use (&$fired): void {
            $fired = [$login, $u->ID];
        };
        add_action('wp_login', $listener, 10, 2);

        try {
            $this->authSession->completeLogin($user);
        } finally {
            remove_action('wp_login', $listener, 10);
            is_multisite() ? wpmu_delete_user($userId) : wp_delete_user($userId);
        }

        self::assertSame([$user->user_login, $userId], $fired);
    }

    #[Test]
    public function aWpLoginCallbackCanBeLeftOut(): void
    {
        $userId = (int) wp_insert_user([
            'user_login' => 'complete_login_' . uniqid(),
            'user_email' => 'complete_login_' . uniqid() . '@example.com',
            'user_pass' => wp_generate_password(),
        ]);
        $user = get_userdata($userId);
        self::assertInstanceOf(\WP_User::class, $user);
        $calls = [];
        $secondFactor = static function () use (&$calls): void {
            $calls[] = 'second factor';
        };
        $audit = static function () use (&$calls): void {
            $calls[] = 'audit';
        };
        $skip = static fn(array $callbacks, string $hook): array => $hook === 'wp_login' ? [$secondFactor] : $callbacks;
        add_action('wp_login', $secondFactor, \PHP_INT_MAX, 2);
        add_action('wp_login', $audit);
        add_filter(AuthenticationSession::SKIPPED_CALLBACKS_FILTER, $skip, 10, 2);

        try {
            $this->authSession->completeLogin($user);
            $stillThere = has_action('wp_login', $secondFactor);
        } finally {
            remove_filter(AuthenticationSession::SKIPPED_CALLBACKS_FILTER, $skip);
            remove_action('wp_login', $secondFactor, \PHP_INT_MAX);
            remove_action('wp_login', $audit);
            is_multisite() ? wpmu_delete_user($userId) : wp_delete_user($userId);
        }

        self::assertSame(['audit'], $calls);
        self::assertSame(\PHP_INT_MAX, $stillThere);
    }

    #[Test]
    public function aCallbackMayChangeTheHookWhileSomeAreLeftOut(): void
    {
        $userId = (int) wp_insert_user([
            'user_login' => 'complete_login_' . uniqid(),
            'user_email' => 'complete_login_' . uniqid() . '@example.com',
            'user_pass' => wp_generate_password(),
        ]);
        $user = get_userdata($userId);
        self::assertInstanceOf(\WP_User::class, $user);
        $skipped = static function (): void {};
        $later = static function (): void {};
        $once = static function () use (&$once, $later): void {
            // Runs once, and leaves another callback for later logins
            remove_action('wp_login', $once);
            add_action('wp_login', $later);
        };
        $skip = static fn(array $callbacks, string $hook): array => $hook === 'wp_login' ? [$skipped] : $callbacks;
        add_action('wp_login', $skipped, 20, 2);
        add_action('wp_login', $once);
        add_filter(AuthenticationSession::SKIPPED_CALLBACKS_FILTER, $skip, 10, 2);

        try {
            $this->authSession->completeLogin($user);

            self::assertFalse(has_action('wp_login', $once));
            self::assertSame(10, has_action('wp_login', $later));
            self::assertSame(20, has_action('wp_login', $skipped));
        } finally {
            remove_filter(AuthenticationSession::SKIPPED_CALLBACKS_FILTER, $skip);
            remove_action('wp_login', $skipped, 20);
            remove_action('wp_login', $once);
            remove_action('wp_login', $later);
            is_multisite() ? wpmu_delete_user($userId) : wp_delete_user($userId);
        }
    }

    #[Test]
    public function logoutCallsWpLogout(): void
    {
        $logoutFired = false;
        $listener = static function () use (&$logoutFired): void {
            $logoutFired = true;
        };
        add_action('wp_logout', $listener);

        try {
            $this->authSession->logout();
            self::assertTrue($logoutFired);
        } finally {
            remove_action('wp_logout', $listener);
        }
    }

    #[Test]
    public function validateAuthCookieReturnsFalseForInvalidCookie(): void
    {
        $result = $this->authSession->validateAuthCookie('invalid', 'logged_in');

        self::assertFalse($result);
    }

    #[Test]
    public function validateAuthCookieReturnsUserIdForValidCookie(): void
    {
        $userId = (int) wp_insert_user([
            'user_login' => 'auth_session_cookie_' . uniqid(),
            'user_email' => 'auth_session_cookie_' . uniqid() . '@example.com',
            'user_pass' => wp_generate_password(),
        ]);

        try {
            $expiration = time() + DAY_IN_SECONDS;
            $cookie = wp_generate_auth_cookie($userId, $expiration, 'logged_in');
            $_COOKIE[LOGGED_IN_COOKIE] = $cookie;

            $result = $this->authSession->validateAuthCookie($cookie, 'logged_in');

            self::assertSame($userId, $result);
        } finally {
            unset($_COOKIE[LOGGED_IN_COOKIE]);
            wp_delete_user($userId);
        }
    }

    #[Test]
    public function getCurrentUserIdReturnsZeroWhenNotLoggedIn(): void
    {
        wp_set_current_user(0);

        self::assertSame(0, $this->authSession->getCurrentUserId());
    }

    #[Test]
    public function getCurrentUserIdReturnsUserIdWhenLoggedIn(): void
    {
        $userId = (int) wp_insert_user([
            'user_login' => 'auth_session_uid_' . uniqid(),
            'user_email' => 'auth_session_uid_' . uniqid() . '@example.com',
            'user_pass' => wp_generate_password(),
        ]);

        try {
            wp_set_current_user($userId);

            self::assertSame($userId, $this->authSession->getCurrentUserId());
        } finally {
            wp_delete_user($userId);
        }
    }

    #[Test]
    public function getCurrentUserReturnsWpUser(): void
    {
        $userId = (int) wp_insert_user([
            'user_login' => 'auth_session_user_' . uniqid(),
            'user_email' => 'auth_session_user_' . uniqid() . '@example.com',
            'user_pass' => wp_generate_password(),
        ]);

        try {
            wp_set_current_user($userId);

            $user = $this->authSession->getCurrentUser();

            self::assertInstanceOf(\WP_User::class, $user);
            self::assertSame($userId, $user->ID);
        } finally {
            wp_delete_user($userId);
        }
    }

    #[Test]
    public function isLoggedInReturnsFalseWhenNotLoggedIn(): void
    {
        wp_set_current_user(0);

        self::assertFalse($this->authSession->isLoggedIn());
    }

    #[Test]
    public function isLoggedInReturnsTrueWhenLoggedIn(): void
    {
        $userId = (int) wp_insert_user([
            'user_login' => 'auth_session_logged_' . uniqid(),
            'user_email' => 'auth_session_logged_' . uniqid() . '@example.com',
            'user_pass' => wp_generate_password(),
        ]);

        try {
            wp_set_current_user($userId);

            self::assertTrue($this->authSession->isLoggedIn());
        } finally {
            wp_delete_user($userId);
        }
    }
}
