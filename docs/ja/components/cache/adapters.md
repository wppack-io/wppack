# アダプタ

[English](../../../components/cache/adapters.md) | 日本語

ドロップインの内部構成と、保存先を追加する方法です。

## 構成

```mermaid
flowchart LR
    drop["object-cache.php<br/>wp_cache_*()"] --> cache["ObjectCache<br/>リクエスト内のキャッシュ、グループ、<br/>シリアライズ、有効期限の上限"]
    cache --> adapter["AdapterInterface<br/>文字列の保存と取得"]
    factory["AdapterFactoryInterface<br/>DSN からアダプタを作成"] -.-> adapter
    adapter --> store[("Redis など")]
```

- `ObjectCache` が WordPress の仕様を処理します。アダプタは、文字列の保存と取得だけを行います。
- アダプタを作成できない場合、または `isAvailable()` が `false` の場合、`ObjectCache` はリクエスト内のキャッシュだけで動作します。
- 保存先ごとのパッケージは、インストールされている場合だけ使用されます。

## 保存先を追加する

### 1. アダプタを実装する

`AbstractAdapter` を継承し、`do` で始まるメソッドを実装します。メソッド内の例外は、`AdapterException` に変換されます。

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

### 2. ファクトリを実装する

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

`definitions()` は、[Redis Cache プラグイン](../../plugins/redis-cache-plugin.md)の設定画面に表示する項目を返します。

### 3. ファクトリを渡す

```php
use WPPack\Component\Cache\Adapter\Adapter;
use WPPack\Component\Cache\ObjectCache;
use WPPack\Component\Cache\ObjectCacheConfig;

$adapter = (new Adapter([new MemcachedAdapterFactory()]))->fromString('memcached://localhost');
$cache = new ObjectCache($adapter, new ObjectCacheConfig(prefix: 'wp:'));
```

ドロップインが使用するのは、`Adapter::FACTORY_CLASSES` に登録されたファクトリだけです。WPPack に保存先を追加する場合は、次の変更も必要です。

- `Adapter::FACTORY_CLASSES` と、`UnsupportedSchemeException` のスキームの一覧
- ルートの `composer.json`（`autoload`、`autoload-dev`、`replace`）
- `codecov.yml` の `individual_components`
- コンポーネントの一覧（`docs/components/README.md`、`docs/ja/components/README.md`）

パッケージの構成は次のとおりです。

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

## インターフェース

### AdapterInterface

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

### AdapterFactoryInterface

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

### HashableAdapterInterface

Hash を保存できるアダプタが実装します。`AbstractHashableAdapter` を継承すると、例外が `AdapterException` に変換されます。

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

### HashStrategyInterface

Hash で保存するキーと、値の変換方法を決めます。`ObjectCacheConfig` の `hashStrategies` に渡します。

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

| 戦略クラス | 対象キー | 対象グループ |
|-----------|---------|------------|
| `AllOptionsHashStrategy` | `alloptions` | `options` |
| `NotOptionsHashStrategy` | `notoptions` | `options` |
| `SiteOptionsHashStrategy` | `*:all` | `site-options` |
| `SiteNotOptionsHashStrategy` | `*:notoptions` | `site-options` |

## 保存の流れ

```mermaid
sequenceDiagram
    participant W as WordPress
    participant O as ObjectCache
    participant A as RedisAdapter
    participant R as Redis

    W->>O: wp_cache_set('key', $data)<br/>object-cache.php → set()
    O->>O: ランタイムキャッシュに保存
    O->>O: キー構築（prefix + blogId:group:key）
    O->>O: encode($data) (serialize / igbinary / msgpack)
    O->>O: TTL を maxTtl にクランプ
    O->>A: AdapterInterface::set($fullKey, $serialized, $ttl)<br/>→ doSet()
    A->>R: setex($key, $ttl, $value)
```

[Hash 格納](configuration.md#alloptions-の-hash-格納)を有効にした場合は、次の流れになります。`get()`、`set()`、`add()`、`delete()` だけに適用されます。

```mermaid
sequenceDiagram
    participant W as WordPress
    participant O as ObjectCache
    participant H as AllOptionsHashStrategy
    participant A as RedisAdapter
    participant R as Redis

    W->>O: wp_cache_set('alloptions', $opts, 'options')
    O->>O: ランタイムキャッシュに保存
    O->>H: findHashStrategy('alloptions', 'options') がマッチ
    O->>H: serialize($opts)
    H-->>O: ['option_a' => serialize('val_a'), ...]
    O->>O: 前回の hashState と差分比較
    O->>A: hashSetMultiple() / hashDeleteMultiple()
    alt 前回の hashState がない
        A->>R: キーを削除して全フィールドを HMSET
    else 前回の hashState がある
        A->>R: 追加・変更フィールドを HMSET
        A->>R: 削除フィールドを HDEL
    end

    W->>O: wp_cache_get('alloptions', 'options')
    O->>H: findHashStrategy('alloptions', 'options') がマッチ
    O->>A: HashableAdapterInterface::hashGetAll()
    A->>R: hGetAll($key)
    R-->>O: $fields
    O->>H: deserialize($fields)
    H-->>O: ['option_a' => 'val_a', ...]
    O->>O: hashState を記録（次回 set 時の差分比較用）
    O->>O: ランタイムキャッシュに保存
    O-->>W: $opts
```

## 対応する機能

`wp_cache_supports()` の戻り値です。

| 機能 | 条件 |
|------|------|
| `add_multiple` | 常に `true` |
| `set_multiple` | 常に `true` |
| `get_multiple` | 常に `true` |
| `delete_multiple` | 常に `true` |
| `flush_runtime` | 常に `true` |
| `flush_group` | 常に `true` |
| `hash_alloptions` | `hashStrategies` が設定済み かつ アダプタが `HashableAdapterInterface` |

## クラス

| クラス | 説明 |
|-------|------|
| `CacheManager` | WordPress Object Cache API のラッパー |
| `ObjectCache` | WP_Object_Cache エンジン（ドロップイン用） |
| `ObjectCacheConfig` | ObjectCache 設定 VO |
| `DropInSettings` | ドロップインの設定（定数 → 環境変数 → 保存した設定の順に解決。readonly VO） |
| `ObjectCacheMetrics` | キャッシュヒット/ミス統計（readonly VO） |
| `Adapter\AdapterInterface` | 永続化アダプタのコントラクト |
| `Adapter\AbstractAdapter` | 例外を `AdapterException` に統一するテンプレートメソッド基底クラス |
| `Adapter\HashableAdapterInterface` | Redis Hash 操作コントラクト（`AdapterInterface` 拡張） |
| `Adapter\AbstractHashableAdapter` | Hash 操作のテンプレートメソッド基底クラス |
| `Adapter\Adapter` | DSN からアダプタを自動検出するレジストリ |
| `Adapter\AdapterFactoryInterface` | DSN からアダプタを生成するファクトリのコントラクト |
| `Adapter\AdapterDefinition` | アダプタの種類と設定項目のメタデータ（readonly VO） |
| `Adapter\AdapterField` | `AdapterDefinition` の設定項目 1 件（readonly VO） |
| `Strategy\HashStrategyInterface` | Hash 格納戦略コントラクト |
| `Strategy\AllOptionsHashStrategy` | `alloptions` を Redis Hash に格納 |
| `Strategy\NotOptionsHashStrategy` | `notoptions` を Redis Hash に格納 |
| `Strategy\SiteOptionsHashStrategy` | マルチサイト `site-options` を Redis Hash に格納 |
| `Strategy\SiteNotOptionsHashStrategy` | マルチサイト `site-notoptions` を Redis Hash に格納 |
| `Exception\AdapterException` | アダプタの操作に失敗したときの例外 |
| `Exception\UnsupportedSchemeException` | DSN のスキームに対応するアダプタがないときの例外 |
| `Exception\InvalidArgumentException` | 引数が不正なときの例外 |
| `Exception\ExceptionInterface` | Cache コンポーネントの例外の共通インターフェース |
