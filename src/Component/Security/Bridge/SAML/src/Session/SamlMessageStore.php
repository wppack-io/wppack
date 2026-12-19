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

use WPPack\Component\Transient\SiteTransientManager;

/**
 * The AuthnRequests this SP is waiting on and the Assertions it has used.
 *
 * Kept for the network: on a multisite a login may start on any site and the
 * Response arrives at the main site's ACS. Each request has its own key, so
 * logins running at the same time do not overwrite each other.
 */
final readonly class SamlMessageStore
{
    private const REQUEST_PREFIX = '_wppack_saml_req_';
    private const ASSERTION_PREFIX = '_wppack_saml_used_';
    private const REQUEST_TTL = 600;

    public function __construct(
        private SiteTransientManager $transients = new SiteTransientManager(),
    ) {}

    /**
     * An AuthnRequest was sent: a Response may answer it once.
     */
    public function rememberRequest(string $requestId): void
    {
        $this->transients->set(self::key(self::REQUEST_PREFIX, $requestId), 1, self::REQUEST_TTL);
    }

    /**
     * Whether the request was sent and not yet answered; it cannot be
     * answered again.
     */
    public function consumeRequest(string $requestId): bool
    {
        $key = self::key(self::REQUEST_PREFIX, $requestId);
        $known = $this->transients->get($key) !== false;
        $this->transients->delete($key);

        return $known;
    }

    /**
     * Records an Assertion as used until it expires. False when it was used
     * already: a replay.
     */
    public function useAssertion(string $assertionId, int $expiresAt): bool
    {
        $key = self::key(self::ASSERTION_PREFIX, $assertionId);

        if ($this->transients->get($key) !== false) {
            return false;
        }

        $this->transients->set($key, 1, max(60, $expiresAt - time()));

        return true;
    }

    private static function key(string $prefix, string $id): string
    {
        // Transient names are at most 167 characters; the IDs are the IdP's.
        return $prefix . hash('sha256', $id);
    }
}
