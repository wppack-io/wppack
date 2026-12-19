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

/**
 * What the SP remembered about an AuthnRequest it sent: whether it links an
 * account to a logged-in user, and the browser that started the link.
 */
final readonly class RememberedRequest
{
    public function __construct(
        public ?int $linkUserId = null,
        public ?string $browserBinding = null,
    ) {}

    public function isLink(): bool
    {
        return $this->linkUserId !== null;
    }
}
