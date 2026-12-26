# Redis reference

English | [日本語](../../../ja/components/cache/redis/reference.md)

The format of the DSN, the options, how to select the client, and the classes. For the setup, see [Storing the cache in Redis / Valkey](README.md).

## Format of the DSN

```
redis[s]://[[user]:password@][host[:port]][/db-index][?options]
valkey[s]://[[user]:password@][host[:port]][/db-index][?options]
```

| Item | How to set it |
|---|---|
| Scheme | `redis`, `valkey`: TCP. `rediss`, `valkeys`: TLS |
| Password | `redis://secret@host`, `redis://:secret@host`, or the `auth` option (takes precedence) |
| ACL user | `redis://user:secret@host` |
| Database number | `redis://host/2`, or the `dbindex` option. With a socket, only `dbindex` works |
| Socket | `redis:///var/run/redis.sock` |
| Several hosts | `redis:?host[node1:6379]&host[node2:6379]` |

## Options

Set them as query parameters of the DSN or in `CACHE_OPTIONS`, which takes precedence.

| Option | Default | Description |
|---|---|---|
| `auth` | — | Password. In `CACHE_OPTIONS`, also `['user', 'password']` |
| `dbindex` | `0` | Database number |
| `timeout` | `30` | Timeout for connecting, in seconds |
| `read_timeout` | `0` | Timeout for reading, in seconds |
| `persistent` | `0` | `1` keeps the connection for the next request |
| `persistent_id` | — | Identifier of the kept connection |
| `retry_interval` | `0` | Interval between reconnections, in milliseconds |
| `tcp_keepalive` | `0` | Interval of the TCP keepalive, in seconds |
| `redis_cluster` | `false` | Connects to a Cluster |
| `redis_sentinel` | — | Service name of Sentinel |
| `failover` | `none` | [Where a Cluster reads from](README.md#cluster) |
| `host[]` | — | Hosts of a Cluster or of Sentinel |
| `class` | Detected | [Class name of the client](#selecting-the-client) |
| `iam_auth` and others | — | [IAM authentication](elasticache.md#4-set-the-connection) |
| `credential_provider` | — | A Closure that is called when connecting and returns the password or `[user, password]` (only in `CACHE_OPTIONS`) |

Some setups and clients ignore options:

| Setup or client | Ignored options |
|---|---|
| Cluster (ext-redis, Relay) | `dbindex`, `persistent_id`, `retry_interval`, `tcp_keepalive` |
| Sentinel (ext-redis, Relay) | `persistent_id`, `tcp_keepalive` |
| Predis | `persistent_id`, `retry_interval`, `tcp_keepalive`, `failover` |

When `timeout` and `read_timeout` are omitted, Predis uses its own defaults.

## Selecting the client

Set the class name of the client in `CACHE_REDIS_CLIENT` or in the `class` option. `CACHE_REDIS_CLIENT` takes precedence.

```php
define('CACHE_REDIS_CLIENT', 'Relay\Relay');
```

| `class` value | Adapter |
|------------|----------------|
| `Redis` | `RedisAdapter` (`RedisClusterAdapter` with `redis_cluster=1`) |
| `RedisCluster` | `RedisClusterAdapter` |
| `Relay\Relay` | `RelayAdapter` (`RelayClusterAdapter` with `redis_cluster=1`) |
| `Relay\Cluster` | `RelayClusterAdapter` |
| `Predis\Client` | `PredisAdapter` |
| `Predis\ClientInterface` | `PredisAdapter` |

Any other value throws an `AdapterException`.

## Classes

The namespace is `WPPack\Component\Cache\Bridge\Redis\Adapter\`.

| Class | Description |
|-------|------|
| `AbstractNativeAdapter` | Common base class for ext-redis / Relay Standalone |
| `AbstractNativeClusterAdapter` | Common base class for ext-redis / Relay Cluster |
| `RedisAdapter` | ext-redis Standalone / Sentinel adapter |
| `RedisClusterAdapter` | ext-redis Cluster adapter |
| `RelayAdapter` | Relay Standalone / Sentinel adapter |
| `RelayClusterAdapter` | Relay Cluster adapter |
| `PredisAdapter` | Predis adapter (Standalone / Cluster / Sentinel) |
| `RedisAdapterFactory` | DSN factory (auto-detection + `class` option) |

## Running the tests

The tests need Valkey (standalone, Cluster, Sentinel). With Apple container, start it with `bin/test-services up`.

```bash
# Start Valkey (Standalone / Cluster / Sentinel)
docker compose up -d valkey valkey-cluster valkey-sentinel --wait

# Run the tests
vendor/bin/phpunit src/Component/Cache/Bridge/Redis/tests/

# Stop Valkey
docker compose down valkey valkey-cluster valkey-sentinel
```
