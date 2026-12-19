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

namespace WPPack\Component\Security;

final class AuthenticationSession
{
    public function login(int $userId, bool $remember = false, bool $secure = false): void
    {
        wp_clear_auth_cookie();
        wp_set_auth_cookie($userId, $remember, $secure);
    }

    /**
     * Whether WordPress lets the user log in: the checks wp_signon() runs
     * before it logs anyone in, the authenticate filters (the multisite spam
     * check, plugins that lock out or block users). A login that does not
     * come through wp_signon(), such as SSO or a passkey, must pass them too.
     *
     * @return \WP_Error|null Null when the user may log in
     */
    public function checkLogin(\WP_User $user): ?\WP_Error
    {
        $result = apply_filters('authenticate', $user, $user->user_login, '');

        if ($result instanceof \WP_User && $result->ID === $user->ID) {
            return null;
        }

        return $result instanceof \WP_Error
            ? $result
            : new \WP_Error('authentication_failed', 'The login was refused.');
    }

    /**
     * Log the user in as wp_signon() does once its checks have passed: set
     * the auth cookies, then fire wp_login (audit logs, two-factor plugins).
     */
    public function completeLogin(\WP_User $user, bool $remember = false, bool $secure = false): void
    {
        $this->login($user->ID, $remember, $secure);

        do_action('wp_login', $user->user_login, $user);
    }

    public function logout(): void
    {
        wp_logout();
    }

    public function validateAuthCookie(string $cookie = '', string $scheme = 'logged_in'): int|false
    {
        return wp_validate_auth_cookie($cookie, $scheme);
    }

    public function getCurrentUserId(): int
    {
        return get_current_user_id();
    }

    public function getCurrentUser(): \WP_User
    {
        return wp_get_current_user();
    }

    public function isLoggedIn(): bool
    {
        return is_user_logged_in();
    }
}
