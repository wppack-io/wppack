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
     * Whether WordPress lets a user that SSO or a passkey identified log in.
     * Of the checks wp_signon() runs, only the multisite spam check applies
     * to a user who is already identified; the other authenticate filters
     * check a password or the login form.
     *
     * The wppack_security_check_login filter, for a plugin that blocks users
     * however they log in (SCIM), takes and returns what core's
     * wp_authenticate_user does: the user, or a WP_Error to refuse the login.
     *
     * @return \WP_Error|null Null when the user may log in
     */
    public function checkLogin(\WP_User $user): ?\WP_Error
    {
        $result = apply_filters('wppack_security_check_login', wp_authenticate_spam_check($user));

        return $result instanceof \WP_Error ? $result : null;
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
