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

namespace WPPack\Component\Security\Bridge\OAuth\State;

use WPPack\Component\HttpFoundation\Request;

/**
 * Ties an authorization request to the browser that started it.
 *
 * The state alone proves that this site issued the request, not that the
 * browser presenting the callback asked for it: an attacker could start a
 * login, stop at the callback and send its URL to a victim, who would then
 * be logged in to the attacker's account (login CSRF). The browser gets a
 * random cookie when it starts a login; the state keeps its hash, and the
 * login completes only where the cookie comes back.
 *
 * On a secure site the cookie is SameSite=None: Apple posts its callback
 * (form_post) from its own origin, and on a multisite the login completes
 * with a POST from the main site to the site the user started on.
 */
final class BrowserBinding
{
    public const COOKIE_NAME = 'wppack_oauth_binding';

    private ?string $issued = null;

    /**
     * @param \Closure(string $name, string $value, array<string, mixed> $options): void|null $cookieWriter
     */
    public function __construct(
        private readonly ?\Closure $cookieWriter = null,
    ) {}

    /**
     * The hash to keep with a new authorization request. Reuses the
     * browser's cookie, so logins started in several tabs all complete.
     */
    public function bind(Request $request): string
    {
        $value = $this->issued ?? self::cookieValue($request);

        if ($value === null) {
            $value = bin2hex(random_bytes(32));
            $this->writeCookie($value);
        }

        $this->issued = $value;

        return self::hash($value);
    }

    /**
     * Whether the request comes from the browser the hash was bound to.
     */
    public function matches(Request $request, ?string $hash): bool
    {
        $value = self::cookieValue($request);

        if ($value === null || $hash === null || $hash === '') {
            return false;
        }

        return hash_equals($hash, self::hash($value));
    }

    private static function cookieValue(Request $request): ?string
    {
        $value = $request->cookies->getString(self::COOKIE_NAME);

        return preg_match('/^[0-9a-f]{64}$/', $value) === 1 ? $value : null;
    }

    private static function hash(string $value): string
    {
        return hash('sha256', $value);
    }

    private function writeCookie(string $value): void
    {
        $secure = is_ssl();
        $options = [
            'expires' => 0,
            'path' => '/',
            'secure' => $secure,
            'httponly' => true,
            'samesite' => $secure ? 'None' : 'Lax',
        ];

        if ($this->cookieWriter !== null) {
            ($this->cookieWriter)(self::COOKIE_NAME, $value, $options);

            return;
        }

        if (!headers_sent()) {
            setcookie(self::COOKIE_NAME, $value, $options);
        }
    }
}
