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

namespace WPPack\Component\Security\Bridge\SAML\Session;

use WPPack\Component\HttpFoundation\Request;

/**
 * Ties an AuthnRequest to the browser that started it.
 *
 * The request ID alone proves that this site sent the AuthnRequest, not that
 * the browser posting the Response asked for it. Someone could start a login
 * with their own IdP account, keep the Response and have another browser post
 * it, which would then be logged in to their account (login CSRF); or start a
 * link and send the URL to someone else, whose IdP account would then be
 * linked to the first user. The browser gets a random cookie when it starts a
 * login or link; the request keeps its hash, and the Response is accepted
 * only where the cookie comes back.
 *
 * The cookie is SameSite=None, because the IdP posts the Response from its
 * own origin, which a browser allows only for a Secure cookie: on a site
 * that is not HTTPS there is no binding (bind() returns null).
 */
final class SamlBrowserBinding
{
    public const COOKIE_NAME = 'wppack_saml_binding';

    private ?string $issued = null;

    /**
     * @param \Closure(string $name, string $value, array<string, mixed> $options): void|null $cookieWriter
     */
    public function __construct(
        private readonly ?\Closure $cookieWriter = null,
        private readonly ?bool $secure = null,
    ) {}

    /**
     * The hash to keep with a new AuthnRequest, or null on a site that is
     * not HTTPS. Reuses the browser's cookie, so logins started in several
     * tabs all complete.
     */
    public function bind(Request $request): ?string
    {
        if (!$this->isSecure()) {
            return null;
        }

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

    private function isSecure(): bool
    {
        return $this->secure ?? is_ssl();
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
        $options = [
            'expires' => 0,
            'path' => '/',
            'secure' => true,
            'httponly' => true,
            'samesite' => 'None',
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
