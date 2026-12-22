# RedisCachePlugin

English | [日本語](../ja/plugins/redis-cache-plugin.md)

A plugin that runs the WordPress object cache on a Redis backend. It manages the installation of the `object-cache.php` drop-in of `wppack/cache` and registers the `ObjectCache` / `CacheManager` services in the DI container. It also supports ElastiCache IAM authentication.

## Overview

RedisCachePlugin is a thin integration layer of `wppack/cache` and `wppack/redis-cache`:

- **Drop-in management**: Installs `object-cache.php` in `wp-content/` when the plugin is activated and removes it when deactivated
- **Configuration**: Set up the Redis connection with `CACHE_DSN` as a constant or environment variable, or on the settings page
- **DI service registration**: Registers `ObjectCache`, `CacheManager` and `RedisCacheConfiguration` in the container
- **ElastiCache IAM authentication**: Enabled by DSN query parameters

## Architecture

### Packages

```
wppack/cache                ← Object cache foundation (ObjectCache, AdapterInterface, drop-in)
    ↑
wppack/redis-cache          ← Redis adapters (RedisAdapterFactory, RedisAdapter)
    ↑
wppack/elasticache-auth     ← ElastiCache IAM token generation
    ↑
wppack/redis-cache-plugin   ← WordPress integration (drop-in management, configuration, DI)
```

### Layers

```
src/Plugin/RedisCachePlugin/
├── wppack-redis-cache.php                        ← Bootstrap (Kernel::registerPlugin)
├── src/
│   ├── RedisCachePlugin.php                      ← PluginInterface implementation
│   ├── Admin/
│   │   ├── RedisCacheSettingsPage.php            ← Settings page
│   │   └── RedisCacheSettingsController.php      ← Settings REST API
│   ├── Configuration/
│   │   └── RedisCacheConfiguration.php           ← Settings VO (CACHE_DSN or the saved settings)
│   └── DependencyInjection/
│       └── RedisCachePluginServiceProvider.php    ← Service registration
└── tests/
```

### Object cache flow

```
┌─ WordPress startup ───────────────────────────┐
│                                                │
│  wp-content/object-cache.php                   │
│    → Composer autoloader                       │
│    → DropInSettings gets the DSN and settings  │
│    → Adapter::fromDsn($dsn)                    │
│      → RedisAdapter (ext-redis)                │
│        / RelayAdapter / PredisAdapter          │
│    → new ObjectCache($adapter, $config)        │
│    → $GLOBALS['wp_object_cache'] = $objectCache│
│                                                │
└────────────────────────────────────────────────┘
            ↓ WordPress cache API
┌─ Cache operations ────────────────────────────┐
│                                                │
│  wp_cache_get/set/delete/flush()               │
│    → ObjectCache->get/set/delete/flush()       │
│      → RedisAdapter->get/set/delete/flush()    │
│        → Redis server                          │
│                                                │
└────────────────────────────────────────────────┘
```

When Redis cannot be reached, or there is no DSN, the drop-in raises no error and works as an in-memory cache that lasts only for the request.

## Dependencies

| Package | Purpose |
|-----------|------|
| wppack/cache | Object cache foundation (ObjectCache, ObjectCacheConfig, drop-in) |
| wppack/redis-cache | Redis adapters (RedisAdapterFactory, RedisAdapter) |
| wppack/elasticache-auth | ElastiCache IAM authentication (ElastiCacheIamTokenGenerator) |
| wppack/dependency-injection | DI container |
| wppack/kernel | Plugin bootstrap (PluginInterface) |
| wppack/hook | WordPress hook integration |
| wppack/admin, wppack/rest, wppack/role, wppack/site, wppack/http-foundation, wppack/dsn | Settings page and settings REST API |

You also need one of ext-redis, ext-relay or `predis/predis`. If several are available, they are chosen in this order.

To choose DynamoDB, Memcached or APCu on the settings page, you need `wppack/dynamodb-cache`, `wppack/memcached-cache` or `wppack/apcu-cache` respectively.

## Namespace

```
WPPack\Plugin\RedisCachePlugin\
```

## Configuration

Enable Redis by defining `CACHE_DSN` as a constant or environment variable, or by saving it on the settings page.

```php
// wp-config.php

// Required: Redis connection DSN
define('CACHE_DSN', 'redis://127.0.0.1:6379');

// Optional
define('WPPACK_CACHE_PREFIX', 'wp:');              // Key prefix (default: 'wp:')
define('WPPACK_CACHE_MAX_TTL', 86400);             // Maximum TTL (seconds; also applied to entries that never expire)
define('WPPACK_CACHE_HASH_ALLOPTIONS', true);      // Manage alloptions as a Redis HASH
define('WPPACK_CACHE_ASYNC_FLUSH', true);           // Use UNLINK instead of DEL
define('WPPACK_CACHE_COMPRESSION', 'zstd');         // Compression: 'none', 'zstd', 'lz4', 'lzf'
define('WPPACK_CACHE_REDIS_CLIENT', 'Predis\Client'); // Client: 'Redis', 'RedisCluster', 'Relay\Relay', 'Relay\Cluster', 'Predis\Client' (default: auto-detected)
define('WPPACK_CACHE_OPTIONS', ['timeout' => 5]);   // Connection options (take precedence over the DSN query parameters)
define('WPPACK_CACHE_ENABLED', false);              // Disable the drop-in (kill switch)
```

`WPPACK_CACHE_REDIS_SERIALIZER` (Serializer on the settings page) can be `igbinary` or `msgpack` if the PHP extension of that name is loaded; otherwise values are stored with PHP `serialize()`. Each value records its format, so the cache does not have to be flushed when you change this.

### Where settings are read from

The drop-in reads each setting in this order, and the services of the plugin do the same:

1. The constant (`define` in `wp-config.php`)
2. The environment variable of the same name (`WPPACK_CACHE_OPTIONS` and `WPPACK_CACHE_ENABLED` are constants only)
3. The settings saved on the settings page

The settings saved on the settings page are read only when `CACHE_DSN` is neither a constant nor an environment variable. With the DSN given by a constant or environment variable, the settings page is read-only. Other items given by a constant or environment variable cannot be changed on the page either.

The drop-in runs before WordPress can read options, so it reads the saved settings straight from the database. Using saved settings therefore adds one query to every request.

### Multisite

There is one object cache for the whole installation, so the settings are saved as a network option of the main network. The settings page is in the network admin, and changing the settings requires the `manage_network_options` capability. Administrators of a single site cannot change them.

Settings saved in per-site options by an earlier version are not read. Save them again on the settings page.

### Settings page

The page is at **Settings > Cache** in the admin. You can save the connection (Redis Standalone / Cluster / Sentinel, with or without TLS, or a DSN entered directly) and the options, and check that it works with "Test Connection". The settings are saved in the `wppack_redis_cache` option.

| Method | Endpoint | Description |
|---------|--------------|------|
| GET | `/wppack/v1/cache/settings` | Gets the current settings |
| POST | `/wppack/v1/cache/settings` | Saves the settings |
| POST | `/wppack/v1/cache/test` | Checks writing to and reading from the cache |

### DSN format

| Scheme | Description |
|---------|------|
| `redis://` | Redis (no TLS) |
| `rediss://` | Redis (TLS) |
| `valkey://` | Valkey (no TLS) |
| `valkeys://` | Valkey (TLS) |

```php
// Password (URL-encode symbols; redis://your-password@... works too)
define('CACHE_DSN', 'redis://:your-password@127.0.0.1:6379');

// ACL user (Redis 6 or higher)
define('CACHE_DSN', 'redis://user:your-password@127.0.0.1:6379');

// Database number
define('CACHE_DSN', 'redis://127.0.0.1:6379/2');

// Cluster
define('CACHE_DSN', 'redis:?host[node1:6379]&host[node2:6379]&redis_cluster=1');

// Sentinel
define('CACHE_DSN', 'redis:?host[sentinel1:26379]&host[sentinel2:26379]&redis_sentinel=mymaster');
```

For the other options, see [Redis Cache Bridge](../components/cache/redis-cache.md#dsn-options).

### ElastiCache IAM authentication

Enable IAM authentication with DSN query parameters:

```php
define('CACHE_DSN', 'rediss://my-cluster.xxxxxx.0001.apne1.cache.amazonaws.com:6379?iam_auth=1&iam_region=ap-northeast-1&iam_user_id=my-user');
```

How IAM authentication works:

1. `RedisAdapterFactory` detects `iam_auth=1`
2. It creates an `ElastiCacheIamTokenGenerator`
3. `createProvider()` creates the credential_provider closure for the cache that the endpoint belongs to
4. `resolveAuth()` of the adapter gets the user and a token when connecting

- TLS is required (`rediss://` / `valkeys://`)
- `iam_user_id` is required. ElastiCache requires the user ID and the user name of an IAM user to be the same
- `iam_region` can be omitted: it is read from the endpoint (`apne1` is `ap-northeast-1`)
- A new token is created for each connection (a token is valid for 15 minutes)
- Give the endpoint that AWS shows (`...cache.amazonaws.com`): the token is signed for the name of the cache, which is read from it. Another host name (CNAME) cannot be used
- It works with replication groups, clusters (`host[...]&redis_cluster=1`) and serverless caches
- AWS credentials are looked up in the standard order, such as an IAM role or environment variables. An access key can also be given on the settings page or with `iam_access_key` / `iam_secret_key`

## Main classes

### RedisCachePlugin

Implementation of `PluginInterface`. It is registered with `Kernel::registerPlugin()`.

```php
namespace WPPack\Plugin\RedisCachePlugin;

final class RedisCachePlugin extends AbstractPlugin
{
    public function register(ContainerBuilder $builder): void;
    public function getCompilerPasses(): array;  // RegisterHookSubscribersPass
    public function boot(Container $container): void;  // Registers the settings page and the settings REST API
    public function onActivate(): void;          // Installs object-cache.php and flushes the cache
    public function onDeactivate(): void;        // Flushes the cache and removes object-cache.php (only the one made by WPPack)
}
```

### Configuration\RedisCacheConfiguration

Settings VO. It supports PHP constants, environment variables and the saved settings.

```php
namespace WPPack\Plugin\RedisCachePlugin\Configuration;

final readonly class RedisCacheConfiguration
{
    public function __construct(
        public string $dsn,              // CACHE_DSN (required)
        public string $prefix = 'wp:',   // WPPACK_CACHE_PREFIX
        public ?int $maxTtl = null,      // WPPACK_CACHE_MAX_TTL
        public bool $hashAlloptions = false,  // WPPACK_CACHE_HASH_ALLOPTIONS
        public bool $asyncFlush = false,      // WPPACK_CACHE_ASYNC_FLUSH
        public string $compression = 'none',  // WPPACK_CACHE_COMPRESSION
        public string $serializer = 'none',   // WPPACK_CACHE_REDIS_SERIALIZER
    );

    public static function fromEnvironment(): self;
    public static function fromEnvironmentOrOptions(): self;
    public static function hasConfiguration(): bool;
    public static function saved(): array;
}
```

### DependencyInjection\RedisCachePluginServiceProvider

DI service provider. The services of the settings page are always registered; the following are registered only when a DSN is configured:

| Service | Description |
|---------|------|
| `RedisCacheConfiguration` | Reads the settings with the `fromEnvironmentOrOptions()` factory |
| `ObjectCache` | Factory that returns `$GLOBALS['wp_object_cache']` (already initialized by the drop-in) |
| `CacheManager` | Wrapper of the WordPress cache API |

## Drop-in management

The `wp-content/object-cache.php` drop-in is required for the Redis backend to work.

### How to install it

#### 1. Activating the plugin (regular environments)

When you activate the plugin in the WordPress admin, `onActivate()` installs `object-cache.php` in `wp-content/`. It creates a symbolic link, or copies the file where a link cannot be created.

- Skipped if a drop-in already exists (the drop-in of another plugin is not overwritten)
- Silently skipped if `wp-content/` is not writable

#### 2. Installing it in a build step (CI/CD, Lambda, etc.)

On a read-only filesystem such as Lambda or containers, include the drop-in in the deployment artifact:

```bash
cp vendor/wppack/cache/drop-in/object-cache.php wp-content/object-cache.php
```

### On deactivation (onDeactivate)

1. Checks that `WP_CONTENT_DIR/object-cache.php` exists and is writable
2. Checks the target if it is a symbolic link, or the `WPPack Object Cache Drop-in` signature in the first 512 bytes if it is a copy
3. Removes only the drop-in made by WPPack (the drop-ins of other plugins are protected)
4. Skipped on a read-only filesystem

### Kill switch (WPPACK_CACHE_ENABLED)

On a read-only filesystem such as Lambda, the drop-in file cannot be deleted when the plugin is deactivated. If the drop-in remains while `CACHE_DSN` is defined, it tries to connect to Redis even though the plugin is inactive.

With `WPPACK_CACHE_ENABLED` set to `false`, the drop-in makes no connection to an external cache and works with the in-memory fallback (`ObjectCache(null)`):

```php
// wp-config.php
define('WPPACK_CACHE_ENABLED', false);
```

- `WPPACK_CACHE_ENABLED` undefined → normal operation (existing behavior is unaffected)
- `WPPACK_CACHE_ENABLED` = `true` → normal operation
- `WPPACK_CACHE_ENABLED` = `false` → in-memory fallback (no Redis connection)

## Compression

`WPPACK_CACHE_COMPRESSION` selects the compression algorithm of the data stored in Redis:

| Value | Description | Requirement |
|---|------|------|
| `none` | No compression (default) | — |
| `zstd` | Zstandard | zstd support in ext-redis / ext-relay |
| `lz4` | LZ4 | lz4 support in ext-redis / ext-relay |
| `lzf` | LZF | lzf support in ext-redis / ext-relay |

If the extension does not support the specified algorithm, or if you use Predis, the data is stored uncompressed. No error is raised.

## Hash strategy (alloptions)

With `WPPACK_CACHE_HASH_ALLOPTIONS=true`, the `alloptions` of WordPress (all autoloaded options) are managed as the Redis HASH data type. The caches of `notoptions` and of the network options on multisite are covered as well:

- **Benefit**: Options can be updated one at a time, which improves memory efficiency and write performance
- **Limit**: The HASH is written when an autoloaded option is updated or deleted. On an empty cache WordPress stores `alloptions` with `wp_cache_add()`, which writes an ordinary string, so the strategy has no effect until then. With Predis, reading that string as a HASH throws an exception; use ext-redis or Relay with this option
- **Requirement**: The adapter implements `HashableAdapterInterface` (all Redis adapters do)

## Related documentation

- [Cache component](../components/cache/README.md)
- [Redis Cache Bridge](../components/cache/redis-cache.md)
- [ElastiCache authentication](../components/cache/elasticache-auth.md)
