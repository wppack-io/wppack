# APCu Cache bridge

English | [日本語](../../ja/components/cache/apcu-cache.md)

**Package:** `wppack/apcu-cache`
**Namespace:** `WPPack\Component\Cache\Bridge\Apcu\`

A bridge package that uses APCu (the user-data cache of the Alternative PHP Cache) as the object cache backend.

## Overview

APCu is an extension that caches data in the shared memory of the PHP processes. It needs no external server and is the cache backend with the lowest latency. It suits single-server and development environments.

## Requirements

- PHP 8.2 or later
- `ext-apcu`
- `apc.enabled=1` (php.ini)

### Installing ext-apcu

```bash
# Ubuntu / Debian
sudo apt-get install php-apcu

# macOS (Homebrew)
pecl install apcu
```

### php.ini settings

```ini
; Enable APCu
apc.enabled=1

; Shared memory size (default 32M)
apc.shm_size=64M

; To use it on the CLI (WP-CLI etc.)
apc.enable_cli=1
```

## Installation

```bash
composer require wppack/apcu-cache
```

## Configuration

### wp-config.php

```php
define('CACHE_DSN', 'apcu://');

// Prefix (optional, default 'wp:')
define('WPPACK_CACHE_PREFIX', 'wp:');
```

### DSN format

APCu is local memory, so there is no host to specify:

```php
'apcu://'
```

> [!NOTE]
> Symfony does not use a DSN for APCu. WPPack has the `apcu://` scheme so that `CACHE_DSN` selects every backend in the same way.

## Use on the CLI

APCu has separate cache stores for web requests and the CLI. To use the cache with WP-CLI, `apc.enable_cli=1` is required.

```ini
; php.ini
apc.enable_cli=1
```

> [!WARNING]
> On the CLI, each process has its own APCu memory, so it cannot access the cache of web requests. On the CLI, use it mainly for testing and debugging.

## Multisite

Keys contain the `blogId`, so the caches of the sites in a multisite are separated automatically.

If you run several WordPress installations on the same server, set a different prefix for each installation:

```php
define('WPPACK_CACHE_PREFIX', 'site1:');
```

## How flush works

### Flush with a prefix

Uses `APCUIterator` to delete the keys that match the prefix efficiently (the same approach as Symfony Cache):

```php
// Internal implementation
apcu_delete(new \APCUIterator('/^prefix:/'));
```

If `APCUIterator` is not available, it falls back to `apcu_clear_cache()`.

`wp_cache_flush()` works the same way and deletes the keys that match `WPPACK_CACHE_PREFIX`.

### Full flush

Calling `flush()` of the adapter without a prefix deletes the whole user cache of APCu:

```php
apcu_clear_cache();
```

## Memory management

### shm_size (shared memory size)

```ini
; The default is 32M. 64M to 128M is recommended for WordPress
apc.shm_size=128M
```

### Fragmentation

The memory of APCu can become fragmented over long periods. You can check it as follows:

```php
$info = apcu_sma_info();
// Check 'num_seg', 'seg_size' and 'avail_mem'
```

### GC (garbage collection)

When memory runs short, GC runs and removes expired APCu entries that have a TTL. It is important to reserve enough memory.

## Limitations

- **Local only**: APCu stores data in the shared memory of the processes, so servers cannot share the cache
- **CLI mode**: Uses a different cache store from web requests
- **No persistence**: The cache is lost when the PHP processes restart
- **Multiple processes**: PHP-FPM workers on the same server share the cache

## Use cases

**APCu fits:**
- Single-server environments (no load balancer)
- Development and staging environments
- Low-cost environments where Redis / Memcached is not an option
- Setups that keep external dependencies to a minimum
- Cases that need the lowest latency

**Other backends fit better:**
- Several servers → Redis / Memcached
- Persistence → Redis / DynamoDB
- High availability → Redis Cluster / DynamoDB

## Troubleshooting

### APCu is not enabled

```
Warning: apcu_store(): Unable to allocate memory
```

Increase `apc.shm_size`:

```ini
apc.shm_size=128M
```

### The cache does not work on the CLI

When APCu is disabled on the CLI, the drop-in reports no error and works with in-request memory only. Add the following to php.ini:

```ini
apc.enable_cli=1
```

### Low cache hit rate

Check the state of APCu:

```php
$info = apcu_cache_info();
echo 'Hits: ' . $info['num_hits'] . PHP_EOL;
echo 'Misses: ' . $info['num_misses'] . PHP_EOL;
echo 'Entries: ' . $info['num_entries'] . PHP_EOL;
```

If GC runs often because memory is short, increase `shm_size`.

### The backend is unavailable

When the adapter is `null`, the drop-in works with the runtime array only, so the site stays up even if APCu is disabled (graceful degradation).
