# RedisCachePlugin

English | [日本語](../ja/plugins/redis-cache-plugin.md)

Stores the object cache of WordPress in Redis or Valkey. The plugin creates the `object-cache.php` drop-in and provides a settings page.

```mermaid
flowchart LR
    wp["wp_cache_get()<br/>wp_cache_set()"] --> dropin["wp-content/object-cache.php"] --> redis[("Redis / Valkey")]
```

| Goal | How |
|---|---|
| Set the connection | [**Settings > Cache**](#in-the-admin), or [`CACHE_DSN`](#with-a-constant-or-environment-variable) |
| Connect to Amazon ElastiCache, or authenticate with IAM | [Connecting to Amazon ElastiCache](../components/cache/redis/elasticache.md) |
| Set the compression, the maximum TTL and so on | [Drop-in settings](../components/cache/configuration.md) |
| Use it on a read-only file system such as Lambda | [Installing the drop-in](#installing-the-drop-in) |
| Turn off the connection temporarily | [`CACHE_ENABLED`](#turning-off-the-connection) |

## Setting up

PHP 8.2 or later and WordPress 7.2 or later are required.

### 1. Install

```bash
composer require wppack/redis-cache-plugin
```

You also need ext-redis, Relay or Predis ([Choosing a client](../components/cache/redis/README.md#choosing-a-client)).

Activating the plugin creates `wp-content/object-cache.php` and flushes the cache.

### 2. Set the connection

Use one of these two ways. Without a connection, or if it fails, no error is shown and the cache only lasts for the request.

#### In the admin

At **Settings > Cache**, choose a **Provider**, fill in the fields and save.

| Provider | Required package |
|---|---|
| Redis Standalone, Redis Cluster, Redis Sentinel | — |
| Amazon DynamoDB | `wppack/dynamodb-cache` |
| Memcached | `wppack/memcached-cache` |
| APCu | `wppack/apcu-cache` |
| Direct input of a DSN | The package that supports the DSN |

After saving, **Test Connection** checks writing to and reading from the cache.

The drop-in reads these settings from the database, so using them adds one query to every request.

#### With a constant or environment variable

```php
// wp-config.php
define('CACHE_DSN', 'redis://127.0.0.1:6379');
```

For passwords, TLS, Cluster and Sentinel, see [Setting the connection](../components/cache/redis/README.md#setting-the-connection).

## Settings

| Field in the admin | Constant or environment variable | Default | Meaning |
|---|---|---|---|
| Provider and connection details | `CACHE_DSN` | — | The connection |
| Key Prefix | `CACHE_PREFIX` | `wp:` | Prefix of the keys |
| Max TTL | `CACHE_MAX_TTL` | No limit | [Maximum TTL](../components/cache/configuration.md#maximum-ttl) in seconds |
| Hash Alloptions | `CACHE_HASH_ALLOPTIONS` | `false` | [Hash storage of the autoloaded options](../components/cache/configuration.md#hash-storage-of-alloptions) |
| Async Flush | `CACHE_ASYNC_FLUSH` | `false` | [Asynchronous deletion](../components/cache/configuration.md#asynchronous-deletion) |
| Compression | `CACHE_COMPRESSION` | `none` | [Compression](../components/cache/configuration.md#compression) (`zstd`, `lz4`, `lzf`) |
| Serializer | `CACHE_REDIS_SERIALIZER` | `none` | [Serializer](../components/cache/configuration.md#serializer) (`igbinary`, `msgpack`) |
| Client Library | `CACHE_REDIS_CLIENT` | Auto-detected | [Class name of the client](../components/cache/redis/reference.md#selecting-the-client) |
| — | `CACHE_OPTIONS` | — | Connection options (an array, or JSON in an environment variable) |
| — | `CACHE_ENABLED` | `true` | `false` [turns off the connection](#turning-off-the-connection) |

- Constants take precedence over environment variables, and both over the settings in the admin.
- If `CACHE_DSN` is set as a constant or environment variable, none of the settings in the admin are used, and they cannot be changed.
- When the settings in the admin are used, a field that is set as a constant or environment variable cannot be changed there.

### Multisite

There is one object cache for the whole installation. The settings page is in the network admin, and changing the settings requires `manage_network_options` in addition to `manage_options`. The settings are stored in a network option of the main network.

## Installing the drop-in

Activating the plugin creates `wp-content/object-cache.php` as a symbolic link to the file of `wppack/cache`, or as a copy where a link cannot be created.

It is not created if:

- `object-cache.php` exists already
- `wp-content` is not writable

On a read-only file system, such as Lambda or a container, include it in the files you deploy.

```bash
cp vendor/wppack/cache/drop-in/object-cache.php wp-content/object-cache.php
```

Deactivating the plugin flushes the cache and deletes the drop-in. A file that WPPack did not create, or that is not writable, is not deleted.

## Turning off the connection

On a read-only file system, the drop-in stays after the plugin is deactivated and goes on using the connection of `CACHE_DSN`. With `CACHE_ENABLED` set to `false`, it makes no connection, and the cache only lasts for the request.

```php
// wp-config.php
define('CACHE_ENABLED', false);
```

## Internals

If a connection is set, the plugin registers the following services in the DI container.

| Service | Content |
|---|---|
| `RedisCacheConfiguration` | The current settings, read in the same order as the drop-in |
| `ObjectCache` | `$GLOBALS['wp_object_cache']`, which the drop-in created |
| `CacheManager` | [Wrapper of the WordPress cache API](../components/cache/usage.md) |

The settings page uses the following REST API. The settings are stored in the option `wppack_redis_cache`.

| Method | Endpoint | Description |
|---|---|---|
| GET | `/wppack/v1/cache/settings` | Get the settings |
| POST | `/wppack/v1/cache/settings` | Save the settings |
| POST | `/wppack/v1/cache/test` | Check writing to and reading from the cache |

## Related documentation

- [Storing the cache in Redis / Valkey](../components/cache/redis/README.md): connection settings for each deployment
- [Cache component](../components/cache/README.md)
