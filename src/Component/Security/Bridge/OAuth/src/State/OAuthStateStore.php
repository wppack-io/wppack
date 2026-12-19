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

use WPPack\Component\Transient\SiteTransientManager;

/**
 * Pending authorization requests, one key per state.
 *
 * Kept for the network: on a multisite a login may start on any site and
 * the callback arrives at the main site.
 */
final class OAuthStateStore
{
    private const TRANSIENT_PREFIX = '_wppack_oauth_state_';
    private const DEFAULT_TTL = 600;

    public function __construct(
        private readonly SiteTransientManager $transientManager = new SiteTransientManager(),
    ) {}

    public function store(string $state, StoredState $storedState): void
    {
        $this->transientManager->set(self::TRANSIENT_PREFIX . hash('sha256', $state), [
            'nonce' => $storedState->getNonce(),
            'code_verifier' => $storedState->getCodeVerifier(),
            'return_to' => $storedState->getReturnTo(),
            'created_at' => $storedState->getCreatedAt(),
            'browser_binding' => $storedState->getBrowserBinding(),
            'link_user_id' => $storedState->getLinkUserId(),
        ], self::DEFAULT_TTL);
    }

    public function retrieve(string $state): ?StoredState
    {
        $hashedKey = self::TRANSIENT_PREFIX . hash('sha256', $state);

        $data = $this->transientManager->get($hashedKey);

        // One-time use: of two callbacks presenting it at the same time,
        // only the one that deleted it goes on
        if (!\is_array($data) || !$this->transientManager->delete($hashedKey)) {
            return null;
        }

        $storedState = new StoredState(
            nonce: (string) ($data['nonce'] ?? ''),
            codeVerifier: isset($data['code_verifier']) ? (string) $data['code_verifier'] : null,
            returnTo: isset($data['return_to']) ? (string) $data['return_to'] : null,
            createdAt: (int) ($data['created_at'] ?? 0),
            browserBinding: isset($data['browser_binding']) ? (string) $data['browser_binding'] : null,
            linkUserId: isset($data['link_user_id']) ? (int) $data['link_user_id'] : null,
        );

        if ($storedState->isExpired(self::DEFAULT_TTL)) {
            return null;
        }

        return $storedState;
    }
}
