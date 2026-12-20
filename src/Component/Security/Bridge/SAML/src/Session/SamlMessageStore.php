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
    public function rememberRequest(string $requestId, ?RememberedRequest $request = null): void
    {
        $request ??= new RememberedRequest();

        $this->transients->set(self::key(self::REQUEST_PREFIX, $requestId), [
            'link_user_id' => $request->linkUserId,
            'browser_binding' => $request->browserBinding,
        ], self::REQUEST_TTL);
    }

    /**
     * What was remembered about the request, or null when it was not sent
     * or was answered already; it cannot be answered again.
     */
    public function consumeRequest(string $requestId): ?RememberedRequest
    {
        $key = self::key(self::REQUEST_PREFIX, $requestId);
        $stored = $this->transients->get($key);

        // Of two Responses answering it at the same time, only the one that
        // deleted it goes on
        if (!\is_array($stored) || !$this->transients->delete($key)) {
            return null;
        }

        return self::remembered($stored);
    }

    /**
     * What was remembered about the request, which stays unanswered: only
     * to tell where a Response that failed should go, never to accept one.
     */
    public function findRequest(string $requestId): ?RememberedRequest
    {
        $stored = $this->transients->get(self::key(self::REQUEST_PREFIX, $requestId));

        return \is_array($stored) ? self::remembered($stored) : null;
    }

    /**
     * @param array<mixed> $stored
     */
    private static function remembered(array $stored): RememberedRequest
    {
        $linkUserId = $stored['link_user_id'] ?? null;
        $browserBinding = $stored['browser_binding'] ?? null;

        return new RememberedRequest(
            \is_int($linkUserId) && $linkUserId > 0 ? $linkUserId : null,
            \is_string($browserBinding) ? $browserBinding : null,
        );
    }

    /**
     * Records an Assertion as used until it expires. False when it was used
     * already: a replay. Two copies posted at the same time can both pass
     * here, but they answer the same request, which only one of them can
     * consume.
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
