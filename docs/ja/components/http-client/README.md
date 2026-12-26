# HttpClient

[English](../../../components/http-client/README.md) | 日本語

WordPress の HTTP API を使用して、外部の API などに HTTP リクエストを送信するコンポーネントです。メソッドチェーンでリクエストを設定でき、PSR-18 の HTTP クライアントとしても使用できます。

内部では `wp_remote_request()` を呼び出すため、`pre_http_request` など WordPress のフィルターも適用されます。

## 目的別の案内

| 目的 | ページ |
|---|---|
| 基本的な使い方を知る | このページの[最初のリクエストを送信する](#最初のリクエストを送信する) |
| JSON、フォーム、ヘッダー、認証を指定する | このページの[リクエストを設定する](#リクエストを設定する) |
| レスポンスとエラーを処理する | このページの[レスポンスを処理する](#レスポンスを処理する) |
| API クライアントのクラスを作成する | このページの [API クライアントを作成する](#api-クライアントを作成する) |
| ユーザーが入力した URL に安全に接続する（SSRF 対策） | [安全なリクエスト](safe-requests.md) |
| PSR-18 対応のライブラリで使用する | [PSR-18](psr-18.md) |
| HTTP 関連のフックをアトリビュートで登録する | [Hook の HttpClient](../hook/http-client.md) |
| クラスとメソッドを調べる | [リファレンス](reference.md) |

## インストール

```bash
composer require wppack/http-client
```

## 最初のリクエストを送信する

```php
use WPPack\Component\HttpClient\HttpClient;

$http = new HttpClient();

$response = $http
    ->withHeaders(['Authorization' => 'Bearer ' . get_option('api_token')])
    ->timeout(30)
    ->get('https://api.example.com/users');

if ($response->successful()) {
    $users = $response->json();
}
```

`withHeaders()` や `timeout()` などの設定用のメソッドは、元のオブジェクトを変更せず、新しいインスタンスを返します。

DI コンテナでは、`HttpClientServiceProvider` を追加すると `HttpClient` を注入できます。

```php
use WPPack\Component\HttpClient\DependencyInjection\HttpClientServiceProvider;

$builder->addServiceProvider(new HttpClientServiceProvider());
```

## リクエストを設定する

### クエリパラメータとベース URI

```php
$api = $http->baseUri('https://api.example.com/v1');

$response = $api
    ->query(['page' => '1', 'limit' => '20'])
    ->get('/users'); // https://api.example.com/v1/users?page=1&limit=20
```

`://` を含む URL を渡した場合、ベース URI は追加されません。

### データを送信する

```php
// JSON
$response = $http->asJson()->post('https://api.example.com/users', [
    'json' => ['name' => 'John Doe', 'email' => 'john@example.com'],
]);

// フォーム
$response = $http->asForm()->post('https://api.example.com/login', [
    'form_params' => ['username' => 'john', 'password' => 'secret'],
]);
```

`get()`、`post()` などの第 2 引数には、次のキーを指定できます。それ以外のキーは無視されます。

| キー | 説明 |
|---|---|
| `headers` | このリクエストだけに追加するヘッダー |
| `json` | JSON にエンコードして送信するデータ |
| `form_params` | フォーム形式にエンコードして送信するデータ |
| `body` | そのまま送信する文字列。`asJson()` または `asForm()` を呼び出した場合は、その形式にエンコードするデータ |

### 認証

```php
$response = $http
    ->withBasicAuth('username', 'password')
    ->get('https://api.example.com/protected');
```

### WordPress の HTTP API の引数を渡す

`withOptions()` に渡した配列は、`redirection`、`sslverify`、`user-agent` など、`wp_remote_request()` の引数としてそのまま渡されます。

```php
$response = $http
    ->withOptions(['redirection' => 0, 'sslverify' => true])
    ->get('https://api.example.com/data');
```

`withOptions()` の値は最後に適用され、同じキーの値を置き換えます。`headers` を渡すと、`withHeaders()` や `asJson()` で設定したヘッダーもすべて置き換えられます。ヘッダーは `withHeaders()` で指定してください。

## レスポンスを処理する

```php
$response = $http->get('https://api.example.com/data');

if ($response->successful()) {          // 2xx
    $data = $response->json();
} elseif ($response->clientError()) {   // 4xx
    $error = $response->json()['message'] ?? '';
} elseif ($response->serverError()) {   // 5xx
    $status = $response->status();
}
```

`json()` は、配列にデコードできない場合、空の配列を返します。デコードする前の文字列は `body()` で取得できます。

### 例外で処理する

4xx と 5xx のレスポンスは、`throw()` を呼び出した場合にだけ `RequestException` になります。接続できない場合などのネットワークエラーでは、常に `ConnectionException` がスローされます。

```php
use WPPack\Component\HttpClient\Exception\ConnectionException;
use WPPack\Component\HttpClient\Exception\RequestException;

try {
    $data = $http
        ->timeout(10)
        ->get('https://api.example.com/data')
        ->throw()
        ->json();
} catch (ConnectionException $e) {
    // ネットワークエラー
    $logger->error('API connection failed', ['exception' => $e]);
} catch (RequestException $e) {
    // 4xx / 5xx
    $logger->error('API request failed', ['status' => $e->response->status(), 'exception' => $e]);
}
```

## API クライアントを作成する

共通の設定を適用した `HttpClient` をプロパティに保存します。

```php
use WPPack\Component\HttpClient\HttpClient;

final class BlogApiClient
{
    private readonly HttpClient $http;

    public function __construct(HttpClient $http, string $apiToken)
    {
        $this->http = $http
            ->baseUri('https://api.example.com')
            ->timeout(30)
            ->withHeaders(['Authorization' => 'Bearer ' . $apiToken]);
    }

    public function getPosts(int $page = 1): array
    {
        return $this->http
            ->query(['page' => (string) $page])
            ->get('/posts')
            ->throw()
            ->json();
    }

    public function createPost(array $data): array
    {
        return $this->http
            ->asJson()
            ->post('/posts', ['json' => $data])
            ->throw()
            ->json();
    }

    public function deletePost(int $id): bool
    {
        return $this->http->delete("/posts/{$id}")->successful();
    }
}
```
