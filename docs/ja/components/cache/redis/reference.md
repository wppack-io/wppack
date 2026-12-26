# Redis リファレンス

[English](../../../../components/cache/redis/reference.md) | 日本語

DSN の書式、オプション、クライアントの指定方法、クラスの一覧です。導入の手順は [Redis / Valkey に保存する](README.md)を参照してください。

## DSN の書式

```
redis[s]://[[user]:password@][host[:port]][/db-index][?options]
valkey[s]://[[user]:password@][host[:port]][/db-index][?options]
```

| 項目 | 指定方法 |
|---|---|
| スキーム | `redis`、`valkey`: TCP。`rediss`、`valkeys`: TLS |
| パスワード | `redis://secret@host`、`redis://:secret@host`、または `auth` オプション（優先される） |
| ACL ユーザー | `redis://user:secret@host` |
| データベース番号 | `redis://host/2`、または `dbindex` オプション。ソケットでは `dbindex` だけを使用できる |
| ソケット | `redis:///var/run/redis.sock` |
| 複数のホスト | `redis:?host[node1:6379]&host[node2:6379]` |

## オプション

DSN のクエリパラメータ、または `CACHE_OPTIONS` に指定します。両方にある場合は `CACHE_OPTIONS` が優先されます。

| オプション | デフォルト | 説明 |
|---|---|---|
| `auth` | — | パスワード。`CACHE_OPTIONS` では `['user', 'password']` も指定できる |
| `dbindex` | `0` | データベース番号 |
| `timeout` | `30` | 接続のタイムアウト（秒） |
| `read_timeout` | `0` | 読み取りのタイムアウト（秒） |
| `persistent` | `0` | `1` にすると、接続を次のリクエストでも使用する |
| `persistent_id` | — | 維持する接続の識別子 |
| `retry_interval` | `0` | 再接続の間隔（ミリ秒） |
| `tcp_keepalive` | `0` | TCP keepalive の間隔（秒） |
| `redis_cluster` | `false` | Cluster に接続する |
| `redis_sentinel` | — | Sentinel のサービス名 |
| `failover` | `none` | [Cluster の読み取り先](README.md#cluster) |
| `host[]` | — | Cluster、Sentinel のホスト |
| `class` | 自動検出 | [クライアントのクラス名](#クライアントの指定) |
| `iam_auth` など | — | [IAM 認証](elasticache.md#4-接続を設定する) |
| `credential_provider` | — | 接続時に呼び出され、パスワードまたは `[ユーザー, パスワード]` を返す Closure（`CACHE_OPTIONS` だけ） |

構成やクライアントによって、次のオプションは無視されます。

| 構成、クライアント | 無視されるオプション |
|---|---|
| Cluster（ext-redis、Relay） | `dbindex`、`persistent_id`、`retry_interval`、`tcp_keepalive` |
| Sentinel（ext-redis、Relay） | `persistent_id`、`tcp_keepalive` |
| Predis | `persistent_id`、`retry_interval`、`tcp_keepalive`、`failover` |

Predis で `timeout` と `read_timeout` を省略した場合は、Predis のデフォルト値を使用します。

## クライアントの指定

`CACHE_REDIS_CLIENT`、または `class` オプションに、クライアントのクラス名を指定します。両方にある場合は `CACHE_REDIS_CLIENT` が優先されます。

```php
define('CACHE_REDIS_CLIENT', 'Relay\Relay');
```

| `class` 値 | 使用されるアダプタ |
|------------|----------------|
| `Redis` | `RedisAdapter`（`redis_cluster=1` では `RedisClusterAdapter`） |
| `RedisCluster` | `RedisClusterAdapter` |
| `Relay\Relay` | `RelayAdapter`（`redis_cluster=1` では `RelayClusterAdapter`） |
| `Relay\Cluster` | `RelayClusterAdapter` |
| `Predis\Client` | `PredisAdapter` |
| `Predis\ClientInterface` | `PredisAdapter` |

ほかの値を指定した場合は、`AdapterException` がスローされます。

## クラス

名前空間は `WPPack\Component\Cache\Bridge\Redis\Adapter\` です。

| クラス | 説明 |
|-------|------|
| `AbstractNativeAdapter` | ext-redis / Relay Standalone の共通基底クラス |
| `AbstractNativeClusterAdapter` | ext-redis / Relay Cluster の共通基底クラス |
| `RedisAdapter` | ext-redis Standalone / Sentinel アダプタ |
| `RedisClusterAdapter` | ext-redis Cluster アダプタ |
| `RelayAdapter` | Relay Standalone / Sentinel アダプタ |
| `RelayClusterAdapter` | Relay Cluster アダプタ |
| `PredisAdapter` | Predis アダプタ（Standalone / Cluster / Sentinel） |
| `RedisAdapterFactory` | DSN ファクトリ（自動検出 + `class` オプション） |

## テストの実行

Valkey（Standalone、Cluster、Sentinel）を起動して実行します。Apple container では `bin/test-services up` で起動します。

```bash
# Valkey 起動（Standalone / Cluster / Sentinel）
docker compose up -d valkey valkey-cluster valkey-sentinel --wait

# テスト実行
vendor/bin/phpunit src/Component/Cache/Bridge/Redis/tests/

# Valkey 停止
docker compose down valkey valkey-cluster valkey-sentinel
```
