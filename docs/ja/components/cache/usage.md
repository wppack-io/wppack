# CacheManager

[English](../../../components/cache/usage.md) | 日本語

`CacheManager` は、WordPress の `wp_cache_*()` 関数をクラスとして提供します。ドロップインの有無にかかわらず、同じコードで動作します。ドロップインがない場合、キャッシュはリクエスト内だけで有効です。

## インストール

```bash
composer require wppack/cache
```

## 値を取得し、なければ作成する

```php
use WPPack\Component\Cache\CacheManager;

final class DataService
{
    public function __construct(
        private readonly CacheManager $cache,
    ) {}

    public function getExpensiveData(int $id): mixed
    {
        $key = "expensive_data_{$id}";
        $cached = $this->cache->get($key, 'my_app');

        if ($cached !== false) {
            return $cached;
        }

        $data = $this->performExpensiveOperation($id);
        $this->cache->set($key, $data, 'my_app', 3600);

        return $data;
    }
}
```

キャッシュがない場合、`get()` は `false` を返します。

## グループで管理する

グループを指定すると、関連するキャッシュをまとめて削除できます。

```php
$cache = new CacheManager();

// グループを指定して操作
$cache->set('key', $value, 'api_responses', 3600);
$data = $cache->get('key', 'api_responses');

// グループ単位でクリア（WP 6.1+）
if ($cache->supports('flush_group')) {
    $cache->flushGroup('api_responses');
}
```

## 内容の変更時に削除する

投稿の更新時に、その投稿のキャッシュを削除する例です。

```php
use WPPack\Component\Hook\Attribute\Action;
use WPPack\Component\Cache\CacheManager;

class CacheInvalidator
{
    public function __construct(
        private readonly CacheManager $cache,
    ) {}

    #[Action('save_post', priority: 10)]
    public function onPostUpdate(int $postId): void
    {
        $this->cache->delete("post_data_{$postId}", 'my_app');
    }
}
```

## カウンター

```php
$cache = new CacheManager();

$cache->set('page_views', 0, 'stats');

// インクリメント / デクリメント
$cache->increment('page_views', 1, 'stats');
$cache->decrement('page_views', 1, 'stats');
```

`increment()` と `decrement()` は、キーがない場合に `null` を返します。有効期限は変更しません。

## メソッド一覧

| メソッド | 説明 |
|---------|------|
| `get(string $key, string $group = ''): mixed` | キャッシュ値を取得。見つからない場合は `false` |
| `set(string $key, mixed $data, string $group = '', int $expiration = 0): bool` | 値を保存（上書き） |
| `add(string $key, mixed $data, string $group = '', int $expiration = 0): bool` | 新規追加（既存キーがあれば失敗） |
| `replace(string $key, mixed $data, string $group = '', int $expiration = 0): bool` | 既存キーを置換（存在しなければ失敗） |
| `delete(string $key, string $group = ''): bool` | キャッシュ値を削除 |
| `flush(): bool` | 全キャッシュをクリア |
| `flushGroup(string $group): bool` | 指定グループのキャッシュをクリア（WP 6.1+） |
| `increment(string $key, int $offset = 1, string $group = ''): ?int` | 数値をインクリメント。失敗した場合は `null` |
| `decrement(string $key, int $offset = 1, string $group = ''): ?int` | 数値をデクリメント。失敗した場合は `null` |
| `supports(string $feature): bool` | 機能サポートの確認（例: `'flush_group'`） |

`$expiration` は秒数です。`0` は期限なしを表します。

## Transient との使い分け

| 条件 | 選択 |
|---|---|
| 失われても再作成できるデータを、高い頻度で読み取る | Cache |
| ドロップインのない環境でも、リクエストをまたいで保存する | [Transient](../transient/README.md) |

Transient は、ドロップインがない場合はデータベースに、ある場合はドロップインの保存先に保存されます。
