# Redis / Valkey に保存する

[English](../../../../components/cache/redis/README.md) | 日本語

`wppack/redis-cache` は、オブジェクトキャッシュを Redis または Valkey に保存するパッケージです。Standalone、Cluster、Sentinel の各構成に対応しています。

## 目的別の案内

| 目的 | ページ |
|---|---|
| 設定画面で設定する | [Redis Cache プラグイン](../../../plugins/redis-cache-plugin.md) |
| 接続先を設定する | このページの[接続先の設定](#接続先の設定) |
| Amazon ElastiCache に接続する、IAM で認証する | [Amazon ElastiCache](elasticache.md) |
| 圧縮、非同期の削除などを設定する | [ドロップインの設定](../configuration.md) |
| DSN の書式とオプションを調べる | [リファレンス](reference.md) |

## インストール

```bash
composer require wppack/redis-cache
```

クライアントも 1 つ必要です。

### クライアントの選択

| クライアント | インストール | 特徴 |
|---|---|---|
| ext-redis | `pecl install redis` | 標準的な選択肢。圧縮に対応 |
| Relay | [公式サイト](https://relay.so)の手順 | PHP のメモリにもキャッシュし、Redis との通信を減らす。圧縮に対応 |
| Predis | `composer require predis/predis` | PHP 拡張をインストールできない環境向け。圧縮には非対応 |

複数ある場合は、ext-redis、Relay、Predis の順に使用します。変更するには、[クライアントを指定](reference.md#クライアントの指定)します。

その後、[ドロップインを配置](../README.md#3-ドロップインを配置する)します。

## 接続先の設定

`wp-config.php` の `CACHE_DSN` に指定します。`valkey://` と `valkeys://` は、`redis://` と `rediss://` と同じ意味です。

| 構成 | `CACHE_DSN` の値 |
|---|---|
| 1 台のサーバー | `redis://127.0.0.1:6379` |
| データベース番号を指定 | `redis://127.0.0.1:6379/2` |
| パスワード | `redis://secret@127.0.0.1:6379` |
| ACL ユーザー | `redis://user:secret@127.0.0.1:6379` |
| TLS | `rediss://127.0.0.1:6380` |
| Unix ソケット | `redis:///var/run/redis.sock` |
| Cluster | `redis:?host[node1:6379]&host[node2:6379]&redis_cluster=1` |
| Sentinel | `redis:?host[sentinel1:26379]&host[sentinel2:26379]&redis_sentinel=mymaster` |

パスワードの記号は URL エンコードします。

タイムアウトなどは `CACHE_OPTIONS` に指定します。

```php
define('CACHE_OPTIONS', [
    'timeout' => 5,      // 接続（秒）
    'read_timeout' => 3, // 読み取り（秒）
    'persistent' => 1,   // 接続を次のリクエストでも使用する
]);
```

### Cluster

`host[]` にはノードを列挙します。`failover` で、レプリカからの読み取りを設定できます。

| `failover` | 動作 |
|---|---|
| `none`（デフォルト） | プライマリからだけ読み取る |
| `error` | プライマリに接続できない場合に、レプリカから読み取る |
| `distribute` | プライマリとレプリカに読み取りを分散する |
| `slaves` | レプリカに読み取りを分散する |

Predis では `failover` を使用できません。また、複数のキーをまとめて取得できないため、`wp_cache_get_multiple()` はキーごとに取得します。

### Sentinel

`redis_sentinel` にサービス名を指定すると、Sentinel からプライマリの接続先を取得します。プライマリのパスワードは、ホストの前に指定します。

```php
define('CACHE_DSN', 'redis://master-pass@?host[sentinel1:26379]&host[sentinel2:26379]&redis_sentinel=mymaster');
```

Sentinel 自体の認証と、TLS による接続には対応していません。

## コードから直接使用する

ドロップインを使用せず、独立したキャッシュを作成することもできます。

```php
use WPPack\Component\Cache\Adapter\Adapter;
use WPPack\Component\Cache\ObjectCache;
use WPPack\Component\Cache\ObjectCacheConfig;

$adapter = Adapter::fromDsn('redis://127.0.0.1:6379');
$cache = new ObjectCache($adapter, new ObjectCacheConfig(prefix: 'wp:'));

$cache->set('key', 'value', 'my_group', 3600);
$data = $cache->get('key', 'my_group');
```
