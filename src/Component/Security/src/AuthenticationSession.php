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
     * Callbacks that a login outside wp_signon() leaves out: a list of
     * callables, given the hook ('authenticate' for checkLogin(), 'wp_login'
     * for completeLogin()) and the user. For plugins that check the login
     * form itself (a CAPTCHA, a form token) and so refuse every login that
     * has no form, such as SSO or a passkey.
     */
    public const SKIPPED_CALLBACKS_FILTER = 'wppack_security_login_skipped_callbacks';

    /**
     * Whether WordPress lets the user log in: the checks wp_signon() runs
     * before it logs anyone in, the authenticate filters (the multisite spam
     * check, plugins that lock out or block users). A login that does not
     * come through wp_signon(), such as SSO or a passkey, must pass them too,
     * except the callbacks SKIPPED_CALLBACKS_FILTER leaves out.
     *
     * @return \WP_Error|null Null when the user may log in
     */
    public function checkLogin(\WP_User $user): ?\WP_Error
    {
        $result = self::withoutSkippedCallbacks(
            'authenticate',
            $user,
            static fn(): mixed => apply_filters('authenticate', $user, $user->user_login, ''),
        );

        if ($result instanceof \WP_User && $result->ID === $user->ID) {
            return null;
        }

        return $result instanceof \WP_Error
            ? $result
            : new \WP_Error('authentication_failed', 'The login was refused.');
    }

    /**
     * Runs $run with the skipped callbacks passing their first argument
     * through (a filter returns it unchanged; an action does nothing), then
     * puts them back. They keep their place on the hook: callbacks after
     * them at the same priority still run after them. A skipped callback
     * removed meanwhile stays removed; anything else that changes the hook
     * meanwhile stays changed.
     *
     * @template T
     *
     * @param \Closure(): T $run
     *
     * @return T
     */
    private static function withoutSkippedCallbacks(string $hookName, \WP_User $user, \Closure $run): mixed
    {
        global $wp_filter;

        $skipped = apply_filters(self::SKIPPED_CALLBACKS_FILTER, [], $hookName, $user);
        $hook = $wp_filter[$hookName] ?? null;

        if (!\is_array($skipped) || $skipped === [] || !$hook instanceof \WP_Hook) {
            return $run();
        }

        $passThrough = static fn(mixed ...$args): mixed => $args[0] ?? null;

        $replaced = [];

        foreach ($skipped as $callback) {
            if (!\is_callable($callback, true)) {
                continue;
            }

            $priority = has_filter($hookName, $callback);

            if (!\is_int($priority)) {
                continue;
            }

            $id = _wp_filter_build_unique_id($hookName, $callback, $priority);

            foreach ($hook->callbacks[$priority] ?? [] as $key => $entry) {
                if ($key === $id) {
                    $replaced[] = [$priority, $key, $entry];
                    $hook->callbacks[$priority][$key] = ['function' => $passThrough, 'accepted_args' => $entry['accepted_args']];
                }
            }
        }

        try {
            return $run();
        } finally {
            foreach ($replaced as [$priority, $key, $entry]) {
                if (isset($hook->callbacks[$priority][$key])) {
                    $hook->callbacks[$priority][$key] = $entry;
                }
            }
        }
    }

    /**
     * Log the user in as wp_signon() does once its checks have passed: set
     * the auth cookies, then fire wp_login (audit logs, two-factor plugins).
     */
    public function completeLogin(\WP_User $user, bool $remember = false, bool $secure = false): void
    {
        $this->login($user->ID, $remember, $secure);

        self::withoutSkippedCallbacks('wp_login', $user, static function () use ($user): void {
            do_action('wp_login', $user->user_login, $user);
        });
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
