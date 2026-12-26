# Adapters

English | [日本語](../../ja/components/cache/adapters.md)

How the drop-in works inside, and how to add a backend.

## Structure

```mermaid
flowchart LR
    drop["object-cache.php<br/>wp_cache_*()"] --> cache["ObjectCache<br/>cache of the request, groups,<br/>serialization, maximum TTL"]
    cache --> adapter["AdapterInterface<br/>saves and gets strings"]
    factory["AdapterFactoryInterface<br/>creates the adapter from a DSN"] -.-> adapter
    adapter --> store[("Redis and others")]
```

- `ObjectCache` implements what WordPress expects. An adapter only saves and gets strings.
- When no adapter can be created, or `isAvailable()` is `false`, `ObjectCache` works with the cache of the request alone.
- The package of a backend is used only when it is installed.

## Adding a backend

### 1. Implement the adapter

Extend `AbstractAdapter` and implement the methods that start with `do`. Exceptions in them are converted to `AdapterException`.

```php
namespace WPPack\Component\Cache\Bridge\Memcached;

use WPPack\Component\Cache\Adapter\AbstractAdapter;

final class MemcachedAdapter extends AbstractAdapter
{
    public function __construct(
        private readonly \Memcached $client,
    ) {}

    public function getName(): string
    {
        return 'memcached';
    }

    protected function doGet(string $key): ?string
    {
        $result = $this->client->get($key);

        return $result === false ? null : (string) $result;
    }

    // ... implement the other do* methods, isAvailable() and close()
}
```

### 2. Implement the factory

```php
namespace WPPack\Component\Cache\Bridge\Memcached;

use WPPack\Component\Cache\Adapter\AdapterDefinition;
use WPPack\Component\Cache\Adapter\AdapterFactoryInterface;
use WPPack\Component\Cache\Adapter\AdapterField;
use WPPack\Component\Cache\Adapter\AdapterInterface;
use WPPack\Component\Dsn\Dsn;

final class MemcachedAdapterFactory implements AdapterFactoryInterface
{
    public static function definitions(): array
    {
        return [
            new AdapterDefinition(
                scheme: 'memcached',
                label: 'Memcached',
                fields: [
                    new AdapterField('host', 'Host', default: '127.0.0.1', dsnPart: 'host'),
                    new AdapterField('port', 'Port', type: 'number', default: '11211', dsnPart: 'port'),
                ],
            ),
        ];
    }

    public function supports(Dsn $dsn): bool
    {
        return $dsn->getScheme() === 'memcached'
            && \extension_loaded('memcached');
    }

    public function create(Dsn $dsn, array $options = []): AdapterInterface
    {
        // Configure the client from the DSN and options → create the adapter
        $client = new \Memcached();
        $client->addServer(
            $dsn->getHost() ?? throw new \InvalidArgumentException('Host is required.'),
            $dsn->getPort() ?? 11211,
        );

        return new MemcachedAdapter($client);
    }
}
```

`definitions()` returns the fields for the settings screen of the [Redis Cache plugin](../../plugins/redis-cache-plugin.md).

### 3. Pass the factory

```php
use WPPack\Component\Cache\Adapter\Adapter;
use WPPack\Component\Cache\ObjectCache;
use WPPack\Component\Cache\ObjectCacheConfig;

$adapter = (new Adapter([new MemcachedAdapterFactory()]))->fromString('memcached://localhost');
$cache = new ObjectCache($adapter, new ObjectCacheConfig(prefix: 'wp:'));
```

The drop-in uses only the factories in `Adapter::FACTORY_CLASSES`. To add a backend to WPPack itself, these changes are needed as well:

- `Adapter::FACTORY_CLASSES` and the list of schemes for `UnsupportedSchemeException`
- `composer.json` in the root (`autoload`, `autoload-dev`, `replace`)
- `individual_components` in `codecov.yml`
- The lists of components (`docs/components/README.md`, `docs/ja/components/README.md`)

A package has this structure:

```
src/Component/Cache/Bridge/{Name}/
├── composer.json
├── README.md
├── src/
│   ├── {Name}AdapterFactory.php    ← Implements AdapterFactoryInterface
│   └── {Name}Adapter.php           ← Extends AbstractAdapter
└── tests/
    ├── {Name}AdapterFactoryTest.php
    └── {Name}AdapterTest.php
```

## Interfaces

### AdapterInterface

```php
interface AdapterInterface
{
    public function getName(): string;

    // Single operations
    public function get(string $key): ?string;
    public function set(string $key, string $value, int $ttl = 0): bool;
    public function add(string $key, string $value, int $ttl = 0): bool;
    public function delete(string $key): bool;

    // Batch operations
    /** @return array<string, ?string> */
    public function getMultiple(array $keys): array;
    /** @return array<string, bool> */
    public function setMultiple(array $values, int $ttl = 0): array;
    /** @return array<string, bool> */
    public function deleteMultiple(array $keys): array;

    // Counters
    public function increment(string $key, int $offset = 1): ?int;
    public function decrement(string $key, int $offset = 1): ?int;

    // Flush (a prefix deletes one group)
    public function flush(string $prefix = ''): bool;

    // Lifecycle
    public function isAvailable(): bool;
    public function close(): void;
}
```

### AdapterFactoryInterface

```php
interface AdapterFactoryInterface
{
    /** @return list<AdapterDefinition> */
    public static function definitions(): array;

    /** Whether the DSN is supported */
    public function supports(Dsn $dsn): bool;

    /** Create an adapter from the DSN */
    public function create(Dsn $dsn, array $options = []): AdapterInterface;
}
```

### HashableAdapterInterface

For adapters that can store hashes. Extending `AbstractHashableAdapter` converts exceptions to `AdapterException`.

```php
interface HashableAdapterInterface extends AdapterInterface
{
    /** @return array<string, string> */
    public function hashGetAll(string $key): array;
    public function hashGet(string $key, string $field): ?string;
    /** @param array<string, string> $fields */
    public function hashSetMultiple(string $key, array $fields): bool;
    /** @param list<string> $fields */
    public function hashDeleteMultiple(string $key, array $fields): bool;
    public function hashDelete(string $key): bool;
}
```

### HashStrategyInterface

Decides which keys are stored as hashes and how their values are converted. Pass it in `hashStrategies` of `ObjectCacheConfig`.

```php
interface HashStrategyInterface
{
    /** Whether this key/group pair is stored as a Hash */
    public function supports(string $key, string $group): bool;

    /**
     * Serialize an array of values into Hash fields
     *
     * @return array<string, string>
     */
    public function serialize(array $value): array;

    /** Deserialize Hash fields into an array of values */
    public function deserialize(array $fields): array;
}
```

| Strategy class | Key | Group |
|-----------|---------|------------|
| `AllOptionsHashStrategy` | `alloptions` | `options` |
| `NotOptionsHashStrategy` | `notoptions` | `options` |
| `SiteOptionsHashStrategy` | `*:all` | `site-options` |
| `SiteNotOptionsHashStrategy` | `*:notoptions` | `site-options` |

## How values are saved

```mermaid
sequenceDiagram
    participant W as WordPress
    participant O as ObjectCache
    participant A as RedisAdapter
    participant R as Redis

    W->>O: wp_cache_set('key', $data)<br/>object-cache.php → set()
    O->>O: Store in the runtime cache
    O->>O: Build the key (prefix + blogId:group:key)
    O->>O: encode($data) (serialize / igbinary / msgpack)
    O->>O: Clamp the TTL to maxTtl
    O->>A: AdapterInterface::set($fullKey, $serialized, $ttl)<br/>→ doSet()
    A->>R: setex($key, $ttl, $value)
```

With [Hash storage](configuration.md#hash-storage-of-alloptions), the flow is as follows. It applies only to `get()`, `set()`, `add()` and `delete()`.

```mermaid
sequenceDiagram
    participant W as WordPress
    participant O as ObjectCache
    participant H as AllOptionsHashStrategy
    participant A as RedisAdapter
    participant R as Redis

    W->>O: wp_cache_set('alloptions', $opts, 'options')
    O->>O: Store in the runtime cache
    O->>H: findHashStrategy('alloptions', 'options') matches
    O->>H: serialize($opts)
    H-->>O: ['option_a' => serialize('val_a'), ...]
    O->>O: Diff against the previous hashState
    O->>A: hashSetMultiple() / hashDeleteMultiple()
    alt No previous hashState
        A->>R: Delete the key and HMSET all fields
    else Previous hashState
        A->>R: HMSET the added and changed fields
        A->>R: HDEL the removed fields
    end

    W->>O: wp_cache_get('alloptions', 'options')
    O->>H: findHashStrategy('alloptions', 'options') matches
    O->>A: HashableAdapterInterface::hashGetAll()
    A->>R: hGetAll($key)
    R-->>O: $fields
    O->>H: deserialize($fields)
    H-->>O: ['option_a' => 'val_a', ...]
    O->>O: Record hashState (for the diff at the next set)
    O->>O: Store in the runtime cache
    O-->>W: $opts
```

## Supported features

What `wp_cache_supports()` returns:

| Feature | Condition |
|------|------|
| `add_multiple` | Always `true` |
| `set_multiple` | Always `true` |
| `get_multiple` | Always `true` |
| `delete_multiple` | Always `true` |
| `flush_runtime` | Always `true` |
| `flush_group` | Always `true` |
| `hash_alloptions` | `hashStrategies` is set and the adapter is a `HashableAdapterInterface` |

## Classes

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
