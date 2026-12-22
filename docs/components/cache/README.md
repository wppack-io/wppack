# Cache component

English | [日本語](../../ja/components/cache/README.md)

**Package:** `wppack/cache`
**Namespace:** `WPPack\Component\Cache\`
**Category:** Data

An object-oriented wrapper for the WordPress Object Cache API (`wp_cache_get()` / `wp_cache_set()`). It gives the WordPress object cache a type-safe, modern interface.

## Installation

```bash
composer require wppack/cache
```

## Differences from the Transient component

| | Cache | Transient |
|---|-------|----------|
| **Backend** | WordPress Object Cache API | WordPress Transient API |
| **WordPress API** | `wp_cache_get()` / `wp_cache_set()` | `get_transient()` / `set_transient()` |
| **Persistence** | Depends on the drop-in (in-request memory by default) | The database by default. Delegated to the object cache when there is a drop-in |
| **Expiration** | Optional (default 0 = no expiration) | Optional (0 = no expiration; always setting one is recommended) |
| **Groups** | Supports cache groups | No groups |
| **Use** | Caching frequently accessed data | Storing temporary data with an expiration |

**Which one to use:**
- Frequently accessed data → **Cache** (persisted in Redis or another backend by the drop-in)
- Temporary data with an expiration, such as API responses → **Transient**
- Environments with the drop-in → mainly **Cache**
- Environments without the drop-in → **Transient** (persisted in the database)

> [!NOTE]
> When an object cache drop-in is active, WordPress delegates Transient API calls to the object cache internally. With a drop-in for Redis or another backend, the Cache component and the Transient component therefore use the same backend.

## Basic concepts

### Before (traditional WordPress)

```php
// Traditional WordPress - manual cache management
function get_expensive_data(int $id): mixed {
    $cache_key = 'expensive_data_' . $id;
    $group = 'my_app';
    $cached = wp_cache_get($cache_key, $group);

    if ($cached !== false) {
        return $cached;
    }

    $data = perform_expensive_operation($id);
    wp_cache_set($cache_key, $data, $group, 3600);

    return $data;
}
```

### After (WPPack)

```php
use WPPack\Component\Cache\CacheManager;

final class DataService
{
    public function __construct(
        private readonly CacheManager $cache,
    ) {}

    public function getExpensiveData(int $id): mixed
    {
        $key = "expensive_data_{$id}";
        $cached = $this->cache->get($key, 'my_app');

        if ($cached !== false) {
            return $cached;
        }

        $data = $this->performExpensiveOperation($id);
        $this->cache->set($key, $data, 'my_app', 3600);

        return $data;
    }
}
```

## CacheManager

`CacheManager` wraps the WordPress Object Cache API and provides an object-oriented interface.

### Methods

| Method | Description |
|---------|------|
| `get(string $key, string $group = ''): mixed` | Get a cached value. `false` if not found |
| `set(string $key, mixed $data, string $group = '', int $expiration = 0): bool` | Store a value (overwrites) |
| `add(string $key, mixed $data, string $group = '', int $expiration = 0): bool` | Add a new value (fails if the key exists) |
| `replace(string $key, mixed $data, string $group = '', int $expiration = 0): bool` | Replace an existing key (fails if it does not exist) |
| `delete(string $key, string $group = ''): bool` | Delete a cached value |
| `flush(): bool` | Clear the whole cache |
| `flushGroup(string $group): bool` | Clear the cache of one group (WP 6.1+) |
| `increment(string $key, int $offset = 1, string $group = ''): ?int` | Increment a number. `null` on failure |
| `decrement(string $key, int $offset = 1, string $group = ''): ?int` | Decrement a number. `null` on failure |
| `supports(string $feature): bool` | Check whether a feature is supported (e.g. `'flush_group'`) |

### Basic operations

```php
use WPPack\Component\Cache\CacheManager;

$cache = new CacheManager();

// Store data
$cache->set('user_profile_123', $userData, 'my_app', 1800);

// Retrieve data
$data = $cache->get('user_profile_123', 'my_app');

// Add (fails if the key exists)
$cache->add('counter', 0, 'my_app');

// Replace (fails if the key does not exist)
$cache->replace('counter', 1, 'my_app');

// Delete
$cache->delete('user_profile_123', 'my_app');

// Clear the whole cache
$cache->flush();
```

### Cache groups

You can use the groups of the WordPress object cache.

```php
$cache = new CacheManager();

// Work with a group
$cache->set('key', $value, 'api_responses', 3600);
$data = $cache->get('key', 'api_responses');

// Clear one group (WP 6.1+)
if ($cache->supports('flush_group')) {
    $cache->flushGroup('api_responses');
}
```

### Counters

```php
$cache = new CacheManager();

$cache->set('page_views', 0, 'stats');

// Increment / decrement
$cache->increment('page_views', 1, 'stats');
$cache->decrement('page_views', 1, 'stats');
```

## Object cache drop-in

WPPack provides an `object-cache.php` drop-in that replaces the backend of the WordPress object cache with Redis / Valkey and others. `CacheManager` works with the same interface with or without the drop-in.

> [!NOTE]
> For how object cache drop-ins work inside WordPress, see [docs/ja/wordpress/object-cache-dropin.md](../../ja/wordpress/object-cache-dropin.md) (Japanese).

### Setup

**1. Install the Redis bridge**

```bash
composer require wppack/redis-cache
```

**2. Configure wp-config.php**

```php
// Redis Standalone
define('CACHE_DSN', 'redis://127.0.0.1:6379');

// Prefix (optional, default 'wp:')
define('WPPACK_CACHE_PREFIX', 'wp:');

// Maximum TTL (optional, in seconds; clamps TTL 0 and longer TTLs)
define('WPPACK_CACHE_MAX_TTL', 86400);

// Hash storage of alloptions (optional, default false)
define('WPPACK_CACHE_HASH_ALLOPTIONS', true);

// Compression (optional: 'none' (default), 'zstd', 'lz4', 'lzf')
// Done by OPT_COMPRESSOR of phpredis / Relay (not supported by Predis)
define('WPPACK_CACHE_COMPRESSION', 'zstd');

// Serializer (optional: 'igbinary' or 'msgpack'; default is PHP's serialize())
define('WPPACK_CACHE_REDIS_SERIALIZER', 'igbinary');

// Class name of the Redis client (optional, detected by default)
define('WPPACK_CACHE_REDIS_CLIENT', 'Relay\Relay');

// Async flush (optional, default false — use UNLINK instead of DEL)
define('WPPACK_CACHE_ASYNC_FLUSH', true);

// Options array (optional, overrides / completes the DSN parameters)
define('WPPACK_CACHE_OPTIONS', [
    'timeout' => 5,
    'read_timeout' => 3,
    'persistent' => 1,
]);

// Disable the drop-in (optional; false means no backend, only in-request memory)
define('WPPACK_CACHE_ENABLED', false);
```

Environment variables of the same names work in place of the constants (except `WPPACK_CACHE_OPTIONS` and `WPPACK_CACHE_ENABLED`, which are constants only). When `CACHE_DSN` is neither a constant nor an environment variable, the drop-in reads the settings saved on the settings page of the Redis Cache plugin from the database (`DropInSettings`).

**3. Install the drop-in**

```bash
cp vendor/wppack/cache/drop-in/object-cache.php wp-content/object-cache.php
```

### DSN format

The DSN format is compatible with Symfony Cache.

```php
// Standalone
'redis://127.0.0.1:6379'
'redis://127.0.0.1:6379/2'                     // DB index 2
'redis://secret@127.0.0.1:6379'                // Password (redis://:secret@... also works)
'redis://user:secret@127.0.0.1:6379'           // ACL user

// TLS
'rediss://127.0.0.1:6380'

// Valkey
'valkey://127.0.0.1:6379'

// Unix socket
'redis:///var/run/redis.sock'

// Cluster
'redis:?host[node1:6379]&host[node2:6379]&host[node3:6379]&redis_cluster=1'

// Sentinel
'redis:?host[sentinel1:26379]&host[sentinel2:26379]&redis_sentinel=mymaster'
```

### Adapter architecture

> [!TIP]
> For the internal design of the adapters, the structure of the bridge packages, and how to add a new bridge, see [adapter-architecture.md](adapter-architecture.md).

The WPPack object cache drop-in uses the same bridge pattern as the Mailer component:

- **`ObjectCache`**: The WP_Object_Cache engine. Handles the runtime cache, groups, serialization, and multisite
- **`AdapterInterface`**: A pure persistence layer (stores and retrieves raw strings only)
- **`Adapter::fromDsn()`**: A registry that detects and creates the adapter from the DSN

`ObjectCache` takes a `?AdapterInterface` (nullable). When the adapter is `null`, it works with the runtime array only (graceful degradation).

### Supported backends

| Backend | Bridge package | Scheme | Supported clients |
|------------|-----------------|---------|---------------|
| Redis / Valkey | [`wppack/redis-cache`](redis-cache.md) | `redis://`, `rediss://`, `valkey://`, `valkeys://` | ext-redis, Relay, Predis |
| DynamoDB | [`wppack/dynamodb-cache`](dynamodb-cache.md) | `dynamodb://` | async-aws/dynamo-db |
| Memcached | [`wppack/memcached-cache`](memcached-cache.md) | `memcached://` | ext-memcached |
| APCu | [`wppack/apcu-cache`](apcu-cache.md) | `apcu://` | ext-apcu |

### Maximum TTL

Applies a maximum TTL to keys that are `set()` with TTL 0 (no expiration) or a very long TTL. This keeps Redis from running out of memory and data from going stale.

```php
// wp-config.php
define('WPPACK_CACHE_MAX_TTL', 86400); // 24 hours
```

| Value | Behavior |
|-------|------|
| `WPPACK_CACHE_MAX_TTL` undefined / `null` | No limit (default) |
| `0` | No limit |
| A positive integer such as `86400` | Clamps TTL 0 (no expiration) and TTLs above `maxTtl` to `maxTtl` |

- Applies to `set()`, `setMultiple()`, `add()`, `addMultiple()`, and `replace()`
- Negative TTLs (immediate deletion) are not clamped and go to the adapter unchanged
- Does not apply to keys in Hash storage (they are stored without a TTL)
- Does not apply to `increment()` / `decrement()`, which store the value again without a TTL

### Compression

`ObjectCache` serializes data with PHP's standard `serialize()`, or with igbinary / msgpack if you select one with `WPPACK_CACHE_REDIS_SERIALIZER`. igbinary / msgpack need the PHP extension of the same name; without it, `serialize()` is used. Each value records its format, so earlier values stay readable after you change the setting. Fields in Hash storage always use `serialize()`.

> [!WARNING]
> igbinary / msgpack produce binary data. The DynamoDB adapter stores values in a string attribute (UTF-8), so it does not work with them.

Compression happens at the adapter level, through `OPT_COMPRESSOR` of phpredis / Relay.

```php
// wp-config.php
define('WPPACK_CACHE_COMPRESSION', 'zstd');
```

**Supported compression algorithms:**

| Value | Requirement | Notes |
|-------|-----------|------|
| `'none'` (default) | None | No compression |
| `'zstd'` | zstd support in ext-redis / Relay | Fast, high compression ratio. Recommended |
| `'lz4'` | lz4 support in ext-redis / Relay | Very fast, moderate compression ratio |
| `'lzf'` | lzf support in ext-redis / Relay | Lightweight compression |

> [!NOTE]
> Only phpredis (ext-redis) and Relay support compression. Predis has no equivalent of `OPT_COMPRESSOR`, so it ignores the compression setting. If the extension does not support the selected algorithm, values are stored uncompressed, without an error.

### Async flush

The Redis `DEL` command runs synchronously and blocks the main thread when it deletes large values. `UNLINK` detaches the key from the keyspace immediately (O(1)) and frees the memory in a background thread.

With async flush enabled, the command used by `delete`, `deleteMultiple`, `flush` (the SCAN+DEL path with a prefix), and `hashDelete` of the adapter changes from `DEL` to `UNLINK`.

```php
// wp-config.php
define('WPPACK_CACHE_ASYNC_FLUSH', true);
```

| Value | Behavior |
|-------|------|
| `WPPACK_CACHE_ASYNC_FLUSH` undefined / `false` | `DEL` (default, synchronous deletion) |
| `true` | `UNLINK` (asynchronous deletion) |

- `flushdb()` (deleting everything without a prefix) uses the `FLUSHDB` command and is not affected. `wp_cache_flush()` always passes a prefix, so it uses the SCAN path
- `HDEL` (deleting Hash fields) has no `UNLINK` equivalent and is not affected
- Requires Redis 4.0+ / Valkey (support for the `UNLINK` command)

### `wp_cache_supports()` features

| Feature | Condition |
|------|------|
| `add_multiple` | Always `true` |
| `set_multiple` | Always `true` |
| `get_multiple` | Always `true` |
| `delete_multiple` | Always `true` |
| `flush_runtime` | Always `true` |
| `flush_group` | Always `true` |
| `hash_alloptions` | `hashStrategies` is set and the adapter is a `HashableAdapterInterface` |

### Hash storage of alloptions

#### Overview

WordPress stores all autoloaded options as a single serialized blob under the `alloptions` key. This design has the following problems:

- **Race condition**: When several requests update options at the same time, one change overwrites the other (lost update)
- **Wasted bandwidth**: Changing one option rewrites the whole blob, which can be tens to hundreds of KB

Hash storage turns this blob into a Redis Hash and stores each option as a separate field. Updating one option then takes only `HMSET` / `HDEL`, which solves both the race condition and the bandwidth problem.

#### Enabling it

Add the following to `wp-config.php`:

```php
define('WPPACK_CACHE_HASH_ALLOPTIONS', true);
```

This registers the following four Hash strategies:

| Strategy class | Key | Group |
|-----------|---------|------------|
| `AllOptionsHashStrategy` | `alloptions` | `options` |
| `NotOptionsHashStrategy` | `notoptions` | `options` |
| `SiteOptionsHashStrategy` | `*:all` | `site-options` |
| `SiteNotOptionsHashStrategy` | `*:notoptions` | `site-options` |

#### Supported backends

Hash storage requires an adapter that implements `HashableAdapterInterface`.

| Backend | Hash storage | Notes |
|------------|:-----------:|------|
| Redis / Valkey (ext-redis) | Yes | Standalone and Cluster |
| Redis / Valkey (Relay) | Yes | Standalone and Cluster |
| Redis / Valkey (Predis) | Yes | Not recommended (see the migration notes below) |
| Memcached | No | Falls back to a blob (standard behavior) |
| APCu | No | Falls back to a blob (standard behavior) |
| DynamoDB | No | Falls back to a blob (standard behavior) |

On an unsupported backend, setting `WPPACK_CACHE_HASH_ALLOPTIONS` to `true` falls back to a blob automatically, because the adapter does not implement `HashableAdapterInterface`.

#### Migration notes

- **Clear the cache when you switch**: Run `wp cache flush` after changing the setting. Redis returns a `WRONGTYPE` error for a Hash command on a string (blob) key and for a string command on a Hash key. With ext-redis this counts as a cache miss, and the next `wp_cache_set()` stores the key again in the right format
- **`wp_cache_add()` stores a blob**: The Hash strategies apply to `get()` / `set()` / `delete()`, not to `add()`. When `alloptions` is not in the cache, WordPress stores it with `wp_cache_add()`. The key is then a blob and does not become a Hash until the next `wp_cache_set()` (until an autoloaded option is updated). Meanwhile, reading `alloptions` is a cache miss
- **Do not enable it with Predis**: Predis throws a `WRONGTYPE` error as an `AdapterException`. WordPress reads `alloptions` while it boots, so the site stops working once the key is a blob
- **Keep all servers the same**: Switch the setting on all application servers behind the load balancer at the same time. If only some servers have it enabled, blob and Hash formats mix and `WRONGTYPE` errors keep occurring

### Verifying the setup

```bash
# Check the cache type with WP-CLI
wp cache type

# Test the cache
wp cache set test_key test_value
wp cache get test_key
# => test_value
```

## Integration with WordPress events

This example invalidates the cache automatically when content changes.

```php
use WPPack\Component\Hook\Attribute\Action;
use WPPack\Component\Cache\CacheManager;

class CacheInvalidator
{
    public function __construct(
        private readonly CacheManager $cache,
    ) {}

    #[Action('save_post', priority: 10)]
    public function onPostUpdate(int $postId): void
    {
        $this->cache->delete("post_data_{$postId}", 'my_app');
    }
}
```

## When to use it

**The Cache component fits when you:**
- Need a modern wrapper for the WordPress Object Cache API
- Want a persistent cache in Redis / Valkey / DynamoDB
- Use it as an in-request cache
- Need to manage entries by cache group

**The Transient component fits better when you:**
- Want to store temporary data with an expiration
- Do not install a drop-in (data is persisted in the database automatically)
- Need a wrapper for `get_transient()` / `set_transient()`

## Main classes

| Class | Description |
|-------|------|
| `CacheManager` | Wrapper for the WordPress Object Cache API |
| `ObjectCache` | WP_Object_Cache engine (for the drop-in) |
| `ObjectCacheConfig` | ObjectCache configuration VO |
| `DropInSettings` | Settings of the drop-in (resolved from constants → environment variables → saved settings; readonly VO) |
| `ObjectCacheMetrics` | Cache hit/miss statistics (readonly VO) |
| `Adapter\AdapterInterface` | Contract of the persistence adapters |
| `Adapter\AbstractAdapter` | Template method base class that unifies exceptions into `AdapterException` |
| `Adapter\HashableAdapterInterface` | Contract for Redis Hash operations (extends `AdapterInterface`) |
| `Adapter\AbstractHashableAdapter` | Template method base class for Hash operations |
| `Adapter\Adapter` | Registry that detects the adapter from the DSN |
| `Adapter\AdapterFactoryInterface` | Contract of the factories that create an adapter from a DSN |
| `Adapter\AdapterDefinition` | Metadata of an adapter type and its configuration fields (readonly VO) |
| `Adapter\AdapterField` | One configuration field of an `AdapterDefinition` (readonly VO) |
| `Strategy\HashStrategyInterface` | Contract of the Hash storage strategies |
| `Strategy\AllOptionsHashStrategy` | Stores `alloptions` in a Redis Hash |
| `Strategy\NotOptionsHashStrategy` | Stores `notoptions` in a Redis Hash |
| `Strategy\SiteOptionsHashStrategy` | Stores the multisite `site-options` in a Redis Hash |
| `Strategy\SiteNotOptionsHashStrategy` | Stores the multisite `site-notoptions` in a Redis Hash |
| `Exception\AdapterException` | Thrown when an adapter operation fails |
| `Exception\UnsupportedSchemeException` | Thrown when no adapter supports the scheme of the DSN |
| `Exception\InvalidArgumentException` | Thrown for an invalid argument |
| `Exception\ExceptionInterface` | Common interface of the Cache component's exceptions |

## Dependencies

### Required
- PHP 8.2 or later, WordPress 7.2 or later
- `wppack/dsn` (the DSN parser `WPPack\Component\Dsn\Dsn`)

### With the drop-in
- Redis / Valkey: `wppack/redis-cache` (requires ext-redis, ext-relay, or predis/predis)
- DynamoDB: `wppack/dynamodb-cache` (requires `async-aws/dynamo-db`; [details](dynamodb-cache.md))
- Memcached: `wppack/memcached-cache` (requires `ext-memcached`; [details](memcached-cache.md))
- APCu: `wppack/apcu-cache` (requires `ext-apcu`; [details](apcu-cache.md))

### Optional
- AWS ElastiCache IAM authentication: `wppack/elasticache-auth` (requires `async-aws/core`; [details](elasticache-auth.md))

## Backend comparison

| | APCu | Redis | Memcached | DynamoDB |
|------|------|-------|-----------|----------|
| Latency | Lowest (shared memory) | Low (network) | Low (network) | Medium (HTTP) |
| Sharing between servers | No | Yes | Yes | Yes |
| Persistence | None | RDB/AOF | None | Table |
| External server | Not needed | Needed | Needed | Not needed (serverless) |
| Scalability | Single server | Cluster support | Can be distributed | Scales automatically |
| AWS managed service | — | ElastiCache, MemoryDB | ElastiCache | DynamoDB |
| Cost | Free | Server cost | Server cost | Pay per use |
| TTL accuracy | Depends on GC | Exact | Exact | DynamoDB TTL |
| Prefix deletion | APCUIterator | SCAN | Limited | Per group only (Query) |
