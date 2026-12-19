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
 * Ties a link request to the browser that started it.
 *
 * The request ID alone proves that this site sent the AuthnRequest for a
 * user, not that the browser posting the Response asked for it: a user could
 * start a link, stop at the IdP and send the URL to someone else, whose IdP
 * account would then be linked to the first user. The browser gets a random
 * cookie when it starts a link; the request keeps its hash, and the link
 * completes only where the cookie comes back.
 *
 * On a secure site the cookie is SameSite=None, because the IdP posts the
 * Response from its own origin.
 */
final class SamlLinkBinding
{
    public const COOKIE_NAME = 'wppack_saml_link';

    /**
     * @param \Closure(string $name, string $value, array<string, mixed> $options): void|null $cookieWriter
     */
    public function __construct(
        private readonly ?\Closure $cookieWriter = null,
    ) {}

    /**
     * The hash to keep with a new link request.
     */
    public function bind(Request $request): string
    {
        $value = self::cookieValue($request);

        if ($value === null) {
            $value = bin2hex(random_bytes(32));
            $this->writeCookie($value);
        }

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
