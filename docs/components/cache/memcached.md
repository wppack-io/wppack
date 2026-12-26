# Storing the cache in Memcached

English | [日本語](../../ja/components/cache/memcached.md)

`wppack/memcached-cache` stores the object cache in Memcached.

> [!WARNING]
> With the default settings, `wp_cache_flush()` and `wp_cache_flush_group()` delete **every key** on the Memcached server. Do not share the server with other applications.

## Set it up

The PHP extension `ext-memcached` is required. `ext-memcache`, without the final `d`, is a different extension.

```bash
pecl install memcached
composer require wppack/memcached-cache
```

```php
// wp-config.php
define('CACHE_DSN', 'memcached://127.0.0.1:11211');
```

Then [put the drop-in in place](README.md#3-put-the-drop-in-in-place).

## Setting the connection

| Setup | Value of `CACHE_DSN` |
|---|---|
| One server | `memcached://127.0.0.1:11211` |
| Several servers | `memcached:?host[10.0.0.1:11211]&host[10.0.0.2:11211]` |
| SASL authentication | `memcached://user:password@127.0.0.1:11211` |
| Unix socket | `memcached:///var/run/memcached.sock` |

With several servers, the keys are spread over them.

## Options

| Parameter | Default | Description |
|-----------|-----------|------|
| `host` | — | Server host. Set it in the DSN (the value in `CACHE_OPTIONS` is used only when the DSN has none). With neither, an `InvalidArgumentException` is thrown |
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

All except `host`, `port`, `username` and `password` can also be query parameters of the DSN; `CACHE_OPTIONS` takes precedence. In a DSN, `0` turns an option off (`?binary_protocol=0`).

SASL authentication needs `binary_protocol`.

## What a flush deletes

Memcached cannot search for keys by prefix.

| `binary_protocol` | Behavior of `wp_cache_flush()` and `wp_cache_flush_group()` |
|---|---|
| `true` (default) | Deletes every key on the server |
| `false` | Gets the list of keys and deletes those that match. Under high load some keys may remain. When the list is not available, deletes every key |

When deleting single groups has to be reliable, use [Redis / Valkey](redis/README.md).

## Troubleshooting

When the server cannot be reached, no error is shown and the cache lasts for one request.

| Symptom | What to check |
|---|---|
| `The "memcached" scheme is not supported.` | `ext-memcached` is installed |
| `AUTHENTICATION_FAILURE` | The user name and password. `binary_protocol` is on. The extension supports SASL (`php -i \| grep -i sasl`) |
| The connection times out | The network route. Change `timeout` (milliseconds) if necessary |
