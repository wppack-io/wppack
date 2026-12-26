# Storing the cache in APCu

English | [日本語](../../ja/components/cache/apcu.md)

`wppack/apcu-cache` stores the object cache in the shared memory of PHP (APCu). It needs no other server and no network.

> [!IMPORTANT]
> Each server has a cache of its own. With several web servers, use [Redis / Valkey](redis/README.md) or another shared backend.

## Set it up

The PHP extension `ext-apcu` is required.

```bash
pecl install apcu
composer require wppack/apcu-cache
```

```ini
; php.ini
apc.enabled=1
apc.shm_size=128M ; size of the shared memory (32M by default)
```

```php
// wp-config.php
define('CACHE_DSN', 'apcu://');
define('CACHE_PREFIX', 'site1:'); // keeps the site apart from others on the same server
```

Then [put the drop-in in place](README.md#3-put-the-drop-in-in-place).

## Behavior

| Item | Behavior |
|---|---|
| Shared by | All PHP-FPM workers of the server |
| Restarting PHP | The cache is lost |
| WP-CLI | Uses memory of its own. WP-CLI cannot delete the cache of the web server |
| `wp_cache_flush()` | Deletes only the keys that match `CACHE_PREFIX` |

To use APCu in WP-CLI, set `apc.enable_cli=1` in `php.ini`. Without it, the cache lasts for one run of WP-CLI.

## Checking the memory

```php
$info = apcu_cache_info(true);
$memory = apcu_sma_info(true);

echo "Hits: {$info['num_hits']}, Misses: {$info['num_misses']}, Entries: {$info['num_entries']}\n";
echo "Available: {$memory['avail_mem']} bytes\n";
```

If the hit rate is low, or the warning `Unable to allocate memory` is logged, increase `apc.shm_size`.
