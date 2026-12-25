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

namespace WPPack\Plugin\ScimPlugin\Configuration;

use WPPack\Component\Env\Env;

final readonly class ScimConfiguration
{
    public const OPTION_NAME = 'wppack_scim';

    public const MASKED_VALUE = '********';

    public function __construct(
        #[\SensitiveParameter]
        public string $bearerToken,
        public bool $autoProvision = true,
        public string $defaultRole = 'subscriber',
        public bool $allowGroupManagement = true,
        public bool $allowUserDeletion = false,
        public int $maxResults = 100,
    ) {}

    public static function fromEnvironment(): self
    {
        return new self(
            bearerToken: Env::string('SCIM_BEARER_TOKEN') ?? throw new \RuntimeException('SCIM_BEARER_TOKEN is not configured.'),
            autoProvision: Env::bool('SCIM_AUTO_PROVISION') ?? true,
            defaultRole: Env::string('SCIM_DEFAULT_ROLE') ?? 'subscriber',
            allowGroupManagement: Env::bool('SCIM_ALLOW_GROUP_MANAGEMENT') ?? true,
            allowUserDeletion: Env::bool('SCIM_ALLOW_USER_DELETION') ?? false,
            maxResults: self::resolveInt('SCIM_MAX_RESULTS', null, 100),
        );
    }

    /**
     * Load from constants → environment variables → wp_options → defaults.
     */
    public static function fromEnvironmentOrOptions(): self
    {
        $configuration = self::current();
        if ($configuration->bearerToken === '') {
            throw new \RuntimeException('SCIM_BEARER_TOKEN is not configured.');
        }

        return $configuration;
    }

    /**
     * The settings in force, with an empty token when none is configured.
     */
    public static function current(): self
    {
        // A network option: on a network the settings are the network's, which
        // a site's administrator may not change. A single site keeps them in
        // its options.
        $raw = get_site_option(self::OPTION_NAME, []);
        $saved = \is_array($raw) ? $raw : [];

        return new self(
            bearerToken: self::resolveString('SCIM_BEARER_TOKEN', $saved['bearerToken'] ?? '', ''),
            autoProvision: self::resolveBool('SCIM_AUTO_PROVISION', $saved['autoProvision'] ?? null, true),
            defaultRole: self::resolveString('SCIM_DEFAULT_ROLE', $saved['defaultRole'] ?? null, 'subscriber'),
            allowGroupManagement: self::resolveBool('SCIM_ALLOW_GROUP_MANAGEMENT', $saved['allowGroupManagement'] ?? null, true),
            allowUserDeletion: self::resolveBool('SCIM_ALLOW_USER_DELETION', $saved['allowUserDeletion'] ?? null, false),
            maxResults: self::resolveInt('SCIM_MAX_RESULTS', $saved['maxResults'] ?? null, 100),
        );
    }

    /**
     * Check if a valid token is configured (from any source).
     */
    public static function hasToken(): bool
    {
        if (Env::string('SCIM_BEARER_TOKEN') !== null) {
            return true;
        }

        // A network option: on a network the settings are the network's, which
        // a site's administrator may not change. A single site keeps them in
        // its options.
        $raw = get_site_option(self::OPTION_NAME, []);
        $saved = \is_array($raw) ? $raw : [];

        return isset($saved['bearerToken']) && $saved['bearerToken'] !== '';
    }

    private static function resolveString(string $name, mixed $saved, string $default): string
    {
        return Env::string($name) ?? (\is_string($saved) && $saved !== '' ? $saved : $default);
    }

    private static function resolveBool(string $name, mixed $saved, bool $default): bool
    {
        return Env::bool($name) ?? filter_var($saved ?? $default, \FILTER_VALIDATE_BOOLEAN);
    }

    private static function resolveInt(string $name, mixed $saved, int $default): int
    {
        return max(1, min(1000, Env::int($name) ?? (int) ($saved ?? $default)));
    }
}
