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

namespace WPPack\Component\Security\Authentication;

use WPPack\Component\HttpFoundation\Request;

/**
 * Ties a login (or link) that leaves the site to the browser that started it.
 *
 * A single-use state or request ID proves that this site sent the request to
 * the identity provider, not that the browser coming back asked for it.
 * Someone could start a login with their own account, stop at the return
 * and have another browser complete it, which would then be logged in to
 * their account (login CSRF); or start a link and send the URL to someone
 * else, whose account would then be linked to theirs. The browser gets a
 * random cookie when it starts; the request keeps its hash, and the return
 * is accepted only where the cookie comes back.
 *
 * On an HTTPS site the cookie is SameSite=None, so it also comes back with a
 * POST from another origin (a SAML IdP, Apple's form_post, the main site of
 * a multisite). Elsewhere it is SameSite=Lax and comes back only with a
 * top-level GET: bindCrossSite() then gives no binding.
 */
final class BrowserBinding
{
    private ?string $issued = null;

    /**
     * @param non-empty-string                                                                  $cookieName
     * @param \Closure(string $name, string $value, array<string, mixed> $options): void|null $cookieWriter
     * @param bool|null                                                                         $secure       Whether the site is HTTPS; null asks is_ssl()
     */
    public function __construct(
        private readonly string $cookieName,
        private readonly ?\Closure $cookieWriter = null,
        private readonly ?bool $secure = null,
    ) {}

    public function getCookieName(): string
    {
        return $this->cookieName;
    }

    /**
     * The hash to keep with a new request. Reuses the browser's cookie, so
     * logins started in several tabs all complete.
     */
    public function bind(Request $request): string
    {
        $value = $this->issued ?? $this->cookieValue($request);

        if ($value === null) {
            $value = bin2hex(random_bytes(32));
            $this->writeCookie($value);
        }

        $this->issued = $value;

        return self::hash($value);
    }

    /**
     * The hash to keep with a request whose return is a POST from another
     * origin, or null on a site that is not HTTPS, where no cookie comes
     * back with one.
     */
    public function bindCrossSite(Request $request): ?string
    {
        return $this->isSecure() ? $this->bind($request) : null;
    }

    /**
     * Whether the request comes from the browser the hash was bound to.
     */
    public function matches(Request $request, ?string $hash): bool
    {
        $value = $this->cookieValue($request);

        if ($value === null || $hash === null || $hash === '') {
            return false;
        }

        return hash_equals($hash, self::hash($value));
    }

    /**
     * Removes the browser's cookie, so nothing started before completes in
     * it. Call it when the user logs out: a link that user started and left
     * at the identity provider must not complete for whoever signs in there
     * next in the same browser.
     */
    public function forget(): void
    {
        $this->issued = null;
        $this->writeCookie('', expires: 1);
    }

    private function isSecure(): bool
    {
        return $this->secure ?? is_ssl();
    }

    private function cookieValue(Request $request): ?string
    {
        $value = $request->cookies->getString($this->cookieName);

        return preg_match('/^[0-9a-f]{64}$/', $value) === 1 ? $value : null;
    }

    private static function hash(string $value): string
    {
        return hash('sha256', $value);
    }

    private function writeCookie(string $value, int $expires = 0): void
    {
        $secure = $this->isSecure();
        $options = [
            'expires' => $expires,
            'path' => '/',
            'secure' => $secure,
            'httponly' => true,
            'samesite' => $secure ? 'None' : 'Lax',
        ];

        if ($this->cookieWriter !== null) {
            ($this->cookieWriter)($this->cookieName, $value, $options);

            return;
        }

        if (!headers_sent()) {
            setcookie($this->cookieName, $value, $options);
        }
    }
}
