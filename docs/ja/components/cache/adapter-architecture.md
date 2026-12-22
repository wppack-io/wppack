# アダプタアーキテクチャ

[English](../../../components/cache/adapter-architecture.md) | 日本語

Cache コンポーネントの Object Cache ドロップインは、Mailer コンポーネントと同じ **Adapter / Bridge パターン** を採用しています。バックエンド（Redis, Memcached, DynamoDB 等）ごとに独立した Bridge パッケージを提供し、コアの `wppack/cache` パッケージは特定のバックエンドに依存しません。

## 全体構成

```
wppack/cache（コア）
├── ObjectCache          ← WP_Object_Cache エンジン
├── ObjectCacheConfig    ← ObjectCache 設定 VO
├── DropInSettings       ← ドロップインの設定の解決
├── CacheManager         ← WordPress Object Cache API ラッパー
├── Adapter/
│   ├── AdapterInterface           ← 永続化コントラクト
│   ├── AbstractAdapter            ← テンプレートメソッド基底クラス
│   ├── HashableAdapterInterface   ← Redis Hash 操作コントラクト（AdapterInterface 拡張）
│   ├── AbstractHashableAdapter    ← Hash 操作テンプレートメソッド基底クラス
│   ├── AdapterFactoryInterface    ← ファクトリコントラクト
│   ├── AdapterDefinition          ← アダプタの種類のメタデータ
│   ├── AdapterField               ← 設定項目のメタデータ
│   └── Adapter                    ← ファクトリレジストリ（DSN → アダプタ）
├── Strategy/
│   ├── HashStrategyInterface      ← Hash 格納戦略コントラクト
│   ├── AllOptionsHashStrategy        ← alloptions Hash 格納
│   ├── NotOptionsHashStrategy        ← notoptions Hash 格納
│   ├── SiteOptionsHashStrategy       ← site-options Hash 格納
│   └── SiteNotOptionsHashStrategy    ← site-notoptions Hash 格納
└── Exception/

wppack/redis-cache（Bridge）
└── Adapter/
    ├── RedisAdapterFactory       ← AdapterFactoryInterface 実装
    ├── AbstractNativeAdapter      ← ext-redis / Relay Standalone 共通基底
    ├── AbstractNativeClusterAdapter ← ext-redis / Relay Cluster 共通基底
    ├── RedisAdapter               ← ext-redis Standalone
    ├── RedisClusterAdapter        ← ext-redis Cluster
    ├── RelayAdapter               ← ext-relay Standalone
    ├── RelayClusterAdapter        ← ext-relay Cluster
    └── PredisAdapter              ← Predis
```

DSN のパースは `wppack/dsn` パッケージの `WPPack\Component\Dsn\Dsn` が担当します。

## コアクラス

### `AdapterInterface`

永続化レイヤーのコントラクト。生文字列の保存・取得のみを担当します。シリアライズ、グループ管理、ランタイムキャッシュは `ObjectCache` が処理するため、アダプタは純粋な key-value ストアとして振る舞います。

```php
interface AdapterInterface
{
    public function getName(): string;

    // 単一操作
    public function get(string $key): ?string;
    public function set(string $key, string $value, int $ttl = 0): bool;
    public function add(string $key, string $value, int $ttl = 0): bool;
    public function delete(string $key): bool;

    // バッチ操作
    /** @return array<string, ?string> */
    public function getMultiple(array $keys): array;
    /** @return array<string, bool> */
    public function setMultiple(array $values, int $ttl = 0): array;
    /** @return array<string, bool> */
    public function deleteMultiple(array $keys): array;

    // カウンター
    public function increment(string $key, int $offset = 1): ?int;
    public function decrement(string $key, int $offset = 1): ?int;

    // フラッシュ（プレフィックス指定でグループ単位削除可）
    public function flush(string $prefix = ''): bool;

    // ライフサイクル
    public function isAvailable(): bool;
    public function close(): void;
}
```

### `AbstractAdapter`

テンプレートメソッドパターンの基底クラス。`execute()` ラッパーですべての例外を `AdapterException` に変換します。

`protected bool $asyncFlush` プロパティを持ち、`true` の場合は Redis の `DEL` を `UNLINK`（非同期削除）に切り替えます。Redis Bridge の各アダプタはコンストラクタで `connectionParams['async_flush']` から値を抽出します。

```php
abstract class AbstractAdapter implements AdapterInterface
{
    protected bool $asyncFlush = false;

    // サブクラスはこれらを実装
    abstract protected function doGet(string $key): ?string;
    abstract protected function doSet(string $key, string $value, int $ttl = 0): bool;
    abstract protected function doAdd(string $key, string $value, int $ttl = 0): bool;
    abstract protected function doDelete(string $key): bool;
    // ... 他の do* メソッド

    // 公開メソッドは execute() 経由で例外を統一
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

Redis Hash 操作のコントラクト。`AdapterInterface` を拡張し、Hash 固有のメソッドを追加します。ISP（Interface Segregation Principle）に基づき、`AdapterInterface` に直接追加せず別インターフェースとして定義しています。これにより、Hash 操作をサポートしないバックエンド（Memcached, APCu, DynamoDB）は `AdapterInterface` のみを実装すれば済みます。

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

`AbstractAdapter` を拡張し `HashableAdapterInterface` を実装するテンプレートメソッド基底クラス。サブクラスは `doHashGetAll()`, `doHashGet()` 等の protected メソッドを実装します。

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
    // ... 他のメソッドも同様に execute() 経由で例外を統一
}
```

### `HashStrategyInterface`

特定のキャッシュキーを Redis Hash として格納する戦略のコントラクト。`ObjectCache` は登録された戦略を順に試し、マッチした戦略で Hash 操作に変換します。

```php
interface HashStrategyInterface
{
    /** このキー/グループの組み合わせを Hash 格納対象とするか */
    public function supports(string $key, string $group): bool;

    /**
     * 値の配列を Hash フィールドにシリアライズ
     *
     * @return array<string, string>
     */
    public function serialize(array $value): array;

    /** Hash フィールドを値の配列にデシリアライズ */
    public function deserialize(array $fields): array;
}
```

### `AdapterFactoryInterface`

DSN からアダプタを生成するファクトリのコントラクト。`definitions()` は、対応するアダプタの種類と設定項目を `AdapterDefinition` で返します。RedisCachePlugin の設定画面はこれを使って入力欄を表示し、`AdapterDefinition::buildDsn()` で入力値から DSN を組み立てます。

```php
interface AdapterFactoryInterface
{
    /** @return list<AdapterDefinition> */
    public static function definitions(): array;

    /** DSN をサポートするか判定 */
    public function supports(Dsn $dsn): bool;

    /** DSN からアダプタを生成 */
    public function create(Dsn $dsn, array $options = []): AdapterInterface;
}
```

### `Adapter`（レジストリ）

ファクトリのレジストリ。登録された `AdapterFactoryInterface` 実装を順に試し、DSN に対応するアダプタを生成します。

```php
final class Adapter
{
    // 登録済みファクトリクラス（Bridge パッケージのインストール有無で自動判定）
    private const FACTORY_CLASSES = [
        RedisAdapterFactory::class,
        DynamoDbAdapterFactory::class,
        MemcachedAdapterFactory::class,
        ApcuAdapterFactory::class,
    ];

    // 静的メソッド: DSN 文字列からアダプタを生成
    public static function fromDsn(string $dsn, array $options = []): AdapterInterface;

    // インスタンスメソッド: カスタムファクトリを注入可能
    public function __construct(private readonly iterable $factories) {}
    public function fromString(string $dsn, array $options = []): AdapterInterface;
    public function create(Dsn $dsn, array $options = []): AdapterInterface;
}
```

**2つの利用方法:**

```php
// 1. 静的メソッド（FACTORY_CLASSES から自動検出）
$adapter = Adapter::fromDsn('redis://127.0.0.1:6379');

// 2. コンストラクタ注入（カスタムファクトリを追加可能）
$registry = new Adapter([
    new RedisAdapterFactory(),
    new MyCustomAdapterFactory(),
]);
$adapter = $registry->fromString('custom://localhost');
```

`FACTORY_CLASSES` の各エントリは `class_exists()` でガードされており、Bridge パッケージが未インストールの場合は自動的にスキップされます。対応するファクトリがない場合、`create()` は `UnsupportedSchemeException` をスローします。

### `Dsn`

`wppack/dsn` パッケージの DSN 文字列パーサー（`WPPack\Component\Dsn\Dsn`）。Redis / Valkey の特殊な DSN 形式（マルチホスト、Unix ソケット等）に対応します。

```php
use WPPack\Component\Dsn\Dsn;

$dsn = Dsn::fromString('redis://secret@127.0.0.1:6379/2?timeout=5');

$dsn->getScheme();              // 'redis'
$dsn->getHost();                // '127.0.0.1'
$dsn->getPort();                // 6379
$dsn->getUser();                // 'secret'
$dsn->getPassword();            // null（'user:password@' の形式で取得できる）
$dsn->getPath();                // '/2'
$dsn->getOption('timeout');     // '5'
$dsn->getArrayOption('host');   // [] (単一ホストの場合は空)

// マルチホスト DSN
$dsn = Dsn::fromString('redis:?host[node1:6379]&host[node2:6379]&redis_cluster=1');
$dsn->getHost();                // null
$dsn->getArrayOption('host');   // ['node1:6379', 'node2:6379']
$dsn->getOption('redis_cluster'); // '1'
```

## Bridge パッケージの構成

### ディレクトリ構成

```
src/Component/Cache/Bridge/{Name}/
├── composer.json
├── README.md
├── src/
│   ├── {Name}AdapterFactory.php    ← AdapterFactoryInterface 実装
│   └── {Name}Adapter.php           ← AbstractAdapter 実装
└── tests/
    ├── {Name}AdapterFactoryTest.php
    └── {Name}AdapterTest.php
```

### 名前空間

```
WPPack\Component\Cache\Bridge\{Name}\
```

複数のアダプタを持つ Redis Bridge だけは、クラスを `src/Adapter/`（`WPPack\Component\Cache\Bridge\Redis\Adapter\`）に置いています。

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

## 新しい Bridge パッケージの追加手順

`wppack/memcached-cache` を例に説明します（コードは簡略化しています）。

### 1. ファクトリを実装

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
        // DSN とオプションからクライアントを構成 → アダプタ生成
        $client = new \Memcached();
        $client->addServer(
            $dsn->getHost() ?? throw new \InvalidArgumentException('Host is required.'),
            $dsn->getPort() ?? 11211,
        );

        return new MemcachedAdapter($client);
    }
}
```

### 2. アダプタを実装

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

    // ... 他の do* メソッドと isAvailable() / close() を実装
}
```

### 3. レジストリに登録

`Adapter::FACTORY_CLASSES` にファクトリクラスを追加し、`create()` が投げる `UnsupportedSchemeException` のスキーム一覧にも追加します:

```php
private const FACTORY_CLASSES = [
    RedisAdapterFactory::class,
    DynamoDbAdapterFactory::class,
    MemcachedAdapterFactory::class,  // 追加
    ApcuAdapterFactory::class,
];
```

`class_exists()` ガードにより、`wppack/memcached-cache` が未インストールの場合は自動的にスキップされます。

### 4. モノレポ設定

ルート `composer.json` に追加:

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

`codecov.yml` の `individual_components` と、`docs/components/README.md` / `docs/ja/components/README.md` の一覧にも追加します。

## データフロー

### 通常パス（blob 保存）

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
    ├── ランタイムキャッシュに保存
    ├── キー構築 (prefix + blogId:group:key)
    ├── encode($data)（serialize / igbinary / msgpack）
    ├── TTL を maxTtl にクランプ
    └── AdapterInterface::set($fullKey, $serialized, $ttl)
            │
            ▼
        RedisAdapter::doSet()
            │
            ▼
        \Redis::setex($key, $ttl, $value)
```

### Hash 格納パス（alloptions 等）

`WPPACK_CACHE_HASH_ALLOPTIONS` が有効で、アダプタが `HashableAdapterInterface` を実装している場合（`get()` / `set()` / `add()` / `delete()` に適用。`getMultiple()` などほかの操作は通常パス）:

```
WordPress                           WPPack
─────────                           ──────
wp_cache_set('alloptions', $opts, 'options')
    │
    ▼
ObjectCache::set()
    ├── ランタイムキャッシュに保存
    ├── findHashStrategy('alloptions', 'options')
    │       → AllOptionsHashStrategy がマッチ
    ├── strategy->serialize($opts)
    │       → ['option_a' => serialize('val_a'), 'option_b' => serialize('val_b'), ...]
    ├── 前回の hashState と差分比較
    │       → 追加/変更フィールド: HMSET
    │       → 削除フィールド: HDEL
    │       → 前回の hashState がない場合: キーを削除して全フィールドを HMSET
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
    │       → AllOptionsHashStrategy がマッチ
    ├── HashableAdapterInterface::hashGetAll()
    │       → \Redis::hGetAll($key)
    ├── strategy->deserialize($fields)
    │       → ['option_a' => 'val_a', 'option_b' => 'val_b', ...]
    ├── hashState を記録（次回 set 時の差分比較用）
    └── ランタイムキャッシュに保存
```

## Object Cache ドロップインでの利用

`object-cache.php` は `DropInSettings::resolve()` で設定を集め、`Adapter::fromDsn()` で DSN からアダプタを自動生成し、`ObjectCacheConfig` でオプションを構成します:

```php
// object-cache.php (simplified)
function wp_cache_init(): void
{
    // 定数 → 環境変数 → Redis Cache プラグインの設定画面で保存した設定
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
                $adapter = null;  // グレースフルデグラデーション
            }
        } catch (\Throwable) {
            $adapter = null;
        }
    }

    $config = new ObjectCacheConfig(
        prefix: $settings->prefix,
        hashStrategies: $settings->hashAlloptions ? [/* 4 つの Hash 戦略 */] : [],
        maxTtl: $settings->maxTtl,
        serializer: $settings->serializer,
    );

    $GLOBALS['wp_object_cache'] = new ObjectCache($adapter, $config);
}
```

`ObjectCache` は `?AdapterInterface`（nullable）を受け取り、アダプタが `null` の場合はランタイム配列のみで動作します。

## 主要クラス一覧

| クラス | パッケージ | 説明 |
|-------|-----------|------|
| `Adapter\AdapterInterface` | wppack/cache | 永続化コントラクト |
| `Adapter\AbstractAdapter` | wppack/cache | テンプレートメソッド基底（例外統一） |
| `Adapter\AdapterFactoryInterface` | wppack/cache | ファクトリコントラクト |
| `Adapter\Adapter` | wppack/cache | ファクトリレジストリ（DSN → アダプタ） |
| `Adapter\HashableAdapterInterface` | wppack/cache | Hash 操作コントラクト（ISP 分離） |
| `Adapter\AbstractHashableAdapter` | wppack/cache | Hash 操作テンプレートメソッド基底 |
| `Adapter\AdapterDefinition` | wppack/cache | アダプタの種類のメタデータ |
| `Adapter\AdapterField` | wppack/cache | 設定項目のメタデータ |
| `Strategy\HashStrategyInterface` | wppack/cache | Hash 格納戦略コントラクト |
| `Strategy\AllOptionsHashStrategy` | wppack/cache | alloptions Hash 格納 |
| `Strategy\NotOptionsHashStrategy` | wppack/cache | notoptions Hash 格納 |
| `Strategy\SiteOptionsHashStrategy` | wppack/cache | site-options Hash 格納 |
| `Strategy\SiteNotOptionsHashStrategy` | wppack/cache | site-notoptions Hash 格納 |
| `ObjectCache` | wppack/cache | WP_Object_Cache エンジン |
| `ObjectCacheConfig` | wppack/cache | ObjectCache 設定 VO |
| `DropInSettings` | wppack/cache | ドロップインの設定の解決 |
| `WPPack\Component\Dsn\Dsn` | wppack/dsn | DSN パーサー |
| `Bridge\Redis\Adapter\RedisAdapterFactory` | wppack/redis-cache | Redis ファクトリ |
| `Bridge\Redis\Adapter\AbstractNativeAdapter` | wppack/redis-cache | ext-redis / Relay Standalone 共通基底 |
| `Bridge\Redis\Adapter\AbstractNativeClusterAdapter` | wppack/redis-cache | ext-redis / Relay Cluster 共通基底 |
| `Bridge\Redis\Adapter\RedisAdapter` | wppack/redis-cache | ext-redis Standalone |
| `Bridge\Redis\Adapter\RedisClusterAdapter` | wppack/redis-cache | ext-redis Cluster |
| `Bridge\Redis\Adapter\RelayAdapter` | wppack/redis-cache | Relay Standalone |
| `Bridge\Redis\Adapter\RelayClusterAdapter` | wppack/redis-cache | Relay Cluster |
| `Bridge\Redis\Adapter\PredisAdapter` | wppack/redis-cache | Predis |
| `Bridge\DynamoDb\DynamoDbAdapterFactory` | wppack/dynamodb-cache | DynamoDB ファクトリ |
| `Bridge\DynamoDb\DynamoDbAdapter` | wppack/dynamodb-cache | DynamoDB |
| `Bridge\Memcached\MemcachedAdapterFactory` | wppack/memcached-cache | Memcached ファクトリ |
| `Bridge\Memcached\MemcachedAdapter` | wppack/memcached-cache | Memcached |
| `Bridge\Apcu\ApcuAdapterFactory` | wppack/apcu-cache | APCu ファクトリ |
| `Bridge\Apcu\ApcuAdapter` | wppack/apcu-cache | APCu |
