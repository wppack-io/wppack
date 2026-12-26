# HttpClient リファレンス

[English](../../../components/http-client/reference.md) | 日本語

クラスとメソッドの一覧です。使い方は [HttpClient](README.md) を参照してください。

## HttpClient

`WPPack\Component\HttpClient\HttpClient`

### 設定

いずれも新しいインスタンスを返します。

| メソッド | 説明 |
|---|---|
| `withHeaders(array $headers)` | ヘッダーを追加 |
| `withBasicAuth(string $user, string $password)` | Basic 認証を設定 |
| `timeout(int $seconds)` | タイムアウトを秒単位で設定 |
| `baseUri(string $baseUri)` | ベース URI を設定 |
| `query(array $params)` | クエリパラメータを追加 |
| `asJson()` | データを JSON で送信。`Content-Type` と `Accept` を `application/json` に設定 |
| `asForm()` | データをフォーム形式で送信 |
| `safe()` | [URL を検証する](safe-requests.md) |
| `withOptions(array $options)` | `wp_remote_request()` の引数を追加 |

### 送信

| メソッド | 戻り値 |
|---|---|
| `get(string $url, array $options = [])` | `Response` |
| `post(string $url, array $options = [])` | `Response` |
| `put(string $url, array $options = [])` | `Response` |
| `patch(string $url, array $options = [])` | `Response` |
| `delete(string $url, array $options = [])` | `Response` |
| `head(string $url, array $options = [])` | `Response` |
| `sendRequest(RequestInterface $request)` | `ResponseInterface` |

## Response

`WPPack\Component\HttpClient\Response`

| メソッド | 戻り値 | 説明 |
|---|---|---|
| `status()` | `int` | ステータスコード |
| `body()` | `string` | レスポンスの本文 |
| `json()` | `array` | JSON をデコードした配列 |
| `headers()` | `array<string, list<string>>` | すべてのヘッダー |
| `header(string $name)` | `?string` | 指定したヘッダーの最初の値 |
| `successful()` | `bool` | 2xx かどうか |
| `failed()` | `bool` | 4xx または 5xx かどうか |
| `clientError()` | `bool` | 4xx かどうか |
| `serverError()` | `bool` | 5xx かどうか |
| `throw(?RequestInterface $request = null)` | `self` | 4xx または 5xx の場合に `RequestException` をスロー |

`getStatusCode()`、`getBody()`、`getHeaderLine()` など、PSR-7 の `ResponseInterface` のメソッドも使用できます。

## クラス

| クラス | 説明 |
|---|---|
| `HttpClient` | HTTP クライアント |
| `SafeHttpClient` | 常に URL を検証する HTTP クライアント |
| `Request` | PSR-7 のリクエスト |
| `Response` | PSR-7 のレスポンス |
| `Uri` | PSR-7 の URI |
| `Stream` | PSR-7 のストリーム |
| `RequestFactory` | PSR-17 のリクエスト、ストリーム、URI のファクトリ |
| `Exception\ExceptionInterface` | このコンポーネントの例外の共通インターフェース |
| `Exception\RequestException` | 4xx または 5xx のレスポンス。`response` でレスポンスを取得できる |
| `Exception\ConnectionException` | ネットワークエラー |
| `DependencyInjection\HttpClientServiceProvider` | `HttpClient`、`SafeHttpClient`、`ClientInterface` を DI コンテナに登録 |
