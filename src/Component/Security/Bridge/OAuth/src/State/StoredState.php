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

final readonly class StoredState
{
    public function __construct(
        private string $nonce,
        private ?string $codeVerifier = null,
        private ?string $returnTo = null,
        private int $createdAt = 0,
        private ?string $browserBinding = null,
        private ?int $linkUserId = null,
    ) {}

    /**
     * The logged-in user who started this request to link the identity to
     * their account; null for a login.
     */
    public function getLinkUserId(): ?int
    {
        return $this->linkUserId;
    }

    public function getNonce(): string
    {
        return $this->nonce;
    }

    public function getCodeVerifier(): ?string
    {
        return $this->codeVerifier;
    }

    public function getReturnTo(): ?string
    {
        return $this->returnTo;
    }

    /**
     * The hash of the binding cookie of the browser that started the login.
     */
    public function getBrowserBinding(): ?string
    {
        return $this->browserBinding;
    }

    public function getCreatedAt(): int
    {
        return $this->createdAt;
    }

    public function isExpired(int $ttl = 600): bool
    {
        return time() >= ($this->createdAt + $ttl);
    }

    public static function create(
        string $nonce,
        ?string $codeVerifier = null,
        ?string $returnTo = null,
        ?string $browserBinding = null,
        ?int $linkUserId = null,
    ): self {
        return new self(
            nonce: $nonce,
            codeVerifier: $codeVerifier,
            returnTo: $returnTo,
            createdAt: time(),
            browserBinding: $browserBinding,
            linkUserId: $linkUserId,
        );
    }
}
