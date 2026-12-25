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

namespace WPPack\Component\Cache;

/**
 * The settings of the object cache drop-in.
 *
 * Each setting is read from its constant, then from the environment variable
 * of the same name, then from the settings saved on the settings page of the
 * Redis Cache plugin. The saved settings are read only when the DSN is
 * neither a constant nor an environment variable: a DSN given there leaves
 * the page read-only.
 *
 * The drop-in runs before WordPress can read options, so it reads the saved
 * settings straight from the database with savedIn().
 */
final readonly class DropInSettings
{
    public const OPTION_NAME = 'wppack_redis_cache';

    public function __construct(
        public ?string $dsn = null,
        public string $prefix = 'wp:',
        public ?int $maxTtl = null,
        public bool $hashAlloptions = false,
        public bool $asyncFlush = false,
        public string $compression = 'none',
        public string $serializer = 'none',
        public string $clientLibrary = '',
    ) {}

    /**
     * @param \Closure(): array<string, mixed> $saved Gives the saved settings; called at most once
     */
    public static function resolve(\Closure $saved): self
    {
        $dsn = self::string('CACHE_DSN');
        $stored = [];

        if ($dsn === null) {
            $stored = $saved();
            $dsn = isset($stored['dsn']) && \is_string($stored['dsn']) && $stored['dsn'] !== '' ? $stored['dsn'] : null;

            if ($dsn === null) {
                $stored = [];
            }
        }

        $maxTtl = self::string('WPPACK_CACHE_MAX_TTL') ?? self::storedString($stored, 'maxTtl');

        return new self(
            dsn: $dsn,
            prefix: self::string('WPPACK_CACHE_PREFIX') ?? self::storedString($stored, 'prefix') ?? 'wp:',
            maxTtl: $maxTtl !== null && is_numeric($maxTtl) ? (int) $maxTtl : null,
            hashAlloptions: self::bool('WPPACK_CACHE_HASH_ALLOPTIONS') ?? self::storedBool($stored, 'hashAlloptions') ?? false,
            asyncFlush: self::bool('WPPACK_CACHE_ASYNC_FLUSH') ?? self::storedBool($stored, 'asyncFlush') ?? false,
            compression: self::string('WPPACK_CACHE_COMPRESSION') ?? self::storedString($stored, 'compression') ?? 'none',
            serializer: self::string('WPPACK_CACHE_REDIS_SERIALIZER') ?? self::storedString($stored, 'serializer') ?? 'none',
            clientLibrary: self::string('WPPACK_CACHE_REDIS_CLIENT') ?? self::storedString($stored, 'clientLibrary') ?? '',
        );
    }

    /**
     * The kill switch WPPACK_CACHE_ENABLED.
     */
    public static function isEnabled(): bool
    {
        return self::bool('WPPACK_CACHE_ENABLED') ?? true;
    }

    /**
     * WPPACK_CACHE_OPTIONS: an array as a constant, JSON as an environment
     * variable.
     *
     * @return array<string, mixed>
     */
    public static function options(): array
    {
        $options = \defined('WPPACK_CACHE_OPTIONS') ? \constant('WPPACK_CACHE_OPTIONS') : json_decode(self::env('WPPACK_CACHE_OPTIONS') ?? '[]', true);
        if (!\is_array($options)) {
            trigger_error('WPPACK_CACHE_OPTIONS has to be an array, or a JSON object as an environment variable. It is ignored.', \E_USER_WARNING);
        }

        return \is_array($options) ? $options : [];
    }

    /**
     * Reads the saved settings from the database: on a multisite, those of the
     * main network, as the cache serves the whole installation.
     *
     * @return array<string, mixed>
     */
    public static function savedIn(\wpdb $wpdb): array
    {
        $suppressed = $wpdb->suppress_errors(true);

        try {
            if (is_multisite()) {
                $network = \defined('PRIMARY_NETWORK_ID')
                    ? (string) (int) \constant('PRIMARY_NETWORK_ID')
                    : "(SELECT MIN(id) FROM {$wpdb->site})";
                $value = $wpdb->get_var($wpdb->prepare(
                    "SELECT meta_value FROM {$wpdb->sitemeta} WHERE site_id = {$network} AND meta_key = %s LIMIT 1",
                    self::OPTION_NAME,
                ));
            } else {
                $value = $wpdb->get_var($wpdb->prepare(
                    "SELECT option_value FROM {$wpdb->options} WHERE option_name = %s LIMIT 1",
                    self::OPTION_NAME,
                ));
            }
        } finally {
            $wpdb->suppress_errors($suppressed);
        }

        if (!\is_string($value) || !is_serialized($value)) {
            return [];
        }

        $saved = @unserialize($value, ['allowed_classes' => false]);

        if (!\is_array($saved)) {
            return [];
        }

        /** @var array<string, mixed> $saved */
        return $saved;
    }

    private static function string(string $name): ?string
    {
        if (\defined($name)) {
            $value = \constant($name);

            return is_scalar($value) && (string) $value !== '' ? (string) $value : null;
        }

        return self::env($name);
    }

    private static function bool(string $name): ?bool
    {
        if (\defined($name)) {
            return (bool) \constant($name);
        }

        $value = self::env($name);

        return $value !== null ? \in_array(strtolower($value), ['1', 'true', 'yes', 'on'], true) : null;
    }

    private static function env(string $name): ?string
    {
        $value = $_ENV[$name] ?? getenv($name);

        return \is_string($value) && $value !== '' ? $value : null;
    }

    /**
     * @param array<string, mixed> $stored
     */
    private static function storedString(array $stored, string $key): ?string
    {
        $value = $stored[$key] ?? null;

        return is_scalar($value) && (string) $value !== '' ? (string) $value : null;
    }

    /**
     * @param array<string, mixed> $stored
     */
    private static function storedBool(array $stored, string $key): ?bool
    {
        $value = $stored[$key] ?? null;

        if (\is_bool($value)) {
            return $value;
        }

        return is_scalar($value) ? \in_array(strtolower((string) $value), ['1', 'true', 'yes', 'on'], true) : null;
    }
}
