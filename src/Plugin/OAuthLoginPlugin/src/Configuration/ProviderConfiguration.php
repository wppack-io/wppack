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

namespace WPPack\Plugin\OAuthLoginPlugin\Configuration;

use WPPack\Component\Security\Authentication\ExistingUserLinking;

/**
 * Value object holding one provider's settings.
 */
final readonly class ProviderConfiguration
{
    /**
     * @param list<string>|null $scopes
     */
    public function __construct(
        public string $name,
        public string $type,
        public string $clientId,
        #[\SensitiveParameter]
        public string $clientSecret,
        public string $label,
        public ?string $tenantId = null,
        public ?string $domain = null,
        public ?string $hostedDomain = null,
        public ?string $discoveryUrl = null,
        public ?array $scopes = null,
        public bool $autoProvision = false,
        public ?string $buttonStyle = null,
        public ExistingUserLinking $linkExistingUsers = ExistingUserLinking::VerifiedEmail,
    ) {}
}
