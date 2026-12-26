# Storing the cache in Redis / Valkey

English | [日本語](../../../ja/components/cache/redis/README.md)

`wppack/redis-cache` stores the object cache in Redis or Valkey. It supports standalone servers, Cluster and Sentinel.

## Where to start

| Goal | Page |
|---|---|
| Configure it on a settings screen | [Redis Cache plugin](../../../plugins/redis-cache-plugin.md) |
| Set the connection | [Setting the connection](#setting-the-connection) on this page |
| Connect to Amazon ElastiCache, authenticate with IAM | [Amazon ElastiCache](elasticache.md) |
| Configure compression, asynchronous deletion and more | [Drop-in settings](../configuration.md) |
| Look up the format and options of the DSN | [Reference](reference.md) |

## Installation

```bash
composer require wppack/redis-cache
```

One client is needed as well.

### Choosing a client

| Client | Installation | Characteristics |
|---|---|---|
| ext-redis | `pecl install redis` | The usual choice. Supports compression |
| Relay | See the [official site](https://relay.so) | Also caches in the memory of PHP, which saves round trips to Redis. Supports compression |
| Predis | `composer require predis/predis` | For environments where PHP extensions cannot be installed. No compression |

When several are installed, the order is ext-redis, Relay, Predis. To change it, [select the client](reference.md#selecting-the-client).

Then [put the drop-in in place](../README.md#3-put-the-drop-in-in-place).

## Setting the connection

Set `CACHE_DSN` in `wp-config.php`. `valkey://` and `valkeys://` mean the same as `redis://` and `rediss://`.

| Setup | Value of `CACHE_DSN` |
|---|---|
| One server | `redis://127.0.0.1:6379` |
| A database number | `redis://127.0.0.1:6379/2` |
| Password | `redis://secret@127.0.0.1:6379` |
| ACL user | `redis://user:secret@127.0.0.1:6379` |
| TLS | `rediss://127.0.0.1:6380` |
| Unix socket | `redis:///var/run/redis.sock` |
| Cluster | `redis:?host[node1:6379]&host[node2:6379]&redis_cluster=1` |
| Sentinel | `redis:?host[sentinel1:26379]&host[sentinel2:26379]&redis_sentinel=mymaster` |

URL-encode special characters in the password.

Timeouts and the like go into `CACHE_OPTIONS`.

```php
define('CACHE_OPTIONS', [
    'timeout' => 5,      // connecting, in seconds
    'read_timeout' => 3, // reading, in seconds
    'persistent' => 1,   // keep the connection for the next request
]);
```

### Cluster

List the nodes in `host[]`. `failover` configures reading from replicas.

| `failover` | Behavior |
|---|---|
| `none` (default) | Reads only from the primaries |
| `error` | Reads from a replica when the primary cannot be reached |
| `distribute` | Spreads reads over the primaries and the replicas |
| `slaves` | Spreads reads over the replicas |

`failover` does not work with Predis. Predis also cannot fetch several keys at once on a Cluster, so `wp_cache_get_multiple()` fetches them one by one.

### Sentinel

With the service name in `redis_sentinel`, the address of the primary comes from Sentinel. The password of the primary goes before the host.

```php
define('CACHE_DSN', 'redis://master-pass@?host[sentinel1:26379]&host[sentinel2:26379]&redis_sentinel=mymaster');
```

Authentication at Sentinel itself and TLS connections are not supported.

## Using it directly in code

You can also create a cache of its own, without the drop-in.

```php
use WPPack\Component\Cache\Adapter\Adapter;
use WPPack\Component\Cache\ObjectCache;
use WPPack\Component\Cache\ObjectCacheConfig;

$adapter = Adapter::fromDsn('redis://127.0.0.1:6379');
$cache = new ObjectCache($adapter, new ObjectCacheConfig(prefix: 'wp:'));

$cache->set('key', 'value', 'my_group', 3600);
$data = $cache->get('key', 'my_group');
```
