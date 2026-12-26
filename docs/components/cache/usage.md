# CacheManager

English | [日本語](../../ja/components/cache/usage.md)

`CacheManager` offers the `wp_cache_*()` functions of WordPress as a class. The same code works with and without a drop-in; without one, the cache lasts for one request.

## Installation

```bash
composer require wppack/cache
```

## Getting a value, or creating it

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

`get()` returns `false` when there is no cached value.

## Using groups

With a group, related entries can be deleted together.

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

## Deleting on changes

This example deletes the cached data of a post when the post is updated.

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

## Counters

```php
$cache = new CacheManager();

$cache->set('page_views', 0, 'stats');

// Increment / decrement
$cache->increment('page_views', 1, 'stats');
$cache->decrement('page_views', 1, 'stats');
```

`increment()` and `decrement()` return `null` when the key does not exist. They do not change the expiration.

## Methods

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

`$expiration` is in seconds; `0` means no expiration.

## Cache or Transient

| Condition | Choice |
|---|---|
| Data that is read often and can be created again | Cache |
| Data that has to last across requests without a drop-in as well | [Transient](../transient/README.md) |

A transient is stored in the database without a drop-in, and in the backend of the drop-in with one.
