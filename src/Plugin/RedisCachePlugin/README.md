# wppack/redis-cache-plugin

[![codecov](https://img.shields.io/codecov/c/github/wppack-io/wppack?component=redis_cache_plugin)](https://codecov.io/github/wppack-io/wppack)

WordPress plugin for Redis-based object cache with ElastiCache IAM auth support. Manages the `object-cache.php` drop-in installation and registers cache services into the DI container.

## Architecture

RedisCachePlugin is a thin bootstrap layer on top of provider-agnostic components:

- **Object cache drop-in** (`object-cache.php`) is provided by `wppack/cache`
- **Redis adapter** is provided by `wppack/redis-cache` (`RedisAdapterFactory`)
- **ElastiCache IAM authentication** is provided by `wppack/elasticache-auth`
- **RedisCachePlugin** provides only: plugin bootstrap, drop-in lifecycle management (install/uninstall), configuration (constants, environment variables or a settings page), and DI service registration

## Installation

```bash
composer require wppack/redis-cache-plugin
```

## Requirements

- PHP 8.2+
- WordPress 7.2 or higher
- Redis server (or Amazon ElastiCache / Valkey)
- One of: `ext-redis`, `ext-relay`, or `predis/predis`

## Configuration

Set constants in `wp-config.php` or environment variables, or save the settings at **Settings > Cache** (read only when `CACHE_DSN` is not set elsewhere):

```php
// Required
define('CACHE_DSN', 'redis://127.0.0.1:6379');

// Optional
define('CACHE_PREFIX', 'wp:');              // Key prefix (default: 'wp:')
define('CACHE_MAX_TTL', 86400);             // Max TTL in seconds
define('CACHE_HASH_ALLOPTIONS', true);      // Use Redis HASH for alloptions
define('CACHE_ASYNC_FLUSH', true);           // Use UNLINK instead of DEL
define('CACHE_COMPRESSION', 'zstd');         // 'none', 'zstd', 'lz4', 'lzf'
define('CACHE_REDIS_SERIALIZER', 'igbinary');       // 'none', 'php', 'igbinary', 'msgpack'
define('CACHE_REDIS_CLIENT', 'Predis\Client'); // Client library (default: auto-detected)
define('CACHE_OPTIONS', ['timeout' => 5]);   // Connection options (JSON as an environment variable)
define('CACHE_ENABLED', false);              // Disable drop-in (kill switch)
```

A password goes in the DSN: `redis://:your-password@127.0.0.1:6379`, or `redis://user:your-password@127.0.0.1:6379` for an ACL user.

### ElastiCache IAM Authentication

IAM authentication is enabled via DSN query parameters — no plugin-specific configuration required:

```php
define('CACHE_DSN', 'rediss://my-cluster.xxxxxx.0001.apne1.cache.amazonaws.com:6379?iam_auth=1&iam_region=ap-northeast-1&iam_user_id=my-user');
```

- TLS is required (`rediss://` or `valkeys://` scheme)
- `iam_user_id` is required; `iam_region` is read from the endpoint when omitted
- Give the endpoint that AWS shows, not a CNAME; clusters and serverless caches work too
- `RedisAdapterFactory` detects `iam_auth=1` and uses `ElastiCacheIamTokenGenerator` automatically

### Valkey Support

Amazon ElastiCache Valkey is supported with the `valkeys://` scheme:

```php
define('CACHE_DSN', 'valkeys://my-cluster.xxxxxx.0001.apne1.cache.amazonaws.com:6379?iam_auth=1&iam_region=ap-northeast-1&iam_user_id=my-user');
```

### Kill Switch

On read-only filesystems (Lambda, containers), the drop-in cannot be deleted on plugin deactivation. Set `CACHE_ENABLED` to `false` to disable external cache connections without removing the file:

```php
define('CACHE_ENABLED', false); // Falls back to in-memory cache
```

## Drop-in Management

- **Activation**: Installs `object-cache.php` from `wppack/cache` in `wp-content/` (a symbolic link, or a copy where linking fails), unless one exists
- **Deactivation**: Removes `wp-content/object-cache.php` only if it links to the WPPack file or contains the WPPack signature (`WPPack Object Cache Drop-in`)

## DI Services

The plugin registers the following services into the container when a DSN is configured:

| Service | Description |
|---------|-------------|
| `RedisCacheConfiguration` | Configuration via the `fromEnvironmentOrOptions()` factory |
| `ObjectCache` | References `$GLOBALS['wp_object_cache']` (initialized by the drop-in) |
| `CacheManager` | WordPress cache API wrapper for DI-aware components |

## Documentation

See [full documentation](../../../docs/plugins/redis-cache-plugin.md) for details.

## License

MIT
