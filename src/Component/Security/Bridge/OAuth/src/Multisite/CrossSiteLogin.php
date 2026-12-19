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

namespace WPPack\Component\Security\Bridge\OAuth\Multisite;

/**
 * A cross-site token that was verified: the user to log in, or, for a link,
 * the user to link and the provider's subject and claims, to link only now
 * that the browser that started it presented the token.
 */
final readonly class CrossSiteLogin
{
    /**
     * @param array<string, mixed> $linkClaims
     */
    public function __construct(
        public int $userId,
        public ?string $linkSubject = null,
        public array $linkClaims = [],
    ) {}

    public function isLink(): bool
    {
        return $this->linkSubject !== null;
    }
}
