# Cache コンポーネント

[English](../../../components/cache/README.md) | 日本語

WordPress のオブジェクトキャッシュを、Redis などに保存して高速化するコンポーネントです。次の 2 つを提供します。どちらか一方だけでも使用できます。

- **ドロップイン**（`object-cache.php`）: WordPress のオブジェクトキャッシュの保存先を、Redis、DynamoDB、Memcached、APCu に変更します。
- **`CacheManager`**: `wp_cache_*()` 関数を、依存性注入で扱えるクラスとして提供します。

```mermaid
flowchart LR
    wp["WordPress、プラグイン<br/>wp_cache_*()"] --> drop
    app["独自のコード<br/>CacheManager"] --> drop
    drop["ドロップイン<br/>object-cache.php"] --> redis[("Redis / Valkey")]
    drop --> dynamo[("DynamoDB")]
    drop --> mem[("Memcached")]
    drop --> apcu[("APCu")]
```

## 目的別の案内

| 目的 | ページ |
|---|---|
| ドロップインを導入する | このページの[ドロップインを導入する](#ドロップインを導入する) |
| 設定画面で Redis を設定する | [Redis Cache プラグイン](../../plugins/redis-cache-plugin.md) |
| 保存先を選択する | このページの[保存先の選択](#保存先の選択) |
| 独自のコードでキャッシュを使用する | [CacheManager](usage.md) |
| 有効期限、圧縮などを設定する | [ドロップインの設定](configuration.md) |
| Redis / Valkey に接続する | [Redis](redis/README.md)、[Amazon ElastiCache](redis/elasticache.md) |
| DynamoDB を使用する | [DynamoDB](dynamodb/README.md) |
| Memcached、APCu を使用する | [Memcached](memcached.md)、[APCu](apcu.md) |
| 内部構成を調べる、保存先を追加する | [アダプタ](adapters.md) |

## ドロップインを導入する

Redis に保存する例です。

### 1. インストールする

```bash
composer require wppack/redis-cache
```

PHP の Redis 拡張（`ext-redis`）、Relay、Predis のいずれかも必要です（[クライアントの選択](redis/README.md#クライアントの選択)）。

### 2. 接続先を設定する

```php
// wp-config.php
define('CACHE_DSN', 'redis://127.0.0.1:6379');
define('CACHE_PREFIX', 'mysite:'); // 同じサーバーを使用するほかのサイトと区別する
```

### 3. ドロップインを配置する

```bash
cp vendor/wppack/cache/drop-in/object-cache.php wp-content/object-cache.php
```

ドロップインは、WordPress のディレクトリ、またはその 1 つ上のディレクトリにある `vendor/autoload.php` を読み込みます。

### 4. 動作を確認する

```bash
wp cache set test_key test_value
wp cache get test_key
# => test_value
```

`set` と `get` は別のプロセスで実行されるため、値を取得できれば、Redis に保存されています。

### 接続できない場合の動作

保存先に接続できない場合、エラーは表示されません。サイトは、リクエスト内だけで有効なキャッシュを使用して動作を続けます。手順 4 で値を取得できない場合は、接続先と PHP 拡張を確認してください。

## 独自のコードで使用する

```php
use WPPack\Component\Cache\CacheManager;

$cache = new CacheManager();

$report = $cache->get('monthly_report', 'my_app');

if ($report === false) {
    $report = build_monthly_report(); // 時間のかかる処理
    $cache->set('monthly_report', $report, 'my_app', 3600);
}
```

詳細は [CacheManager](usage.md) を参照してください。

## 保存先の選択

| 保存先 | 適した環境 | 複数サーバーでの共有 | グループ単位の削除 | パッケージ |
|---|---|---|---|---|
| [Redis / Valkey](redis/README.md) | ほとんどのサイト | 可能 | 可能 | `wppack/redis-cache` |
| [DynamoDB](dynamodb/README.md) | Lambda などのサーバーレス環境 | 可能 | 可能 | `wppack/dynamodb-cache` |
| [Memcached](memcached.md) | 既存の Memcached を使用する環境 | 可能 | すべてのキーを削除 | `wppack/memcached-cache` |
| [APCu](apcu.md) | サーバー 1 台の環境 | 不可 | 可能 | `wppack/apcu-cache` |
