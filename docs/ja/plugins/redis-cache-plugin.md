# RedisCachePlugin

[English](../../plugins/redis-cache-plugin.md) | 日本語

WordPress のオブジェクトキャッシュを Redis または Valkey に保存するプラグインです。`object-cache.php` ドロップインの作成と、管理画面での設定に対応しています。

```mermaid
flowchart LR
    wp["wp_cache_get()<br/>wp_cache_set()"] --> dropin["wp-content/object-cache.php"] --> redis[("Redis / Valkey")]
```

| 目的 | 方法 |
|---|---|
| 接続先を設定する | [**設定 > キャッシュ**](#管理画面で設定する)、または [`CACHE_DSN`](#定数または環境変数で設定する) |
| Amazon ElastiCache に接続する、IAM で認証する | [Amazon ElastiCache に接続する](../components/cache/redis/elasticache.md) |
| 圧縮、有効期限の上限などを設定する | [ドロップインの設定](../components/cache/configuration.md) |
| Lambda などの読み取り専用のファイルシステムで使用する | [ドロップインの配置](#ドロップインの配置) |
| 一時的に接続を停止する | [`CACHE_ENABLED`](#接続を停止する) |

## セットアップ

PHP 8.2 以降と WordPress 7.2 以降が必要です。

### 1. インストールする

```bash
composer require wppack/redis-cache-plugin
```

ext-redis、Relay、Predis のいずれかも必要です（[クライアントの選択](../components/cache/redis/README.md#クライアントの選択)）。

プラグインを有効化すると、`wp-content/object-cache.php` が作成され、キャッシュが空になります。

### 2. 接続先を設定する

次のどちらかの方法で設定します。接続先を設定していない場合と、接続できない場合は、エラーを表示せず、リクエスト内だけのキャッシュで動作します。

#### 管理画面で設定する

**設定 > キャッシュ**で**プロバイダー**を選択し、項目を入力して保存します。

| プロバイダー | 必要なパッケージ |
|---|---|
| Redis Standalone、Redis Cluster、Redis Sentinel | — |
| Amazon DynamoDB | `wppack/dynamodb-cache` |
| Memcached | `wppack/memcached-cache` |
| APCu | `wppack/apcu-cache` |
| DSN の直接入力 | DSN に対応するパッケージ |

保存後に**接続テスト**を選択すると、キャッシュの書き込みと読み取りを確認します。

ドロップインはデータベースから設定を取得するため、管理画面の設定を使用すると、リクエストごとにクエリが 1 回増えます。

#### 定数または環境変数で設定する

```php
// wp-config.php
define('CACHE_DSN', 'redis://127.0.0.1:6379');
```

パスワード、TLS、Cluster、Sentinel の指定方法は、[接続先の設定](../components/cache/redis/README.md#接続先の設定)を参照してください。

## 設定項目

| 管理画面の項目 | 定数・環境変数 | デフォルト | 内容 |
|---|---|---|---|
| プロバイダーと接続情報 | `CACHE_DSN` | — | 接続先 |
| キープレフィックス | `CACHE_PREFIX` | `wp:` | キーの接頭辞 |
| 最大 TTL | `CACHE_MAX_TTL` | 制限なし | [有効期限の上限](../components/cache/configuration.md#有効期限の上限)（秒） |
| alloptions ハッシュ | `CACHE_HASH_ALLOPTIONS` | `false` | [自動読み込みのオプションの Hash 格納](../components/cache/configuration.md#alloptions-の-hash-格納) |
| 非同期フラッシュ | `CACHE_ASYNC_FLUSH` | `false` | [非同期の削除](../components/cache/configuration.md#非同期の削除) |
| 圧縮 | `CACHE_COMPRESSION` | `none` | [圧縮](../components/cache/configuration.md#圧縮)（`zstd`、`lz4`、`lzf`） |
| シリアライザー | `CACHE_REDIS_SERIALIZER` | `none` | [シリアライザ](../components/cache/configuration.md#シリアライザ)（`igbinary`、`msgpack`） |
| クライアントライブラリ | `CACHE_REDIS_CLIENT` | 自動検出 | [クライアントのクラス名](../components/cache/redis/reference.md#クライアントの指定) |
| — | `CACHE_OPTIONS` | — | 接続のオプション（配列、環境変数では JSON） |
| — | `CACHE_ENABLED` | `true` | `false` の場合は[接続を停止する](#接続を停止する) |

- 優先順位は、定数、環境変数、管理画面の設定の順です。
- `CACHE_DSN` を定数または環境変数で設定すると、管理画面の設定はすべて使用されず、変更もできません。
- 管理画面の設定を使用する場合も、定数または環境変数で設定した項目は、管理画面では変更できません。

### マルチサイト

オブジェクトキャッシュは、インストール全体で 1 つです。設定画面はネットワーク管理画面にあり、変更には `manage_options` 権限に加えて `manage_network_options` 権限が必要です。設定は、メインネットワークのネットワークオプションに保存します。

## ドロップインの配置

プラグインを有効化すると、`wppack/cache` のファイルへのシンボリックリンクを `wp-content/object-cache.php` に作成します。作成できない環境ではコピーします。

次の場合は作成しません。

- `object-cache.php` がすでに存在する
- `wp-content` に書き込めない

Lambda やコンテナなど、ファイルシステムが読み取り専用の環境では、デプロイするファイルに含めます。

```bash
cp vendor/wppack/cache/drop-in/object-cache.php wp-content/object-cache.php
```

プラグインを無効化すると、キャッシュを空にし、ドロップインを削除します。WPPack が作成したものではないファイルと、書き込めないファイルは削除しません。

## 接続を停止する

読み取り専用のファイルシステムでは、プラグインを無効化してもドロップインが残り、`CACHE_DSN` の接続先を使用し続けます。`CACHE_ENABLED` を `false` にすると、外部に接続せず、リクエスト内だけのキャッシュを使用します。

```php
// wp-config.php
define('CACHE_ENABLED', false);
```

## 内部構成

接続先を設定すると、プラグインは次のサービスを DI コンテナに登録します。

| サービス | 内容 |
|---|---|
| `RedisCacheConfiguration` | 現在の設定。ドロップインと同じ順序で取得する |
| `ObjectCache` | ドロップインが作成した `$GLOBALS['wp_object_cache']` |
| `CacheManager` | [WordPress のキャッシュ API のラッパー](../components/cache/usage.md) |

設定画面は、次の REST API を使用します。設定は、オプション `wppack_redis_cache` に保存します。

| メソッド | エンドポイント | 説明 |
|---|---|---|
| GET | `/wppack/v1/cache/settings` | 設定を取得する |
| POST | `/wppack/v1/cache/settings` | 設定を保存する |
| POST | `/wppack/v1/cache/test` | キャッシュの書き込みと読み取りを確認する |

## 関連ドキュメント

- [Redis / Valkey に保存する](../components/cache/redis/README.md): 構成ごとの接続先の設定
- [Cache コンポーネント](../components/cache/README.md)
