<?php

/*
 * This file is part of the WPPack package.
 *
 * (c) Tsuyoshi Tsurushima
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

/**
 * WPPack Object Cache Drop-in
 *
 * Copy this file to wp-content/object-cache.php.
 *
 * Configuration (wp-config.php):
 *   define('CACHE_DSN', 'redis://127.0.0.1:6379');
 *   define('WPPACK_CACHE_PREFIX', 'wp:');              // optional, default 'wp:'
 *   define('WPPACK_CACHE_MAX_TTL', 86400);             // optional, max TTL in seconds
 *   define('WPPACK_CACHE_OPTIONS', ['timeout' => 5]);  // optional
 *   define('WPPACK_CACHE_COMPRESSION', 'zstd');         // optional, 'none' (default), 'zstd', 'lz4', 'lzf'
 *   define('WPPACK_CACHE_ASYNC_FLUSH', true);           // optional, default false — use UNLINK instead of DEL
 *   define('WPPACK_CACHE_REDIS_SERIALIZER', 'igbinary');      // optional, 'none' (default), 'php', 'igbinary', 'msgpack'
 *   define('WPPACK_CACHE_ENABLED', false);              // optional, disable drop-in (kill switch)
 *
 * An environment variable of the same name stands in for each constant but
 * WPPACK_CACHE_OPTIONS and WPPACK_CACHE_ENABLED. With no CACHE_DSN in either,
 * the settings saved on the settings page of the Redis Cache plugin are read
 * from the database.
 *
 * @package wppack/cache
 */

declare(strict_types=1);

use WPPack\Component\Cache\Adapter\Adapter;
use WPPack\Component\Cache\Adapter\AdapterInterface;
use WPPack\Component\Cache\DropInSettings;
use WPPack\Component\Cache\ObjectCache;
use WPPack\Component\Cache\ObjectCacheConfig;
use WPPack\Component\Cache\Strategy\AllOptionsHashStrategy;
use WPPack\Component\Cache\Strategy\NotOptionsHashStrategy;
use WPPack\Component\Cache\Strategy\SiteNotOptionsHashStrategy;
use WPPack\Component\Cache\Strategy\SiteOptionsHashStrategy;

// Locate and load Composer autoloader.
// Wrapped in an IIFE to avoid leaking variables into the global scope.
(static function (): void {
    $candidates = [
        // Plugin standalone install
        WP_CONTENT_DIR . '/plugins/wppack-redis-cache/vendor/autoload.php',
        WP_CONTENT_DIR . '/mu-plugins/wppack-redis-cache/vendor/autoload.php',
        // Standard WordPress layout
        ABSPATH . 'vendor/autoload.php',
        // Bedrock / project root
        \dirname(ABSPATH) . '/vendor/autoload.php',
    ];

    foreach ($candidates as $autoload) {
        if (file_exists($autoload)) {
            require_once $autoload;

            return;
        }
    }
})();

/**
 * Initialize the object cache.
 */
function wp_cache_init(): void
{
    // Kill switch: define('WPPACK_CACHE_ENABLED', false) to disable
    if (\defined('WPPACK_CACHE_ENABLED') && !WPPACK_CACHE_ENABLED) {
        $GLOBALS['wp_object_cache'] = new ObjectCache(null);

        return;
    }

    // Constants, then environment variables, then the settings saved on the
    // settings page of the Redis Cache plugin
    $settings = DropInSettings::resolve(static fn(): array => isset($GLOBALS['wpdb']) && $GLOBALS['wpdb'] instanceof \wpdb
        ? DropInSettings::savedIn($GLOBALS['wpdb'])
        : []);

    $adapter = null;

    if ($settings->dsn !== null) {
        try {
            $options = \defined('WPPACK_CACHE_OPTIONS') ? WPPACK_CACHE_OPTIONS : [];
            $options['key_prefix'] ??= $settings->prefix;
            if ($settings->asyncFlush) {
                $options['async_flush'] = true;
            }
            if ($settings->compression !== 'none') {
                $options['compression'] = $settings->compression;
            }
            if ($settings->clientLibrary !== '') {
                $options['class'] = $settings->clientLibrary;
            }
            $adapter = Adapter::fromDsn($settings->dsn, $options);

            if (!$adapter->isAvailable()) {
                $adapter = null;
            }
        } catch (\Throwable) {
            $adapter = null;
        }
    }

    $hashStrategies = [];
    if ($settings->hashAlloptions) {
        $hashStrategies[] = new AllOptionsHashStrategy();
        $hashStrategies[] = new NotOptionsHashStrategy();
        $hashStrategies[] = new SiteOptionsHashStrategy();
        $hashStrategies[] = new SiteNotOptionsHashStrategy();
    }

    $config = new ObjectCacheConfig(
        prefix: $settings->prefix,
        hashStrategies: $hashStrategies,
        maxTtl: $settings->maxTtl,
        serializer: $settings->serializer,
    );

    $GLOBALS['wp_object_cache'] = new ObjectCache($adapter, $config);
}

/**
 * @return ObjectCache
 */
function wp_cache_instance(): ObjectCache
{
    return $GLOBALS['wp_object_cache'];
}

function wp_cache_get(string $key, string $group = '', bool $force = false, bool &$found = false): mixed
{
    return wp_cache_instance()->get($key, $group, $force, $found);
}

/**
 * @param list<string> $keys
 * @return array<string, mixed>
 */
function wp_cache_get_multiple(array $keys, string $group = '', bool $force = false): array
{
    $result = wp_cache_instance()->getMultiple($keys, $group, $force);
    // ObjectCache::getMultiple keys can be int (numeric-string PHP cast).
    // WP's wp_cache_get_multiple contract is array<string, mixed>; stringify
    // keys to match while preserving values.
    $stringKeyed = [];
    foreach ($result as $key => $value) {
        $stringKeyed[(string) $key] = $value;
    }

    return $stringKeyed;
}

function wp_cache_set(string $key, mixed $data, string $group = '', int $expire = 0): bool
{
    return wp_cache_instance()->set($key, $data, $group, $expire);
}

/**
 * @param array<string, mixed> $data
 * @return array<string, bool>
 */
function wp_cache_set_multiple(array $data, string $group = '', int $expire = 0): array
{
    $result = wp_cache_instance()->setMultiple($data, $group, $expire);
    $stringKeyed = [];
    foreach ($result as $key => $value) {
        $stringKeyed[(string) $key] = $value;
    }

    return $stringKeyed;
}

function wp_cache_add(string $key, mixed $data, string $group = '', int $expire = 0): bool
{
    return wp_cache_instance()->add($key, $data, $group, $expire);
}

/**
 * @param array<string, mixed> $data
 * @return array<string, bool>
 */
function wp_cache_add_multiple(array $data, string $group = '', int $expire = 0): array
{
    $results = [];
    foreach (wp_cache_instance()->addMultiple($data, $group, $expire) as $key => $ok) {
        $results[(string) $key] = $ok;
    }

    return $results;
}

function wp_cache_replace(string $key, mixed $data, string $group = '', int $expire = 0): bool
{
    return wp_cache_instance()->replace($key, $data, $group, $expire);
}

function wp_cache_delete(string $key, string $group = ''): bool
{
    return wp_cache_instance()->delete($key, $group);
}

/**
 * @param list<string> $keys
 * @return array<string, bool>
 */
function wp_cache_delete_multiple(array $keys, string $group = ''): array
{
    $result = wp_cache_instance()->deleteMultiple($keys, $group);
    $stringKeyed = [];
    foreach ($result as $key => $value) {
        $stringKeyed[(string) $key] = $value;
    }

    return $stringKeyed;
}

function wp_cache_incr(string $key, int $offset = 1, string $group = ''): int|false
{
    return wp_cache_instance()->increment($key, $offset, $group);
}

function wp_cache_decr(string $key, int $offset = 1, string $group = ''): int|false
{
    return wp_cache_instance()->decrement($key, $offset, $group);
}

function wp_cache_flush(): bool
{
    return wp_cache_instance()->flush();
}

function wp_cache_flush_group(string $group): bool
{
    return wp_cache_instance()->flushGroup($group);
}

function wp_cache_flush_runtime(): bool
{
    return wp_cache_instance()->flushRuntime();
}

function wp_cache_supports(string $feature): bool
{
    return wp_cache_instance()->supports($feature);
}

/**
 * @param string|list<string> $groups
 */
function wp_cache_add_global_groups(string|array $groups): void
{
    $groups = (array) $groups;
    wp_cache_instance()->addGlobalGroups($groups);
}

/**
 * @param string|list<string> $groups
 */
function wp_cache_add_non_persistent_groups(string|array $groups): void
{
    $groups = (array) $groups;
    wp_cache_instance()->addNonPersistentGroups($groups);
}

function wp_cache_switch_to_blog(int $blogId): void
{
    wp_cache_instance()->switchToBlog($blogId);
}

function wp_cache_close(): bool
{
    wp_cache_instance()->close();

    return true;
}
