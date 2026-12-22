# Transient コンポーネント

[English](../../../components/transient/README.md) | 日本語

**パッケージ:** `wppack/transient`
**名前空間:** `WPPack\Component\Transient\`
**Category:** Data

WordPress Transient API（`get_transient()` / `set_transient()`）の型安全なラッパーです。シングルサイト用の `TransientManager` とマルチサイト用の `SiteTransientManager` を提供します。

> [!NOTE]
> WordPress は Object Cache ドロップイン（`object-cache.php`）が有効な場合、Transient API の呼び出しを内部的にオブジェクトキャッシュに自動委譲します。つまり Redis / Valkey 等のドロップインを導入するだけで、Transient もデータベースではなくオブジェクトキャッシュに保存されるようになります。

## インストール

```bash
composer require wppack/transient
```

## Cache コンポーネントとの違い

| | Cache | Transient |
|---|-------|----------|
| **バックエンド** | WordPress Object Cache API | WordPress Transient API |
| **WordPress API** | `wp_cache_get()` / `wp_cache_set()` | `get_transient()` / `set_transient()` |
| **永続化** | ドロップインに依存（デフォルトはリクエスト内メモリ） | デフォルトはデータベース。ドロップインがあればオブジェクトキャッシュに自動委譲 |
| **有効期限** | 任意（デフォルト 0 = 期限なし） | 任意（0 = 期限なし。常に設定推奨） |
| **グループ** | キャッシュグループをサポート | グループなし |
| **用途** | 高頻度アクセスデータのキャッシュ | 有効期限付きの一時データ保存 |

## 基本コンセプト

### Before（従来の WordPress）

```php
// 従来の WordPress - 型安全でない
$data = get_transient('api_response');
if ($data === false) {
    $response = wp_remote_get('https://api.example.com/data');
    $data = json_decode(wp_remote_retrieve_body($response), true);
    set_transient('api_response', $data, HOUR_IN_SECONDS);
}
```

### After（WPPack）

```php
use WPPack\Component\Transient\TransientManager;
use WPPack\Component\HttpClient\HttpClient;

final class ApiClient
{
    public function __construct(
        private readonly TransientManager $transient,
        private readonly HttpClient $http,
    ) {}

    public function getData(): array
    {
        $cached = $this->transient->get('api_response');

        if ($cached !== false) {
            return $cached;
        }

        $response = $this->http->get('https://api.example.com/data');
        $data = json_decode((string) $response->getBody(), true);

        $this->transient->set('api_response', $data, HOUR_IN_SECONDS);

        return $data;
    }
}
```

## TransientManager

シングルサイト用のトランジェント操作クラスです。

### メソッド一覧

| メソッド | 説明 |
|---------|------|
| `get(string $transient): mixed` | トランジェント値を取得。見つからない場合は `false` |
| `set(string $transient, mixed $value, int $expiration = 0): bool` | 値を保存 |
| `delete(string $transient): bool` | トランジェントを削除 |

### 基本操作

```php
use WPPack\Component\Transient\TransientManager;

$transient = new TransientManager();

// データの保存（1時間の有効期限）
$transient->set('api_response', $data, HOUR_IN_SECONDS);

// データの取得
$data = $transient->get('api_response');

// 削除
$transient->delete('api_response');
```

## SiteTransientManager

マルチサイト環境で、ネットワーク全体のトランジェントを操作するクラスです。

### メソッド一覧

| メソッド | 説明 |
|---------|------|
| `get(string $transient): mixed` | サイトトランジェント値を取得。見つからない場合は `false` |
| `set(string $transient, mixed $value, int $expiration = 0): bool` | 値を保存 |
| `delete(string $transient): bool` | サイトトランジェントを削除 |

### 基本操作

```php
use WPPack\Component\Transient\SiteTransientManager;

$siteTransient = new SiteTransientManager();

// ネットワーク全体のトランジェント
$siteTransient->set('network_status', $status, DAY_IN_SECONDS);
$status = $siteTransient->get('network_status');
$siteTransient->delete('network_status');
```

## Hook アトリビュート

→ 詳細は [Hook コンポーネント — Transient](../hook/transient.md) を参照してください。

## 主要クラス

| クラス | 説明 |
|-------|------|
| `TransientManager` | WordPress Transient API のラッパー |
| `SiteTransientManager` | WordPress Site Transient API のラッパー（マルチサイト） |
