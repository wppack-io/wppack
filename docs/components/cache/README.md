# Cache component

English | [日本語](../../ja/components/cache/README.md)

Stores the object cache of WordPress in Redis and other backends to make sites faster. It provides two parts, which also work on their own.

- **The drop-in** (`object-cache.php`) changes where the object cache of WordPress is stored: Redis, DynamoDB, Memcached or APCu.
- **`CacheManager`** offers the `wp_cache_*()` functions as a class for dependency injection.

```mermaid
flowchart LR
    wp["WordPress and plugins<br/>wp_cache_*()"] --> drop
    app["Your code<br/>CacheManager"] --> drop
    drop["Drop-in<br/>object-cache.php"] --> redis[("Redis / Valkey")]
    drop --> dynamo[("DynamoDB")]
    drop --> mem[("Memcached")]
    drop --> apcu[("APCu")]
```

## Where to start

| Goal | Page |
|---|---|
| Set up the drop-in | [Set up the drop-in](#set-up-the-drop-in) on this page |
| Configure Redis on a settings screen | [Redis Cache plugin](../../plugins/redis-cache-plugin.md) |
| Choose a backend | [Choosing a backend](#choosing-a-backend) on this page |
| Use the cache in your own code | [CacheManager](usage.md) |
| Configure expiration, compression and more | [Drop-in settings](configuration.md) |
| Connect to Redis / Valkey | [Redis](redis/README.md), [Amazon ElastiCache](redis/elasticache.md) |
| Use DynamoDB | [DynamoDB](dynamodb/README.md) |
| Use Memcached or APCu | [Memcached](memcached.md), [APCu](apcu.md) |
| Look up the internals, add a backend | [Adapters](adapters.md) |

## Set up the drop-in

This example stores the cache in Redis.

### 1. Install

```bash
composer require wppack/redis-cache
```

One of the Redis extension of PHP (`ext-redis`), Relay or Predis is needed as well ([choosing a client](redis/README.md#choosing-a-client)).

### 2. Set the connection

```php
// wp-config.php
define('CACHE_DSN', 'redis://127.0.0.1:6379');
define('CACHE_PREFIX', 'mysite:'); // keeps the site apart from others on the same server
```

### 3. Put the drop-in in place

```bash
cp vendor/wppack/cache/drop-in/object-cache.php wp-content/object-cache.php
```

The drop-in loads `vendor/autoload.php` from the directory of WordPress, or from the directory above it.

### 4. Check that it works

```bash
wp cache set test_key test_value
wp cache get test_key
# => test_value
```

`set` and `get` run in separate processes, so getting the value back shows that it was stored in Redis.

### When the connection fails

When the backend cannot be reached, no error is shown. The site keeps working with a cache that lasts for one request. If step 4 does not return the value, check the connection and the PHP extension.

## Use it in your own code

```php
use WPPack\Component\Cache\CacheManager;

$cache = new CacheManager();

$report = $cache->get('monthly_report', 'my_app');

if ($report === false) {
    $report = build_monthly_report(); // slow
    $cache->set('monthly_report', $report, 'my_app', 3600);
}
```

See [CacheManager](usage.md) for details.

## Choosing a backend

| Backend | Suited to | Shared by several servers | Deleting a group | Package |
|---|---|---|---|---|
| [Redis / Valkey](redis/README.md) | Most sites | Yes | Yes | `wppack/redis-cache` |
| [DynamoDB](dynamodb/README.md) | Serverless environments such as Lambda | Yes | Yes | `wppack/dynamodb-cache` |
| [Memcached](memcached.md) | Existing Memcached servers | Yes | Deletes every key | `wppack/memcached-cache` |
| [APCu](apcu.md) | A single server | No | Yes | `wppack/apcu-cache` |
