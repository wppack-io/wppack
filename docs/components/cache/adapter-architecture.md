# Adapter architecture

English | [日本語](../../ja/components/cache/adapter-architecture.md)

The object cache drop-in of the Cache component uses the same **Adapter / Bridge pattern** as the Mailer component. Each backend (Redis, Memcached, DynamoDB, etc.) has its own bridge package, and the core `wppack/cache` package does not depend on any particular backend.

## Overview

```
wppack/cache (core)
├── ObjectCache          ← WP_Object_Cache engine
├── ObjectCacheConfig    ← ObjectCache configuration VO
├── DropInSettings       ← Resolves the drop-in settings
├── CacheManager         ← WordPress Object Cache API wrapper
├── Adapter/
│   ├── AdapterInterface           ← Persistence contract
│   ├── AbstractAdapter            ← Template method base class
│   ├── HashableAdapterInterface   ← Redis Hash contract (extends AdapterInterface)
│   ├── AbstractHashableAdapter    ← Template method base class for Hash operations
│   ├── AdapterFactoryInterface    ← Factory contract
│   ├── AdapterDefinition          ← Metadata of an adapter type
│   ├── AdapterField               ← Metadata of a configuration field
│   └── Adapter                    ← Factory registry (DSN → adapter)
├── Strategy/
│   ├── HashStrategyInterface      ← Hash storage strategy contract
│   ├── AllOptionsHashStrategy        ← Hash storage of alloptions
│   ├── NotOptionsHashStrategy        ← Hash storage of notoptions
│   ├── SiteOptionsHashStrategy       ← Hash storage of site-options
│   └── SiteNotOptionsHashStrategy    ← Hash storage of site-notoptions
└── Exception/

wppack/redis-cache (Bridge)
└── Adapter/
    ├── RedisAdapterFactory       ← Implements AdapterFactoryInterface
    ├── AbstractNativeAdapter      ← Common base for ext-redis / Relay Standalone
    ├── AbstractNativeClusterAdapter ← Common base for ext-redis / Relay Cluster
    ├── RedisAdapter               ← ext-redis Standalone
    ├── RedisClusterAdapter        ← ext-redis Cluster
    ├── RelayAdapter               ← ext-relay Standalone
    ├── RelayClusterAdapter        ← ext-relay Cluster
    └── PredisAdapter              ← Predis
```

The `WPPack\Component\Dsn\Dsn` class of the `wppack/dsn` package parses the DSN.

## Core classes

### `AdapterInterface`

The contract of the persistence layer. It only stores and retrieves raw strings. `ObjectCache` handles serialization, groups, and the runtime cache, so an adapter behaves as a pure key-value store.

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

### `AbstractAdapter`

A template method base class. Its `execute()` wrapper converts every exception to an `AdapterException`.

It has a `protected bool $asyncFlush` property. When it is `true`, the Redis `DEL` command is replaced with `UNLINK` (asynchronous deletion). The adapters of the Redis bridge read the value from `connectionParams['async_flush']` in their constructor.

```php
abstract class AbstractAdapter implements AdapterInterface
{
    protected bool $asyncFlush = false;

    // Subclasses implement these
    abstract protected function doGet(string $key): ?string;
    abstract protected function doSet(string $key, string $value, int $ttl = 0): bool;
    abstract protected function doAdd(string $key, string $value, int $ttl = 0): bool;
    abstract protected function doDelete(string $key): bool;
    // ... the other do* methods

    // Public methods go through execute(), which unifies exceptions
    public function get(string $key): ?string
    {
        return $this->execute(fn(): ?string => $this->doGet($key));
    }

    protected function execute(\Closure $operation): mixed
    {
        try {
            return $operation();
        } catch (AdapterException $e) {
            throw $e;
        } catch (\Throwable $e) {
            throw new AdapterException($e->getMessage(), 0, $e);
        }
    }
}
```

### `HashableAdapterInterface`

The contract for Redis Hash operations. It extends `AdapterInterface` with Hash-specific methods. Following the ISP (Interface Segregation Principle), it is a separate interface rather than part of `AdapterInterface`. Backends without Hash operations (Memcached, APCu, DynamoDB) only need to implement `AdapterInterface`.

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

### `AbstractHashableAdapter`

A template method base class that extends `AbstractAdapter` and implements `HashableAdapterInterface`. Subclasses implement protected methods such as `doHashGetAll()` and `doHashGet()`.

```php
abstract class AbstractHashableAdapter extends AbstractAdapter implements HashableAdapterInterface
{
    abstract protected function doHashGetAll(string $key): array;
    abstract protected function doHashGet(string $key, string $field): ?string;
    abstract protected function doHashSetMultiple(string $key, array $fields): bool;
    abstract protected function doHashDeleteMultiple(string $key, array $fields): bool;
    abstract protected function doHashDelete(string $key): bool;

    public function hashGetAll(string $key): array
    {
        return $this->execute(fn() => $this->doHashGetAll($key));
    }
    // ... the other methods go through execute() in the same way
}
```

### `HashStrategyInterface`

The contract of a strategy that stores certain cache keys as a Redis Hash. `ObjectCache` tries the registered strategies in order and turns the call into Hash operations with the one that matches.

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

### `AdapterFactoryInterface`

The contract of a factory that creates an adapter from a DSN. `definitions()` returns the supported adapter types and their configuration fields as `AdapterDefinition` objects. The settings page of RedisCachePlugin uses them to show its input fields and builds a DSN from the input with `AdapterDefinition::buildDsn()`.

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

### `Adapter` (registry)

The registry of the factories. It tries the registered `AdapterFactoryInterface` implementations in order and creates the adapter that matches the DSN.

```php
final class Adapter
{
    // Registered factory classes (skipped when their bridge package is not installed)
    private const FACTORY_CLASSES = [
        RedisAdapterFactory::class,
        DynamoDbAdapterFactory::class,
        MemcachedAdapterFactory::class,
        ApcuAdapterFactory::class,
    ];

    // Static method: create an adapter from a DSN string
    public static function fromDsn(string $dsn, array $options = []): AdapterInterface;

    // Instance methods: custom factories can be injected
    public function __construct(private readonly iterable $factories) {}
    public function fromString(string $dsn, array $options = []): AdapterInterface;
    public function create(Dsn $dsn, array $options = []): AdapterInterface;
}
```

**Two ways to use it:**

```php
// 1. Static method (detects from FACTORY_CLASSES)
$adapter = Adapter::fromDsn('redis://127.0.0.1:6379');

// 2. Constructor injection (custom factories can be added)
$registry = new Adapter([
    new RedisAdapterFactory(),
    new MyCustomAdapterFactory(),
]);
$adapter = $registry->fromString('custom://localhost');
```

Each entry of `FACTORY_CLASSES` is guarded by `class_exists()` and is skipped when its bridge package is not installed. When no factory matches, `create()` throws an `UnsupportedSchemeException`.

### `Dsn`

The DSN string parser of the `wppack/dsn` package (`WPPack\Component\Dsn\Dsn`). It supports the special DSN forms of Redis / Valkey (multiple hosts, Unix sockets, etc.).

```php
use WPPack\Component\Dsn\Dsn;

$dsn = Dsn::fromString('redis://secret@127.0.0.1:6379/2?timeout=5');

$dsn->getScheme();              // 'redis'
$dsn->getHost();                // '127.0.0.1'
$dsn->getPort();                // 6379
$dsn->getUser();                // 'secret'
$dsn->getPassword();            // null (set for the form 'user:password@')
$dsn->getPath();                // '/2'
$dsn->getOption('timeout');     // '5'
$dsn->getArrayOption('host');   // [] (empty for a single host)

// Multi-host DSN
$dsn = Dsn::fromString('redis:?host[node1:6379]&host[node2:6379]&redis_cluster=1');
$dsn->getHost();                // null
$dsn->getArrayOption('host');   // ['node1:6379', 'node2:6379']
$dsn->getOption('redis_cluster'); // '1'
```

## Structure of a bridge package

### Directory layout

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

### Namespace

```
WPPack\Component\Cache\Bridge\{Name}\
```

Only the Redis bridge, which has several adapters, puts its classes in `src/Adapter/` (`WPPack\Component\Cache\Bridge\Redis\Adapter\`).

### composer.json

```json
{
    "name": "wppack/{name}-cache",
    "require": {
        "php": "^8.2",
        "wppack/cache": "^1.0",
        "wppack/dsn": "^1.0"
    }
}
```

## Adding a new bridge package

This section uses `wppack/memcached-cache` as an example (the code is simplified).

### 1. Implement the factory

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

### 2. Implement the adapter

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

### 3. Register it

Add the factory class to `Adapter::FACTORY_CLASSES`, and add its scheme to the list in the `UnsupportedSchemeException` that `create()` throws:

```php
private const FACTORY_CLASSES = [
    RedisAdapterFactory::class,
    DynamoDbAdapterFactory::class,
    MemcachedAdapterFactory::class,  // added
    ApcuAdapterFactory::class,
];
```

Because of the `class_exists()` guard, the entry is skipped when `wppack/memcached-cache` is not installed.

### 4. Monorepo configuration

Add it to the root `composer.json`:

```json
{
    "autoload": {
        "psr-4": {
            "WPPack\\Component\\Cache\\Bridge\\Memcached\\": "src/Component/Cache/Bridge/Memcached/src/"
        }
    },
    "autoload-dev": {
        "psr-4": {
            "WPPack\\Component\\Cache\\Bridge\\Memcached\\Tests\\": "src/Component/Cache/Bridge/Memcached/tests/"
        }
    },
    "replace": {
        "wppack/memcached-cache": "self.version"
    }
}
```

Also add it to `individual_components` in `codecov.yml` and to the lists in `docs/components/README.md` / `docs/ja/components/README.md`.

## Data flow

### Normal path (blob storage)

```
WordPress                    WPPack
─────────                    ──────
wp_cache_set('key', $data)
    │
    ▼
object-cache.php
    │
    ▼
ObjectCache::set()
    ├── Store in the runtime cache
    ├── Build the key (prefix + blogId:group:key)
    ├── encode($data) (serialize / igbinary / msgpack)
    ├── Clamp the TTL to maxTtl
    └── AdapterInterface::set($fullKey, $serialized, $ttl)
            │
            ▼
        RedisAdapter::doSet()
            │
            ▼
        \Redis::setex($key, $ttl, $value)
```

### Hash storage path (alloptions etc.)

When `WPPACK_CACHE_HASH_ALLOPTIONS` is enabled and the adapter implements `HashableAdapterInterface` (applies to `get()` / `set()` / `add()` / `delete()`; other operations such as `getMultiple()` use the normal path):

```
WordPress                           WPPack
─────────                           ──────
wp_cache_set('alloptions', $opts, 'options')
    │
    ▼
ObjectCache::set()
    ├── Store in the runtime cache
    ├── findHashStrategy('alloptions', 'options')
    │       → AllOptionsHashStrategy matches
    ├── strategy->serialize($opts)
    │       → ['option_a' => serialize('val_a'), 'option_b' => serialize('val_b'), ...]
    ├── Diff against the previous hashState
    │       → Added/changed fields: HMSET
    │       → Removed fields: HDEL
    │       → No previous hashState: delete the key and HMSET all fields
    └── HashableAdapterInterface::hashSetMultiple() / hashDeleteMultiple()
            │
            ▼
        RedisAdapter::doHashSetMultiple()
            │
            ▼
        \Redis::hMSet($key, $fields)

wp_cache_get('alloptions', 'options')
    │
    ▼
ObjectCache::get()
    ├── findHashStrategy('alloptions', 'options')
    │       → AllOptionsHashStrategy matches
    ├── HashableAdapterInterface::hashGetAll()
    │       → \Redis::hGetAll($key)
    ├── strategy->deserialize($fields)
    │       → ['option_a' => 'val_a', 'option_b' => 'val_b', ...]
    ├── Record hashState (for the diff at the next set)
    └── Store in the runtime cache
```

## Use in the object cache drop-in

`object-cache.php` collects the settings with `DropInSettings::resolve()`, creates the adapter from the DSN with `Adapter::fromDsn()`, and sets the options with `ObjectCacheConfig`:

```php
// object-cache.php (simplified)
function wp_cache_init(): void
{
    // Constants → environment variables → settings saved on the settings page of the Redis Cache plugin
    $settings = DropInSettings::resolve(
        static fn(): array => DropInSettings::savedIn($GLOBALS['wpdb']),
    );
    $adapter = null;

    if ($settings->dsn !== null) {
        try {
            $options = defined('WPPACK_CACHE_OPTIONS') ? WPPACK_CACHE_OPTIONS : [];
            $options['key_prefix'] ??= $settings->prefix;
            if ($settings->asyncFlush) {
                $options['async_flush'] = true;
            }
            if ($settings->compression !== 'none') {
                $options['compression'] = $settings->compression;
            }
            if ($settings->clientLibrary !== '') {
                $options['class'] = $settings->clientLibrary;
            }
            $adapter = Adapter::fromDsn($settings->dsn, $options);

            if (!$adapter->isAvailable()) {
                $adapter = null;  // Graceful degradation
            }
        } catch (\Throwable) {
            $adapter = null;
        }
    }

    $config = new ObjectCacheConfig(
        prefix: $settings->prefix,
        hashStrategies: $settings->hashAlloptions ? [/* the 4 Hash strategies */] : [],
        maxTtl: $settings->maxTtl,
        serializer: $settings->serializer,
    );

    $GLOBALS['wp_object_cache'] = new ObjectCache($adapter, $config);
}
```

`ObjectCache` takes a `?AdapterInterface` (nullable). When the adapter is `null`, it works with the runtime array only.

## Class list

| Class | Package | Description |
|-------|-----------|------|
| `Adapter\AdapterInterface` | wppack/cache | Persistence contract |
| `Adapter\AbstractAdapter` | wppack/cache | Template method base (unifies exceptions) |
| `Adapter\AdapterFactoryInterface` | wppack/cache | Factory contract |
| `Adapter\Adapter` | wppack/cache | Factory registry (DSN → adapter) |
| `Adapter\HashableAdapterInterface` | wppack/cache | Contract for Hash operations (separate per ISP) |
| `Adapter\AbstractHashableAdapter` | wppack/cache | Template method base for Hash operations |
| `Adapter\AdapterDefinition` | wppack/cache | Metadata of an adapter type |
| `Adapter\AdapterField` | wppack/cache | Metadata of a configuration field |
| `Strategy\HashStrategyInterface` | wppack/cache | Hash storage strategy contract |
| `Strategy\AllOptionsHashStrategy` | wppack/cache | Hash storage of alloptions |
| `Strategy\NotOptionsHashStrategy` | wppack/cache | Hash storage of notoptions |
| `Strategy\SiteOptionsHashStrategy` | wppack/cache | Hash storage of site-options |
| `Strategy\SiteNotOptionsHashStrategy` | wppack/cache | Hash storage of site-notoptions |
| `ObjectCache` | wppack/cache | WP_Object_Cache engine |
| `ObjectCacheConfig` | wppack/cache | ObjectCache configuration VO |
| `DropInSettings` | wppack/cache | Resolves the drop-in settings |
| `WPPack\Component\Dsn\Dsn` | wppack/dsn | DSN parser |
| `Bridge\Redis\Adapter\RedisAdapterFactory` | wppack/redis-cache | Redis factory |
| `Bridge\Redis\Adapter\AbstractNativeAdapter` | wppack/redis-cache | Common base for ext-redis / Relay Standalone |
| `Bridge\Redis\Adapter\AbstractNativeClusterAdapter` | wppack/redis-cache | Common base for ext-redis / Relay Cluster |
| `Bridge\Redis\Adapter\RedisAdapter` | wppack/redis-cache | ext-redis Standalone |
| `Bridge\Redis\Adapter\RedisClusterAdapter` | wppack/redis-cache | ext-redis Cluster |
| `Bridge\Redis\Adapter\RelayAdapter` | wppack/redis-cache | Relay Standalone |
| `Bridge\Redis\Adapter\RelayClusterAdapter` | wppack/redis-cache | Relay Cluster |
| `Bridge\Redis\Adapter\PredisAdapter` | wppack/redis-cache | Predis |
| `Bridge\DynamoDb\DynamoDbAdapterFactory` | wppack/dynamodb-cache | DynamoDB factory |
| `Bridge\DynamoDb\DynamoDbAdapter` | wppack/dynamodb-cache | DynamoDB |
| `Bridge\Memcached\MemcachedAdapterFactory` | wppack/memcached-cache | Memcached factory |
| `Bridge\Memcached\MemcachedAdapter` | wppack/memcached-cache | Memcached |
| `Bridge\Apcu\ApcuAdapterFactory` | wppack/apcu-cache | APCu factory |
| `Bridge\Apcu\ApcuAdapter` | wppack/apcu-cache | APCu |
