# Drop-in settings

English | [日本語](../../ja/components/cache/configuration.md)

Set them as constants in `wp-config.php`, or as environment variables of the same name. A constant takes precedence.

| Name | Default | Description |
|---|---|---|
| `CACHE_DSN` | — | The connection ([Redis](redis/README.md), [DynamoDB](dynamodb/README.md), [Memcached](memcached.md), [APCu](apcu.md)) |
| `CACHE_PREFIX` | `wp:` | Prefix of the keys. Use a different one for each site that shares a server |
| `CACHE_OPTIONS` | — | Connection options (an array; JSON in an environment variable). They take precedence over the options of the DSN |
| `CACHE_MAX_TTL` | No limit | [Maximum TTL](#maximum-ttl) in seconds |
| `CACHE_ENABLED` | `true` | With `false`, nothing is connected and the cache lasts for one request |
| `CACHE_REDIS_SERIALIZER` | `serialize()` | [Serializer](#serializer) (`igbinary`, `msgpack`) |

The following settings are only for Redis / Valkey.

| Name | Default | Description |
|---|---|---|
| `CACHE_REDIS_CLIENT` | Detected | [Class name of the client](redis/reference.md#selecting-the-client) |
| `CACHE_COMPRESSION` | `none` | [Compression](#compression) (`zstd`, `lz4`, `lzf`) |
| `CACHE_ASYNC_FLUSH` | `false` | [Asynchronous deletion](#asynchronous-deletion) |
| `CACHE_HASH_ALLOPTIONS` | `false` | [Hash storage of alloptions](#hash-storage-of-alloptions) |

Without `CACHE_DSN` as a constant or environment variable, the settings saved on the screen of the [Redis Cache plugin](../../plugins/redis-cache-plugin.md) are used.

## Maximum TTL

Keys saved without an expiration, or with a longer one, get the maximum instead. Unused keys do not stay forever.

```php
define('CACHE_MAX_TTL', 86400); // 24 hours
```

`0` means no limit. It does not apply to `increment()` and `decrement()`, nor to keys in [Hash storage](#hash-storage-of-alloptions).

## Serializer

With `igbinary` or `msgpack`, values are encoded with the PHP extension of the same name. Without the extension, `serialize()` is used. The format is recorded with each value, so values saved earlier can still be read after a change.

## Compression

```php
define('CACHE_COMPRESSION', 'zstd');
```

| Value | Requirement | Notes |
|-------|-----------|------|
| `'none'` (default) | None | No compression |
| `'zstd'` | zstd support in ext-redis / Relay | Fast, high compression ratio. Recommended |
| `'lz4'` | lz4 support in ext-redis / Relay | Very fast, moderate compression ratio |
| `'lzf'` | lzf support in ext-redis / Relay | Lightweight compression |

ext-redis and Relay support it. With Predis, or when the extension was built without the algorithm, values are saved uncompressed.

## Asynchronous deletion

With `true`, keys are deleted with `UNLINK` instead of `DEL`. Redis frees the memory of large values in the background, so a deletion does not block other commands. It needs Redis 4.0 or later, or Valkey.

```php
define('CACHE_ASYNC_FLUSH', true);
```

## Hash storage of alloptions

WordPress keeps all autoloaded options in one value, `alloptions`. A change to one option rewrites the whole value, and of two updates at the same time one can be lost. With Hash storage, each option is stored on its own and only changed options are written.

```php
define('CACHE_HASH_ALLOPTIONS', true);
```

It also covers `notoptions` and the network options of a multisite. Backends other than Redis / Valkey keep storing them the usual way.

| Change | What to do |
|---|---|
| Turning it on | Nothing |
| Turning it off | Run `wp cache flush`. Otherwise `alloptions` is not cached until an autoloaded option changes |

With several servers, change the setting on all of them at the same time. Servers with different settings cannot read the values of each other.
