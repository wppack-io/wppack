# Redis Cache bridge

English | [日本語](../../ja/components/cache/redis-cache.md)

**Package:** `wppack/redis-cache`
**Namespace:** `WPPack\Component\Cache\Bridge\Redis\`
**Category:** Data

The Redis / Valkey adapters of the Cache component. They follow the DSN format of Symfony Cache, support several Redis client libraries, and provide a fast persistent cache.

## Installation

```bash
composer require wppack/redis-cache
```

You need one of the following Redis clients:

```bash
# ext-redis (recommended, the most widely used)
pecl install redis

# ext-relay (highest performance, in-process cache)
pecl install relay

# Predis (pure PHP, no extension needed)
composer require predis/predis
```

## DSN configuration

```php
// wp-config.php

// Standalone (default)
define('CACHE_DSN', 'redis://127.0.0.1:6379');

// Select a DB index
define('CACHE_DSN', 'redis://127.0.0.1:6379/2');

// Password
define('CACHE_DSN', 'redis://secret@127.0.0.1:6379');

// ACL user
define('CACHE_DSN', 'redis://user:secret@127.0.0.1:6379');

// TLS connection
define('CACHE_DSN', 'rediss://127.0.0.1:6380');

// Valkey
define('CACHE_DSN', 'valkey://127.0.0.1:6379');

// Unix socket
define('CACHE_DSN', 'redis:///var/run/redis.sock');

// Socket + password + DB index
define('CACHE_DSN', 'redis://secret@/var/run/redis.sock?dbindex=2');

// Cluster
define('CACHE_DSN', 'redis:?host[node1:6379]&host[node2:6379]&host[node3:6379]&redis_cluster=1');

// Sentinel
define('CACHE_DSN', 'redis:?host[sentinel1:26379]&host[sentinel2:26379]&redis_sentinel=mymaster');
```

### DSN schemes

These are the adapters used with ext-redis. Relay uses `RelayAdapter` / `RelayClusterAdapter`, and Predis always uses `PredisAdapter`.

| DSN | Adapter | Connection |
|-----|---------|---------|
| `redis://` | RedisAdapter | **TCP**: Redis Standalone |
| `rediss://` | RedisAdapter | **TLS**: Redis over TLS (connects with `tls://`) |
| `valkey://` | RedisAdapter | **TCP**: Valkey Standalone |
| `valkeys://` | RedisAdapter | **TLS**: Valkey over TLS |
| `redis:?...&redis_cluster=1` | RedisClusterAdapter | **Cluster**: Redis Cluster |
| `redis:?...&redis_sentinel=name` | RedisAdapter | **Sentinel**: through Redis Sentinel |

### DSN syntax

```
redis[s]://[[user]:password@][host[:port]][/db-index][?options]
valkey[s]://[[user]:password@][host[:port]][/db-index][?options]
```

- **Password**: Set it in the URL (`redis://:secret@host` or `redis://secret@host`) or with the `auth` query parameter. `redis://user:secret@host` authenticates as an ACL user. URL-encode special characters. `auth` takes precedence over the URL
- **DB index**: Set it in the URL path (`redis://host/2`) or with the `dbindex` query parameter. With a socket, only `dbindex` works
- **Socket**: `redis:///var/run/redis.sock` (omit the host and give the socket file as the path)
- **Multiple hosts**: `redis:?host[node1:6379]&host[node2:6379]` (for Cluster / Sentinel). For Cluster, use `host[...]` even for a single node

### DSN options

| Option | Type | Default | Description |
|-----------|-----|-----------|------|
| `auth` | string | — | Password (can also be set in the URL). In the options array, `['user', 'password']` selects an ACL user |
| `dbindex` | int | `0` | DB number (can also be set with the URL path `/N`) |
| `timeout` | float | `30` | Connection timeout (seconds) |
| `read_timeout` | float | `0` | Read timeout (seconds) |
| `persistent` | int | `0` | Persistent connection (`0` or `1`) |
| `persistent_id` | string | — | Persistent connection ID |
| `retry_interval` | int | `0` | Reconnection interval (milliseconds) |
| `tcp_keepalive` | int | `0` | TCP keepalive (seconds) |
| `redis_cluster` | bool | `false` | Cluster mode |
| `redis_sentinel` | string | — | Sentinel service name |
| `failover` | string | `none` | Failover strategy |
| `host[]` | string[] | — | Multiple hosts (for Cluster / Sentinel), in the form `host[node:port]` |
| `class` | string | auto-detected | Class name of the client ([the `class` option](#choosing-the-client-with-the-class-option)) |
| `serializer` | string | `none` | Client-side serializer (`none`, `php`, `igbinary`, `msgpack`). ext-redis / Relay only. Usually not needed, because `ObjectCache` serializes the data |
| `iam_auth`, `iam_region`, `iam_user_id`, `iam_access_key`, `iam_secret_key` | — | — | [IAM authentication](#iam-authentication) for ElastiCache |

Some options do not work with every connection mode or client:

- **Cluster** (ext-redis / Relay): ignores `dbindex`, `persistent_id`, `retry_interval`, and `tcp_keepalive`
- **Sentinel** (ext-redis / Relay): ignores `persistent_id` and `tcp_keepalive`
- **Predis**: ignores `persistent_id`, `retry_interval`, `tcp_keepalive`, `failover`, and `serializer`. Without `timeout` and `read_timeout`, the defaults of Predis apply

> [!NOTE]
> The drop-in closes its connection at the end of the request. With ext-redis this also closes a connection opened with `persistent`, so the next request does not reuse it.

### Overriding with the options array

The `WPPACK_CACHE_OPTIONS` constant overrides / completes the query parameters of the DSN.

```php
// wp-config.php
define('CACHE_DSN', 'redis://127.0.0.1:6379');
define('WPPACK_CACHE_OPTIONS', [
    'timeout' => 5,
    'read_timeout' => 3,
    'persistent' => 1,
    'dbindex' => 2,
]);
```

Values in `WPPACK_CACHE_OPTIONS` take precedence over the query parameters of the DSN.

The following options cannot be set as query parameters of the DSN:

| Option | Type | Description |
|-----------|-----|------|
| `compression` | string | Compression algorithm (`none`, `zstd`, `lz4`, `lzf`). With the drop-in, set it with `WPPACK_CACHE_COMPRESSION` |
| `async_flush` | bool | Use `UNLINK` instead of `DEL`. With the drop-in, set it with `WPPACK_CACHE_ASYNC_FLUSH` |
| `credential_provider` | Closure | Called on connection. Returns a password or `[user, password]` |

## Connection modes

### Standalone

The simplest setup. Connects directly to a single Redis / Valkey server.

```php
define('CACHE_DSN', 'redis://127.0.0.1:6379');
```

### TLS

`rediss://` (with two s's) or `valkeys://` encrypts the connection with TLS.

```php
define('CACHE_DSN', 'rediss://127.0.0.1:6380');
```

### Unix socket

Omit the host and give the socket file as the path. This connects to a local Redis / Valkey without the TCP overhead.

```php
define('CACHE_DSN', 'redis:///var/run/redis.sock');
```

### Cluster

`redis_cluster=1` selects `RedisClusterAdapter`. A cluster distributes the data over several nodes for high availability and scalability.

```php
define('CACHE_DSN', 'redis:?host[node1:6379]&host[node2:6379]&host[node3:6379]&redis_cluster=1');
```

#### Failover strategies

| Value | Description |
|----|------|
| `none` | No failover (default) |
| `error` | Fall back to the slaves on errors |
| `distribute` | Distribute reads to the slaves |
| `slaves` | Distribute reads preferably to the slaves |

```php
define('CACHE_DSN', 'redis:?host[node1:6379]&host[node2:6379]&redis_cluster=1&failover=distribute');
```

### Sentinel

With `redis_sentinel=<service-name>`, the adapter finds the master through Sentinel and connects to it. After a master failover, it switches to the new master automatically.

```php
define('CACHE_DSN', 'redis:?host[sentinel1:26379]&host[sentinel2:26379]&redis_sentinel=mymaster');
```

When the master requires a password:

```php
define('CACHE_DSN', 'redis://master-pass@?host[sentinel1:26379]&host[sentinel2:26379]&redis_sentinel=mymaster');
```

Authentication to Sentinel itself is not supported. The connections to Sentinel and to the master do not use TLS, even with `rediss://`.

> [!WARNING]
> With Predis, the password of the master and `dbindex` are not used. If you need them, use ext-redis or Relay.

## Client libraries

### Supported clients

| Adapter | Client | Extension / library |
|---------|------------|----------------|
| `RedisAdapter` | `\Redis` | ext-redis |
| `RedisClusterAdapter` | `\RedisCluster` | ext-redis |
| `RelayAdapter` | `\Relay\Relay` | ext-relay |
| `RelayClusterAdapter` | `\Relay\Cluster` | ext-relay |
| `PredisAdapter` | `\Predis\Client` | predis/predis |

### Client auto-detection

`RedisAdapterFactory` detects the available client in this order:

1. **ext-redis** — if `extension_loaded('redis')` is `true`
2. **Relay** — if `extension_loaded('relay')` is `true`
3. **Predis** — if `class_exists(\Predis\Client::class)` is `true`

### Choosing the client with the `class` option

The Symfony-compatible `class` option selects the client explicitly:

```php
// wp-config.php — in the options array
define('WPPACK_CACHE_OPTIONS', ['class' => \Relay\Relay::class]);

// As a DSN query parameter
define('CACHE_DSN', 'redis://127.0.0.1:6379?class=Predis%5CClient');
```

With the drop-in, you can also use the `WPPACK_CACHE_REDIS_CLIENT` constant or environment variable. It takes precedence over `class` in `WPPACK_CACHE_OPTIONS`.

Accepted class names:

| `class` value | Adapter |
|------------|----------------|
| `Redis` | `RedisAdapter` |
| `RedisCluster` | `RedisClusterAdapter` |
| `Relay\Relay` | `RelayAdapter` |
| `Relay\Cluster` | `RelayClusterAdapter` |
| `Predis\Client` | `PredisAdapter` |
| `Predis\ClientInterface` | `PredisAdapter` |

The class is used as given; `redis_cluster=1` does not change it. For a cluster, choose `RedisCluster`, `Relay\Cluster`, or `Predis\Client`. Any other value throws an `AdapterException`.

### Client library comparison

| | PhpRedis (ext-redis) | Relay (ext-relay) | Predis |
|---|---|---|---|
| **Type** | C extension | C extension | Pure PHP library |
| **Installation** | `pecl install redis` | `pecl install relay` | `composer require predis/predis` |
| **Needs a PHP extension** | Yes | Yes | No |
| **Performance** | Fast (C implementation) | Fastest (in-process cache) | Standard (pure PHP) |
| **Data compression** | Yes | Yes | No |
| **In-process cache** | No | Yes | No |
| **Cluster support** | `\RedisCluster` | `\Relay\Cluster` | `['cluster' => 'redis']` |
| **Sentinel support** | Implemented by the adapter | Implemented by the adapter | `['replication' => 'sentinel']` |
| **Shared hosting** | The extension may not be available | The extension may not be available | Always available |
| **License** | PHP License | Proprietary (free to use) | MIT |

> [!WARNING]
> Predis Cluster cannot fetch keys of different slots together. `getMultiple()` (`wp_cache_get_multiple()`) throws an `AdapterException`, so use ext-redis or Relay with a cluster.

### Which client to choose

| Scenario | Recommended client | Reason |
|---------|---------------|------|
| Production (extensions can be installed) | Relay | Highest performance, in-process cache |
| Production (Relay not available) | PhpRedis | Speed of a C extension, data compression |
| Shared hosting | Predis | No extension needed, Composer is enough |
| Development | PhpRedis or Predis | The performance difference hardly matters in development |
| Remote Redis (AWS ElastiCache etc.) | Relay > PhpRedis | The performance difference is large with network I/O |
| Local Redis (same server) | Any | The performance difference is small with a local connection |

## Use on AWS

### Amazon ElastiCache deployment options

To use Redis / Valkey on AWS, choose one of the two deployment options of Amazon ElastiCache.

| | Serverless | Node-based (self-designed) |
|---|---|---|
| **Overview** | Automatic scaling, no capacity management | You control node types, count, and placement |
| **Setup** | Give it a name; created within a minute | Design node types, replica count, and AZ placement |
| **Scaling** | Automatic (vertical and horizontal) | Manual or Auto Scaling (schedule / metrics based) |
| **Availability** | Always Multi-AZ, redundant over 3 AZs, 99.99% SLA | Multi-AZ is optional |
| **Cluster mode** | `cluster mode enabled` only | Enabled or disabled |
| **TLS** | **Always on** (required) | Optional |
| **Encryption at rest** | Always on | Optional |
| **Pricing** | Pay per use (storage GB-hours + processed ECPUs) | Per node hour (up to 55% off with reserved nodes) |
| **Minimum cost** | From $6 per month with Valkey | Depends on the node type |
| **Valkey discount** | 33% cheaper than Redis OSS | 20% cheaper than Redis OSS |
| **Global Datastore** | Not supported | Supported (cross-region replication) |
| **Data tiering** | Not supported | Supported (r6gd nodes + SSD) |
| **Endpoint** | Single endpoint (topology changes are transparent) | Connections to each node (rediscovery needed after topology changes) |

### Which option to choose

| Scenario | Recommended option | Reason |
|---------|-------------|------|
| New projects, unpredictable traffic | Serverless | Automatic scaling, no management |
| Development and staging | Serverless | Starts at a low cost, pay for what you use |
| Production with predictable traffic | Node-based | Reserved nodes optimize the cost |
| Global deployment (several regions) | Node-based | Needs Global Datastore |
| Large data sets (memory + SSD) | Node-based | Needs data tiering |

### DSN examples

#### Serverless

ElastiCache Serverless **always uses TLS** (`rediss://` or `valkeys://`) and supports **cluster mode enabled only**.

```php
// wp-config.php

// Serverless Valkey (TLS required, cluster mode)
define('CACHE_DSN', 'valkeys:?host[my-cache-xxxxx.serverless.apne1.cache.amazonaws.com:6379]&redis_cluster=1');

// With an auth token
define('CACHE_DSN', 'valkeys:?host[my-cache-xxxxx.serverless.apne1.cache.amazonaws.com:6379]&redis_cluster=1&auth=my-auth-token');
```

> [!IMPORTANT]
> Serverless supports cluster mode enabled only, so `redis_cluster=1` is required. Give the endpoint with `host[...]`. In the form `valkeys://host:port?redis_cluster=1`, the host is not used to connect to the cluster. The client must support the Redis Cluster protocol (`\RedisCluster` of ext-redis, `\Relay\Cluster` of ext-relay).

#### Node-based — Standalone (cluster mode disabled)

```php
// wp-config.php

// Primary endpoint (no TLS)
define('CACHE_DSN', 'redis://my-cluster.xxxxx.0001.apne1.cache.amazonaws.com:6379');

// With TLS
define('CACHE_DSN', 'rediss://my-cluster.xxxxx.0001.apne1.cache.amazonaws.com:6379');

// Auth token + TLS
define('CACHE_DSN', 'rediss://my-auth-token@my-cluster.xxxxx.0001.apne1.cache.amazonaws.com:6379');
```

#### Node-based — Cluster (cluster mode enabled)

```php
// wp-config.php

// With the configuration endpoint
define('CACHE_DSN', 'redis:?host[my-cluster.xxxxx.clustercfg.apne1.cache.amazonaws.com:6379]&redis_cluster=1');

// TLS + authentication
define('CACHE_DSN', 'rediss:?host[my-cluster.xxxxx.clustercfg.apne1.cache.amazonaws.com:6379]&redis_cluster=1&auth=my-auth-token');

// Failover strategy (distribute reads to the read replicas)
define('CACHE_DSN', 'redis:?host[my-cluster.xxxxx.clustercfg.apne1.cache.amazonaws.com:6379]&redis_cluster=1&failover=distribute');
```

### IAM authentication

To use IAM authentication with ElastiCache, install the `wppack/elasticache-auth` package. With IAM authentication, a SigV4-signed token is generated for each connection in place of a static password.

```bash
composer require wppack/elasticache-auth
```

```php
// wp-config.php
define('CACHE_DSN', 'rediss://my-cluster.xxxxx.apne1.cache.amazonaws.com:6379');
define('WPPACK_CACHE_OPTIONS', [
    'iam_auth' => true,
    'iam_region' => 'ap-northeast-1',
    'iam_user_id' => 'my-iam-user',
]);
```

> [!TIP]
> For detailed configuration, AWS IAM policies, and troubleshooting, see [elasticache-auth.md](elasticache-auth.md).

### Recommended options

```php
// wp-config.php

define('WPPACK_CACHE_OPTIONS', [
    'timeout' => 5,         // Connection timeout (short, as it is inside the VPC)
    'read_timeout' => 3,    // Read timeout
    'tcp_keepalive' => 60,  // TCP keepalive (against NAT/ELB timeouts)
]);
```

### Choosing between Valkey and Redis OSS

AWS supports both **Valkey** and **Redis OSS** in ElastiCache.

| | Valkey | Redis OSS |
|---|---|---|
| **License** | BSD-3-Clause (fully open source) | SSPL / RSAL (Redis 7.4+) |
| **AWS pricing** | Serverless: 33% lower / node-based: 20% lower | Base price |
| **Compatibility** | Compatible with Redis 7.2 | Redis 7.1+ |
| **AWS recommendation** | Default for new caches | For compatibility with existing environments |

We recommend **Valkey** for new projects. WPPack supports it with the `valkey://` / `valkeys://` schemes, so changing the scheme of the DSN is all it takes to switch.

## Adapter classes

### RedisAdapter

Extends `AbstractNativeAdapter`. It uses the `\Redis` class of ext-redis and covers Standalone, Unix socket, and Sentinel connections. It connects lazily (on first access), optimizes batches (`mGet`, `pipeline`), and deletes by prefix with SCAN.

```php
final class RedisAdapter extends AbstractNativeAdapter
{
    // __construct(array $connectionParams) is defined in the base class

    public function getName(): string { return 'redis'; }
}
```

### RedisClusterAdapter

Extends `AbstractNativeClusterAdapter`. It uses the `\RedisCluster` class of ext-redis and covers Redis Cluster connections. It deletes by prefix with SCAN across the cluster nodes and flushes node by node.

```php
final class RedisClusterAdapter extends AbstractNativeClusterAdapter
{
    // __construct(array $connectionParams) is defined in the base class

    public function getName(): string { return 'redis-cluster'; }
}
```

### RelayAdapter

Extends `AbstractNativeAdapter`. It uses the `\Relay\Relay` class of ext-relay. It has the same structure as `RedisAdapter` and is an API-compatible drop-in replacement.

```php
final class RelayAdapter extends AbstractNativeAdapter
{
    // __construct(array $connectionParams) is defined in the base class

    public function getName(): string { return 'relay'; }
}
```

### RelayClusterAdapter

Extends `AbstractNativeClusterAdapter`. It uses the `\Relay\Cluster` class of ext-relay and has the same structure as `RedisClusterAdapter`.

```php
final class RelayClusterAdapter extends AbstractNativeClusterAdapter
{
    // __construct(array $connectionParams) is defined in the base class

    public function getName(): string { return 'relay-cluster'; }
}
```

### PredisAdapter

Extends `AbstractHashableAdapter`. It uses `\Predis\Client` of the `predis/predis` package and absorbs the API differences of Predis internally (checking status responses, the callback syntax of pipelines, the argument format of SCAN). The options of `\Predis\Client` handle Cluster and Sentinel, so there is no separate cluster adapter.

```php
final class PredisAdapter extends AbstractHashableAdapter
{
    /** @param array<string, mixed> $connectionParams */
    public function __construct(
        private readonly array $connectionParams,
    ) { /* ... */ }

    public function getName(): string { return 'predis'; }
}
```

### RedisAdapterFactory

The factory that creates the right Redis adapter from a DSN. It detects the available client library, and the `class` option selects a client explicitly. The `redis_cluster` parameter switches to the cluster adapter, and `redis_sentinel` passes on the Sentinel settings.

```php
use WPPack\Component\Cache\Adapter\Adapter;

// Auto-detection (ext-redis → Relay → Predis)
$adapter = Adapter::fromDsn('redis://127.0.0.1:6379');

// Choose the client
$adapter = Adapter::fromDsn('redis://127.0.0.1:6379', ['class' => \Relay\Relay::class]);
```

## Quick start

```php
// 1. Set the DSN in wp-config.php
define('CACHE_DSN', 'redis://127.0.0.1:6379');
define('WPPACK_CACHE_PREFIX', 'wp:');

// 2. Install the drop-in
// cp vendor/wppack/cache/drop-in/object-cache.php wp-content/object-cache.php

// 3. The WordPress object cache uses Redis automatically
// CacheManager works transparently
use WPPack\Component\Cache\CacheManager;

$cache = new CacheManager();
$cache->set('key', 'value', 'my_app', 3600);
$data = $cache->get('key', 'my_app');
```

### Programmatic use

You can also use `ObjectCache` directly, without the drop-in.

```php
use WPPack\Component\Cache\Adapter\Adapter;
use WPPack\Component\Cache\ObjectCache;
use WPPack\Component\Cache\ObjectCacheConfig;

$adapter = Adapter::fromDsn('redis://127.0.0.1:6379');
$cache = new ObjectCache($adapter, new ObjectCacheConfig(prefix: 'wp:'));

$cache->set('key', 'value', 'my_group', 3600);
$data = $cache->get('key', 'my_group');
```

## Development with Docker

`docker-compose.yml` includes Valkey (Redis-compatible) services. With Apple container, start them with `bin/test-services up`.

```bash
# Start Valkey (Standalone / Cluster / Sentinel)
docker compose up -d valkey valkey-cluster valkey-sentinel --wait

# Run the tests
vendor/bin/phpunit src/Component/Cache/Bridge/Redis/tests/

# Stop Valkey
docker compose down valkey valkey-cluster valkey-sentinel
```

## Class list

| Class | Description |
|-------|------|
| `Adapter\AbstractNativeAdapter` | Common base class for ext-redis / Relay Standalone |
| `Adapter\AbstractNativeClusterAdapter` | Common base class for ext-redis / Relay Cluster |
| `Adapter\RedisAdapter` | ext-redis Standalone / Sentinel adapter |
| `Adapter\RedisClusterAdapter` | ext-redis Cluster adapter |
| `Adapter\RelayAdapter` | Relay Standalone / Sentinel adapter |
| `Adapter\RelayClusterAdapter` | Relay Cluster adapter |
| `Adapter\PredisAdapter` | Predis adapter (Standalone / Cluster / Sentinel) |
| `Adapter\RedisAdapterFactory` | DSN factory (auto-detection + `class` option) |

## Dependencies

### Required
- **wppack/cache** -- Adapter foundation (`AdapterInterface`, `AbstractHashableAdapter`)
- **wppack/dsn** -- DSN parser (`Dsn`)

### One of these is required
- **ext-redis** -- Redis PHP extension (recommended)
- **ext-relay** -- Relay PHP extension (highest performance)
- **predis/predis** -- Pure PHP Redis client (no extension needed)

### Optional
- **wppack/elasticache-auth** -- IAM authentication for Amazon ElastiCache
