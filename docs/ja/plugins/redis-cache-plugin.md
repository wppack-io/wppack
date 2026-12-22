# RedisCachePlugin

[English](../../plugins/redis-cache-plugin.md) | 日本語

WordPress の Object Cache を Redis バックエンドで動かすプラグイン。`wppack/cache` の `object-cache.php` ドロップインのインストール管理と、DI コンテナへの `ObjectCache` / `CacheManager` サービス登録を担う。ElastiCache IAM 認証にも対応する。

## 概要

RedisCachePlugin は `wppack/cache` と `wppack/redis-cache` の薄い統合レイヤーです:

- **ドロップイン管理**: プラグイン有効化で `object-cache.php` を `wp-content/` に設置、無効化で削除
- **設定**: 定数・環境変数の `CACHE_DSN`、または設定画面で Redis 接続を構成
- **DI サービス登録**: `ObjectCache`、`CacheManager`、`RedisCacheConfiguration` をコンテナに登録
- **ElastiCache IAM 認証**: DSN クエリパラメータで自動有効化

## アーキテクチャ

### パッケージ構成

```
wppack/cache                ← Object Cache 基盤（ObjectCache, AdapterInterface, drop-in）
    ↑
wppack/redis-cache          ← Redis アダプタ（RedisAdapterFactory, RedisAdapter）
    ↑
wppack/elasticache-auth     ← ElastiCache IAM トークン生成
    ↑
wppack/redis-cache-plugin   ← WordPress 統合（ドロップイン管理, 設定, DI）
```

### レイヤー構成

```
src/Plugin/RedisCachePlugin/
├── wppack-redis-cache.php                        ← Bootstrap（Kernel::registerPlugin）
├── src/
│   ├── RedisCachePlugin.php                      ← PluginInterface 実装
│   ├── Admin/
│   │   ├── RedisCacheSettingsPage.php            ← 設定画面
│   │   └── RedisCacheSettingsController.php      ← 設定 REST API
│   ├── Configuration/
│   │   └── RedisCacheConfiguration.php           ← 設定 VO（CACHE_DSN または保存した設定）
│   └── DependencyInjection/
│       └── RedisCachePluginServiceProvider.php    ← サービス登録
└── tests/
```

### Object Cache フロー

```
┌─ WordPress 起動 ──────────────────────────────┐
│                                                │
│  wp-content/object-cache.php                   │
│    → Composer autoloader                       │
│    → DropInSettings が DSN と設定を取得        │
│    → Adapter::fromDsn($dsn)                    │
│      → RedisAdapter (ext-redis)                │
│        / RelayAdapter / PredisAdapter          │
│    → new ObjectCache($adapter, $config)        │
│    → $GLOBALS['wp_object_cache'] = $objectCache│
│                                                │
└────────────────────────────────────────────────┘
            ↓ WordPress のキャッシュ API
┌─ キャッシュ操作 ──────────────────────────────┐
│                                                │
│  wp_cache_get/set/delete/flush()               │
│    → ObjectCache->get/set/delete/flush()       │
│      → RedisAdapter->get/set/delete/flush()    │
│        → Redis サーバー                        │
│                                                │
└────────────────────────────────────────────────┘
```

Redis に接続できないとき、または DSN がないときは、ドロップインはエラーを出さず、リクエスト内だけのインメモリキャッシュで動作します。

## 依存パッケージ

| パッケージ | 用途 |
|-----------|------|
| wppack/cache | Object Cache 基盤（ObjectCache, ObjectCacheConfig, drop-in） |
| wppack/redis-cache | Redis アダプタ（RedisAdapterFactory, RedisAdapter） |
| wppack/elasticache-auth | ElastiCache IAM 認証（ElastiCacheIamTokenGenerator） |
| wppack/dependency-injection | DI コンテナ |
| wppack/kernel | プラグインブートストラップ（PluginInterface） |
| wppack/hook | WordPress フック統合 |
| wppack/admin, wppack/rest, wppack/role, wppack/site, wppack/http-foundation, wppack/dsn | 設定画面と設定 REST API |

ほかに、ext-redis、ext-relay、`predis/predis` のいずれかが必要です。複数あるときはこの順で選ばれます。

設定画面で DynamoDB / Memcached / APCu を選ぶには、それぞれ `wppack/dynamodb-cache` / `wppack/memcached-cache` / `wppack/apcu-cache` が必要です。

## 名前空間

```
WPPack\Plugin\RedisCachePlugin\
```

## 設定

`CACHE_DSN` を定数または環境変数で定義するか、設定画面で保存して Redis を有効にします。

```php
// wp-config.php

// 必須: Redis 接続 DSN
define('CACHE_DSN', 'redis://127.0.0.1:6379');

// オプション
define('WPPACK_CACHE_PREFIX', 'wp:');              // キープレフィックス（デフォルト: 'wp:'）
define('WPPACK_CACHE_MAX_TTL', 86400);             // 最大 TTL（秒。期限のないキャッシュにも適用）
define('WPPACK_CACHE_HASH_ALLOPTIONS', true);      // alloptions を Redis HASH で管理
define('WPPACK_CACHE_ASYNC_FLUSH', true);           // DEL の代わりに UNLINK を使用
define('WPPACK_CACHE_COMPRESSION', 'zstd');         // 圧縮: 'none', 'zstd', 'lz4', 'lzf'
define('WPPACK_CACHE_REDIS_CLIENT', 'Predis\Client'); // クライアント: 'Redis', 'RedisCluster', 'Relay\Relay', 'Relay\Cluster', 'Predis\Client'（デフォルト: 自動検出）
define('WPPACK_CACHE_OPTIONS', ['timeout' => 5]);   // 接続オプション（DSN のクエリパラメータより優先）
define('WPPACK_CACHE_ENABLED', false);              // ドロップイン無効化（キルスイッチ）
```

`WPPACK_CACHE_REDIS_SERIALIZER`（設定画面の Serializer）には、同じ名前の PHP 拡張があれば `igbinary` か `msgpack` を指定できます。それ以外では PHP の `serialize()` で保存します。値ごとに形式を記録しているので、変更してもキャッシュを消す必要はありません。

### 設定を読む順番

ドロップインは、設定ごとに次の順番で読みます。プラグインのサービスも同じ順番で読みます。

1. 定数（`wp-config.php` の `define`）
2. 同じ名前の環境変数（`WPPACK_CACHE_OPTIONS` と `WPPACK_CACHE_ENABLED` は定数だけ）
3. 設定画面で保存した設定

設定画面で保存した設定は、`CACHE_DSN` が定数にも環境変数にもないときだけ読みます。DSN を定数か環境変数で指定すると、設定画面は読み取り専用になります。定数か環境変数で指定したほかの項目も、画面では変更できません。

ドロップインは WordPress がオプションを読めるようになる前に動くため、保存した設定をデータベースから直接読みます。そのため、保存した設定を使うときは、リクエストごとにクエリが 1 回増えます。

### マルチサイト

オブジェクトキャッシュはインストール全体で 1 つです。そのため設定は、メインネットワークのネットワークオプションに保存します。設定画面はネットワーク管理画面に置かれ、変更には `manage_network_options` 権限が必要です。サイトの管理者は変更できません。

以前の版でサイトごとのオプションに保存した設定は読まれません。設定画面で保存し直してください。

### 設定画面

管理画面の **設定 > Cache** にあります。接続先（Redis Standalone / Cluster / Sentinel、TLS の有無、または DSN の直接入力）とオプションを保存でき、「Test Connection」で動作を確認できます。保存先はオプション `wppack_redis_cache` です。

| メソッド | エンドポイント | 説明 |
|---------|--------------|------|
| GET | `/wppack/v1/cache/settings` | 現在の設定を取得 |
| POST | `/wppack/v1/cache/settings` | 設定を保存 |
| POST | `/wppack/v1/cache/test` | キャッシュの書き込みと読み出しを確認 |

### DSN フォーマット

| スキーム | 説明 |
|---------|------|
| `redis://` | Redis（非 TLS） |
| `rediss://` | Redis（TLS） |
| `valkey://` | Valkey（非 TLS） |
| `valkeys://` | Valkey（TLS） |

```php
// パスワード（記号は URL エンコードする。redis://your-password@... とも書ける）
define('CACHE_DSN', 'redis://:your-password@127.0.0.1:6379');

// ACL ユーザー（Redis 6 以上）
define('CACHE_DSN', 'redis://user:your-password@127.0.0.1:6379');

// DB 番号
define('CACHE_DSN', 'redis://127.0.0.1:6379/2');

// Cluster
define('CACHE_DSN', 'redis:?host[node1:6379]&host[node2:6379]&redis_cluster=1');

// Sentinel
define('CACHE_DSN', 'redis:?host[sentinel1:26379]&host[sentinel2:26379]&redis_sentinel=mymaster');
```

ほかのオプションは [Redis Cache Bridge](../components/cache/redis-cache.md#dsn-オプション) を参照してください。

### ElastiCache IAM 認証

DSN クエリパラメータで IAM 認証を有効化します:

```php
define('CACHE_DSN', 'rediss://my-cluster.xxxxxx.0001.apne1.cache.amazonaws.com:6379?iam_auth=1&iam_region=ap-northeast-1&iam_user_id=my-user');
```

IAM 認証の仕組み:

1. `RedisAdapterFactory` が `iam_auth=1` を検出
2. `ElastiCacheIamTokenGenerator` を生成
3. `createProvider()` で、エンドポイントが属するキャッシュ用の credential_provider クロージャを作成
4. アダプタの `resolveAuth()` が接続時にユーザーとトークンを取得

- TLS 必須（`rediss://` / `valkeys://`）
- `iam_user_id` は必須。ElastiCache の IAM ユーザーは、ユーザー ID とユーザー名を同じにする必要がある
- `iam_region` は省略できる。エンドポイントから読み取る（`apne1` は `ap-northeast-1`）
- 接続ごとに新しいトークンを作る（トークンの有効期限は 15 分）
- ホストには、AWS が表示するエンドポイント（`...cache.amazonaws.com`）を指定する。トークンはキャッシュの名前に対して署名し、その名前をエンドポイントから読み取るため、別のホスト名（CNAME）は使えない
- レプリケーショングループ、クラスター（`host[...]&redis_cluster=1`）、サーバーレスキャッシュで使える
- AWS の認証情報は、IAM ロールや環境変数などの標準の順序で探す。アクセスキーは、設定画面か `iam_access_key` / `iam_secret_key` でも指定できる

## 主要クラス

### RedisCachePlugin

`PluginInterface` 実装。`Kernel::registerPlugin()` で登録される。

```php
namespace WPPack\Plugin\RedisCachePlugin;

final class RedisCachePlugin extends AbstractPlugin
{
    public function register(ContainerBuilder $builder): void;
    public function getCompilerPasses(): array;  // RegisterHookSubscribersPass
    public function boot(Container $container): void;  // 設定画面と設定 REST API の登録
    public function onActivate(): void;          // object-cache.php を設置し、キャッシュを空にする
    public function onDeactivate(): void;        // キャッシュを空にし、object-cache.php を削除（WPPack 製のみ）
}
```

### Configuration\RedisCacheConfiguration

設定 VO。PHP 定数、環境変数、保存した設定に対応。

```php
namespace WPPack\Plugin\RedisCachePlugin\Configuration;

final readonly class RedisCacheConfiguration
{
    public function __construct(
        public string $dsn,              // CACHE_DSN（必須）
        public string $prefix = 'wp:',   // WPPACK_CACHE_PREFIX
        public ?int $maxTtl = null,      // WPPACK_CACHE_MAX_TTL
        public bool $hashAlloptions = false,  // WPPACK_CACHE_HASH_ALLOPTIONS
        public bool $asyncFlush = false,      // WPPACK_CACHE_ASYNC_FLUSH
        public string $compression = 'none',  // WPPACK_CACHE_COMPRESSION
        public string $serializer = 'none',   // WPPACK_CACHE_REDIS_SERIALIZER
    );

    public static function fromEnvironment(): self;
    public static function fromEnvironmentOrOptions(): self;
    public static function hasConfiguration(): bool;
    public static function saved(): array;
}
```

### DependencyInjection\RedisCachePluginServiceProvider

DI サービスプロバイダ。設定画面のサービスは常に登録し、以下のサービスは DSN が設定されているときだけ登録します:

| サービス | 説明 |
|---------|------|
| `RedisCacheConfiguration` | `fromEnvironmentOrOptions()` ファクトリで設定を読み込み |
| `ObjectCache` | `$GLOBALS['wp_object_cache']` を返すファクトリ（ドロップインが初期化済み） |
| `CacheManager` | WordPress キャッシュ API ラッパー |

## ドロップイン管理

`wp-content/object-cache.php` ドロップインは Redis バックエンドの動作に必須です。

### 配置方法

#### 1. プラグイン有効化（通常環境）

WordPress 管理画面でプラグインを有効化すると、`onActivate()` が `object-cache.php` を `wp-content/` に設置します。シンボリックリンクを作り、作れない環境ではコピーします。

- 既にドロップインが存在する場合はスキップ（他プラグインのドロップインを上書きしない）
- `wp-content/` が書き込み不可の場合はサイレントスキップ

#### 2. ビルドステップで配置（CI/CD・Lambda 等）

Lambda やコンテナ等の読み取り専用ファイルシステム環境では、デプロイアーティファクトにドロップインを含めます:

```bash
cp vendor/wppack/cache/drop-in/object-cache.php wp-content/object-cache.php
```

### 無効化時（onDeactivate）

1. `WP_CONTENT_DIR/object-cache.php` が存在し、書き込み可能か確認
2. シンボリックリンクならリンク先、コピーならファイル先頭 512 バイトの `WPPack Object Cache Drop-in` シグネチャを確認
3. WPPack 製のドロップインのみ削除（他のプラグインのドロップインは保護）
4. 読み取り専用ファイルシステムではスキップ

### キルスイッチ（WPPACK_CACHE_ENABLED）

Lambda 等の読み取り専用ファイルシステムでは、プラグイン無効化時にドロップインファイルを削除できません。`CACHE_DSN` が定義済みのままドロップインが残ると、プラグインが無効なのに Redis 接続を試みてしまいます。

`WPPACK_CACHE_ENABLED` を `false` に設定すると、ドロップインは外部キャッシュへの接続を一切行わず、インメモリフォールバック（`ObjectCache(null)`）で動作します:

```php
// wp-config.php
define('WPPACK_CACHE_ENABLED', false);
```

- `WPPACK_CACHE_ENABLED` 未定義 → 通常動作（既存の挙動に影響なし）
- `WPPACK_CACHE_ENABLED` = `true` → 通常動作
- `WPPACK_CACHE_ENABLED` = `false` → インメモリフォールバック（Redis 接続なし）

## 圧縮

`WPPACK_CACHE_COMPRESSION` で Redis に格納するデータの圧縮アルゴリズムを選択できます:

| 値 | 説明 | 要件 |
|---|------|------|
| `none` | 圧縮なし（デフォルト） | — |
| `zstd` | Zstandard | ext-redis / ext-relay の zstd サポート |
| `lz4` | LZ4 | ext-redis / ext-relay の lz4 サポート |
| `lzf` | LZF | ext-redis / ext-relay の lzf サポート |

拡張が指定したアルゴリズムに対応していない場合と、Predis を使う場合は、圧縮せずに保存します。エラーにはなりません。

## Hash 戦略（alloptions）

`WPPACK_CACHE_HASH_ALLOPTIONS=true` を設定すると、WordPress の `alloptions`（自動読み込みされる全オプション）を Redis の HASH データ型で管理します。`notoptions` と、マルチサイトのネットワークオプションのキャッシュも対象です:

- **メリット**: オプション単位の更新が可能になり、メモリ効率と書き込みパフォーマンスが向上
- **制限**: HASH で書き込まれるのは、自動読み込みのオプションを更新・削除したときです。キャッシュが空のとき、WordPress は `alloptions` を `wp_cache_add()` で保存し、これは通常の文字列になるため、それまでは効果がありません。Predis では、その文字列を HASH として読むと例外になります。このオプションには ext-redis か Relay を使ってください
- **要件**: アダプタが `HashableAdapterInterface` を実装していること（Redis のアダプタはすべて対応）

## 関連ドキュメント

- [Cache コンポーネント](../components/cache/README.md)
- [Redis Cache Bridge](../components/cache/redis-cache.md)
- [ElastiCache 認証](../components/cache/elasticache-auth.md)
