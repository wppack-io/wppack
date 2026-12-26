# Transient

[English](../../../components/transient/README.md) | 日本語

有効期限付きの一時的なデータを保存するコンポーネントです。WordPress の Transient API（`get_transient()`、`set_transient()` など）をクラスのメソッドとして提供するため、DI コンテナから注入できます。

| クラス | 対象 |
|---|---|
| `TransientManager` | 現在のサイトのトランジェント |
| `SiteTransientManager` | ネットワーク全体のトランジェント |

## 目的別の案内

| 目的 | ページ |
|---|---|
| トランジェントを保存、取得、削除する | このページの[トランジェントを操作する](#トランジェントを操作する) |
| 外部 API の応答を一時的に保存する | このページの[API の応答を保存する](#api-の応答を保存する) |
| マルチサイトで、ネットワーク全体のトランジェントを操作する | このページの[ネットワーク全体のトランジェントを操作する](#ネットワーク全体のトランジェントを操作する) |
| Transient と Cache のどちらを使用するかを決める | このページの[Cache コンポーネントとの違い](#cache-コンポーネントとの違い) |
| トランジェントの読み取りや保存のフックを使用する | [Transient Named Hook アトリビュート](../hook/transient.md) |

## インストール

```bash
composer require wppack/transient
```

## トランジェントを操作する

```php
use WPPack\Component\Transient\TransientManager;

$transient = new TransientManager();

// 保存する（有効期限は 1 時間）
$transient->set('api_response', $data, HOUR_IN_SECONDS);

// 取得する。見つからない場合は false を返す
$data = $transient->get('api_response');

// 削除する
$transient->delete('api_response');
```

| メソッド | 説明 |
|---|---|
| `get(string $transient): mixed` | 取得する。見つからない場合は `false` |
| `set(string $transient, mixed $value, int $expiration = 0): bool` | 保存する。`$expiration` は有効期限の秒数 |
| `delete(string $transient): bool` | 削除する |

`$expiration` が `0` の場合は、有効期限がありません。常に有効期限を指定することを推奨します。

## API の応答を保存する

保存した応答がある場合はそれを返し、ない場合は API を呼び出して保存するクラスの例です。HTTP リクエストには、[HttpClient](../http-client/README.md)（`wppack/http-client`）を使用します。

```php
use WPPack\Component\HttpClient\HttpClient;
use WPPack\Component\Transient\TransientManager;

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

## ネットワーク全体のトランジェントを操作する

`SiteTransientManager` は、マルチサイトのネットワーク全体で共有するトランジェントを操作します。メソッドは `TransientManager` と同じです。

```php
use WPPack\Component\Transient\SiteTransientManager;

$siteTransient = new SiteTransientManager();

$siteTransient->set('network_status', $status, DAY_IN_SECONDS);
$status = $siteTransient->get('network_status');
$siteTransient->delete('network_status');
```

## Cache コンポーネントとの違い

| | [Cache](../cache/README.md) | Transient |
|---|---|---|
| 用途 | 頻繁に参照するデータのキャッシュ | 有効期限付きの一時的なデータの保存 |
| WordPress の API | `wp_cache_get()`、`wp_cache_set()` | `get_transient()`、`set_transient()` |
| 保存先 | ドロップイン（ない場合は、リクエスト中のメモリ） | データベース。ドロップインがある場合はオブジェクトキャッシュ |
| グループ | 対応 | 非対応 |

オブジェクトキャッシュのドロップイン（`object-cache.php`）が有効な場合、WordPress はトランジェントをデータベースではなくオブジェクトキャッシュに保存します。Redis / Valkey などのドロップインを導入するだけで、コードを変更せずに保存先が変わります。
