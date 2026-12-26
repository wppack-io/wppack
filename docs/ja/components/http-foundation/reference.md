# HttpFoundation リファレンス

[English](../../../components/http-foundation/reference.md) | 日本語

クラスとメソッドの一覧です。使い方は [HttpFoundation](README.md) を参照してください。

## Request

`WPPack\Component\HttpFoundation\Request`

### プロパティ

| プロパティ | 型 | 内容 |
|---|---|---|
| `query` | `ParameterBag` | `$_GET` |
| `post` | `ParameterBag` | `$_POST` |
| `attributes` | `ParameterBag` | ルートのパラメータなど |
| `cookies` | `ParameterBag` | `$_COOKIE` |
| `files` | `FileBag` | `$_FILES` |
| `server` | `ServerBag` | `$_SERVER` |
| `headers` | `HeaderBag` | HTTP ヘッダー |

### メソッド

| メソッド | 戻り値 | 説明 |
|---|---|---|
| `createFromGlobals()` | `self` | 現在のリクエストから作成（static） |
| `create(string $uri, string $method = 'GET', array $parameters = [], ...)` | `self` | 任意の内容で作成（static） |
| `get(string $key, mixed $default = null)` | `mixed` | `attributes`、`query`、`post` の順に検索 |
| `getMethod()` | `string` | HTTP メソッド |
| `isMethod(string $method)` | `bool` | HTTP メソッドを比較 |
| `getUri()` | `string` | `REQUEST_URI` の値（例: `/search?q=foo`） |
| `getPathInfo()` | `string` | クエリ文字列を除いたパス |
| `getQueryString()` | `?string` | クエリ文字列 |
| `getScheme()` | `string` | `http` または `https` |
| `getHost()` | `string` | ポートを除いたホスト名 |
| `getPort()` | `int` | ポート番号 |
| `getClientIp()` | `?string` | クライアントの IP アドレス |
| `getContentType()` | `?string` | `Content-Type` ヘッダー |
| `getContent()` | `string` | リクエストボディ |
| `toArray()` | `array` | JSON ボディを配列に変換 |
| `getPayload()` | `ParameterBag` | POST パラメータ、または JSON ボディ |
| `isAjax()` | `bool` | `X-Requested-With` が `XMLHttpRequest` かどうか |
| `isSecure()` | `bool` | HTTPS かどうか |
| `isJson()` | `bool` | `Content-Type` が JSON かどうか |

## ParameterBag

| メソッド | 戻り値 | 説明 |
|---|---|---|
| `all()` | `array` | すべての値 |
| `keys()` | `list<string>` | すべてのキー |
| `has(string $key)` | `bool` | キーの有無 |
| `set(string $key, mixed $value)` | `void` | 値を設定 |
| `remove(string $key)` | `void` | 値を削除 |
| `get(string $key, mixed $default = null)` | `mixed` | 値を取得 |
| `getString(string $key, string $default = '')` | `string` | 文字列として取得 |
| `getInt(string $key, int $default = 0)` | `int` | 整数として取得 |
| `getBoolean(string $key, bool $default = false)` | `bool` | 真偽値として取得 |
| `getAlpha(string $key, string $default = '')` | `string` | 英字のみを取得 |
| `getAlnum(string $key, string $default = '')` | `string` | 英数字のみを取得 |
| `count()` | `int` | 値の数 |

## クラス

| クラス | 説明 |
|---|---|
| `Request` | HTTP リクエスト |
| `Response` | レスポンスの基底クラス |
| `JsonResponse` | JSON のレスポンス |
| `RedirectResponse` | リダイレクト |
| `BinaryFileResponse` | ファイルのレスポンス |
| `ParameterBag` | パラメータのコレクション |
| `HeaderBag` | HTTP ヘッダーのコレクション |
| `ServerBag` | サーバー変数のコレクション |
| `FileBag` | アップロードされたファイルのコレクション |
| `File\File` | ファイル（`\SplFileInfo` を継承） |
| `File\UploadedFile` | アップロードされたファイル（`File` を継承） |
| `File\Exception\FileException` | ファイルの操作に失敗した |
| `File\Exception\FileNotFoundException` | ファイルが存在しない |
| `Exception\HttpException` | HTTP 例外の基底クラス |
| `Exception\ExceptionInterface` | このコンポーネントの例外の共通インターフェース |
| `ArgumentResolver` | メソッドの引数に渡す値を決定する |
| `ValueResolverInterface` | リゾルバーのインターフェース |
| `RequestValueResolver` | `Request` 型の引数のリゾルバー |
