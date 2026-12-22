# Memcached Cache bridge

English | [日本語](../../ja/components/cache/memcached-cache.md)

**Package:** `wppack/memcached-cache`
**Namespace:** `WPPack\Component\Cache\Bridge\Memcached\`

A bridge package that uses Memcached servers as the object cache backend.

## Overview

Memcached is a distributed in-memory cache system that lets several web servers share a cache. It is a fast, simple key-value store and widely used as a WordPress object cache backend.

## Requirements

- PHP 8.2 or later
- `ext-memcached` (the PHP Memcached extension)
- A Memcached server

### Installing ext-memcached

```bash
# Ubuntu / Debian
sudo apt-get install php-memcached

# macOS (Homebrew)
pecl install memcached
```

## Installation

```bash
composer require wppack/memcached-cache
```

## Configuration

### wp-config.php

```php
// Standalone
define('CACHE_DSN', 'memcached://127.0.0.1:11211');

// Prefix (optional, default 'wp:')
define('WPPACK_CACHE_PREFIX', 'wp:');

// Options array (optional)
define('WPPACK_CACHE_OPTIONS', [
    'timeout' => 2000,      // Connection timeout (ms)
    'persistent_id' => 'wp', // Persistent connection ID
]);
```

### DSN format

The DSN format is compatible with Symfony Cache.

```php
// Standalone
'memcached://127.0.0.1:11211'

// Multiple servers
'memcached:?host[10.0.0.1:11211]&host[10.0.0.2:11211]'

// SASL authentication
'memcached://user:password@127.0.0.1:11211'

// Unix socket
'memcached:///var/run/memcached.sock'

// With options
'memcached://127.0.0.1:11211?weight=100'
```

## Connection options

| Parameter | Default | Description |
|-----------|-----------|------|
| `host` | — | Server host. Set it in the DSN (the value in `WPPACK_CACHE_OPTIONS` is used only when the DSN has none). With neither, an `InvalidArgumentException` is thrown |
| `port` | `11211` | Server port (same as above) |
| `weight` | `0` | Server weight. All servers get the same value |
| `persistent_id` | — | Persistent connection ID |
| `username` | — | SASL user name (the DSN takes precedence) |
| `password` | — | SASL password (the DSN takes precedence) |
| `timeout` | — | Connection timeout (ms) |
| `retry_timeout` | — | Retry timeout (seconds) |
| `tcp_nodelay` | `true` | Disable Nagle's algorithm |
| `no_block` | `true` | Asynchronous I/O |
| `binary_protocol` | `true` | Use the binary protocol |
| `libketama_compatible` | `true` | Consistent hashing |

Except for `host`, `port`, `username`, and `password`, you can set these both as query parameters of the DSN and in `WPPACK_CACHE_OPTIONS`, which takes precedence. To turn off a boolean in the DSN, use `0` (e.g. `?binary_protocol=0`).

### Default Memcached options

The following options are set by default:

```php
OPT_BINARY_PROTOCOL     => true   // Binary protocol
OPT_NO_BLOCK            => true   // Asynchronous I/O
OPT_TCP_NODELAY         => true   // Disable Nagle
OPT_LIBKETAMA_COMPATIBLE => true  // Consistent hashing
```

## Multiple servers

```php
// Several servers in the DSN
define('CACHE_DSN', 'memcached:?host[10.0.0.1:11211]&host[10.0.0.2:11211]&host[10.0.0.3:11211]');
```

`libketama_compatible` is on by default, so few keys move when you add or remove servers.

## SASL authentication

When Amazon ElastiCache (Memcached) or another managed service requires SASL authentication:

```php
define('CACHE_DSN', 'memcached://user:password@my-cluster.xxxxx.cfg.apne1.cache.amazonaws.com:11211');
```

> [!NOTE]
> SASL authentication requires the binary protocol (`OPT_BINARY_PROTOCOL`). It is on by default.

## Multisite

Keys contain the `blogId`, so the caches of the sites in a multisite are separated automatically.

If several WordPress installations use the same Memcached server, set a different prefix for each installation:

```php
define('WPPACK_CACHE_PREFIX', 'site1:');
```

## Limitations of flush

Memcached has no native support for deletion by prefix. `flush($prefix)` uses the following fallback strategy:

1. Get the list of keys with `getAllKeys()`, filter it by the prefix, and delete the keys with `deleteMulti()`
2. If `getAllKeys()` does not work, fall back to `flush()`, which deletes all keys on the servers

`getAllKeys()` does not support the binary protocol. The binary protocol is on by default, so with the default settings `wp_cache_flush_group()` and `wp_cache_flush()` always delete all keys. This includes the data of other applications on the same servers.

> [!WARNING]
> Even with `binary_protocol` off, a prefix flush is not guaranteed to be complete. Under heavy load, some keys may remain. If you need complete deletion by prefix, consider Redis.

## Performance considerations

- **Binary protocol**: More efficient than the text protocol. On by default
- **Asynchronous I/O (`OPT_NO_BLOCK`)**: Lowers the latency of writes
- **Consistent hashing (`OPT_LIBKETAMA_COMPATIBLE`)**: Few keys move when the servers change
- **Persistent connections (`persistent_id`)**: Reduce the connection overhead

## Memcached or Redis

| | Memcached | Redis |
|------|-----------|-------|
| Data types | Strings only | Strings, lists, sets, hashes, etc. |
| Persistence | None (memory only) | RDB / AOF |
| Pub/Sub | No | Yes |
| Clustering | Distributed by the client | Redis Cluster (server side) |
| Memory efficiency | High (multi-threaded) | Good (single-threaded) |
| Prefix deletion | Limited | Possible with SCAN |
| AWS managed service | Amazon ElastiCache (Memcached) | Amazon ElastiCache (Redis), Amazon MemoryDB |

**Choose Memcached when you:**
- Only need a simple key-value cache
- Need the high throughput of multi-threading
- Already have a Memcached infrastructure

**Choose Redis when you:**
- Need persistence
- Depend on reliable deletion by prefix
- Need Pub/Sub or other advanced data structures

## Troubleshooting

### ext-memcached is not installed

```
The "memcached" scheme is not supported.
```

Without the extension, `Adapter::fromDsn()` throws an `UnsupportedSchemeException` whose message starts with this text. The drop-in reports no error and works with in-request memory only. Install `ext-memcached`. `ext-memcache` (without the final d) is a different extension.

### SASL authentication fails

```
Memcached: AUTHENTICATION_FAILURE
```

- Check that the binary protocol is on (it is by default)
- Check the user name and password
- Check that `ext-memcached` is built with SASL support (`php -i | grep memcached`)

### Connection timeout

```php
// Extend the timeout
define('WPPACK_CACHE_OPTIONS', ['timeout' => 5000]);
```

### The server is unavailable

The drop-in checks the connection at the start of the request and works with the runtime array only if it cannot connect, so the site stays up even if the Memcached server is down (graceful degradation).
