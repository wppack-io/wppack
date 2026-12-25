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

namespace WPPack\Plugin\RedisCachePlugin\Configuration;

use WPPack\Component\Cache\DropInSettings;
use WPPack\Component\Env\Env;

final readonly class RedisCacheConfiguration
{
    public const OPTION_NAME = DropInSettings::OPTION_NAME;

    public const MASKED_VALUE = '********';

    public function __construct(
        public string $dsn,
        public string $prefix = 'wp:',
        public ?int $maxTtl = null,
        public bool $hashAlloptions = false,
        public bool $asyncFlush = false,
        public string $compression = 'none',
        public string $serializer = 'none',
    ) {}

    public static function fromEnvironment(): self
    {
        return new self(
            dsn: Env::string('CACHE_DSN') ?? throw new \RuntimeException('CACHE_DSN is not configured.'),
            prefix: Env::string('WPPACK_CACHE_PREFIX') ?? 'wp:',
            maxTtl: Env::int('WPPACK_CACHE_MAX_TTL'),
            hashAlloptions: Env::bool('WPPACK_CACHE_HASH_ALLOPTIONS') ?? false,
            asyncFlush: Env::bool('WPPACK_CACHE_ASYNC_FLUSH') ?? false,
            compression: Env::string('WPPACK_CACHE_COMPRESSION') ?? 'none',
            serializer: Env::string('WPPACK_CACHE_REDIS_SERIALIZER') ?? 'none',
        );
    }

    /**
     * Reads each setting as the object cache drop-in does: its constant, then
     * its environment variable, then the saved settings.
     */
    public static function fromEnvironmentOrOptions(): self
    {
        $settings = DropInSettings::resolve(self::saved(...));

        if ($settings->dsn === null) {
            throw new \RuntimeException('CACHE_DSN is not configured.');
        }

        return new self(
            dsn: $settings->dsn,
            prefix: $settings->prefix,
            maxTtl: $settings->maxTtl,
            hashAlloptions: $settings->hashAlloptions,
            asyncFlush: $settings->asyncFlush,
            compression: $settings->compression,
            serializer: $settings->serializer,
        );
    }

    public static function hasConfiguration(): bool
    {
        return DropInSettings::resolve(self::saved(...))->dsn !== null;
    }

    /**
     * The saved settings. On a multisite they are those of the main network,
     * as the object cache serves the whole installation.
     *
     * @return array<string, mixed>
     */
    public static function saved(): array
    {
        $raw = get_network_option(get_main_network_id(), self::OPTION_NAME, []);

        if (!\is_array($raw)) {
            return [];
        }

        /** @var array<string, mixed> $raw */
        return $raw;
    }
}
