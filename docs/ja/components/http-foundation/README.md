# HttpFoundation

[English](../../../components/http-foundation/README.md) | 日本語

HTTP リクエストとレスポンスをオブジェクトとして扱うコンポーネントです。`$_GET`、`$_POST`、`$_FILES` などの値を、型を指定して取得できます。レスポンスと HTTP エラーのクラスは、[Routing](../routing/README.md)、[Rest](../rest/README.md)、[Ajax](../ajax/README.md) の各コンポーネントでも使用されます。

## 目的別の案内

| 目的 | ページ |
|---|---|
| 基本的な使い方を知る | このページの[リクエストを読み取り、レスポンスを返す](#リクエストを読み取りレスポンスを返す) |
| パラメータ、ヘッダー、JSON を取得する | このページの[リクエストの値を取得する](#リクエストの値を取得する) |
| アップロードされたファイルを処理する | [ファイル](files.md) |
| JSON、リダイレクト、ファイルを返す、HTTP エラーをスローする | [レスポンスと HTTP 例外](responses.md) |
| メソッドの引数に値を自動で渡す | [引数の自動解決](argument-resolver.md) |
| クラスとメソッドを調べる | [リファレンス](reference.md) |

## インストール

```bash
composer require wppack/http-foundation
```

## リクエストを読み取り、レスポンスを返す

```php
use WPPack\Component\HttpFoundation\JsonResponse;
use WPPack\Component\HttpFoundation\Request;

$request = Request::createFromGlobals();

$name = $request->post->getString('name');
$page = $request->query->getInt('page', 1);

$response = $name === ''
    ? new JsonResponse(['error' => 'Name is required'], 400)
    : new JsonResponse(['name' => $name, 'page' => $page]);

$response->send();
exit;
```

WordPress は `$_GET`、`$_POST`、`$_COOKIE`、`$_SERVER` の値をスラッシュでエスケープします。`createFromGlobals()` は、エスケープされているかどうかを判定して元の値に戻すため、`wp_unslash()` を呼び出す必要はありません。

自動判定が適さない場合は、`Request::enableMagicQuotesHandling()`（常に戻す）または `Request::disableMagicQuotesHandling()`（戻さない）で指定します。

## リクエストの値を取得する

### パラメータ

```php
// $_GET
$page = $request->query->getInt('page', 1);
$active = $request->query->getBoolean('active', true);
$search = $request->query->getString('q');

// $_POST
$name = $request->post->getString('name');
$count = $request->post->getInt('count');

// 英字のみ、英数字のみを残す
$type = $request->query->getAlpha('type');
$code = $request->query->getAlnum('code');

// Cookie
$theme = $request->cookies->getString('theme');

// attributes、query、post の順に検索する
$value = $request->get('param');
```

`$request->attributes` には、Routing と Rest がルートのパラメータを設定します。

### ヘッダーと JSON

```php
$userAgent = $request->headers->get('User-Agent');
$authorization = $request->headers->get('Authorization');

if ($request->isJson()) {
    $data = $request->toArray();
}

// POST パラメータがある場合はその値、ない場合は JSON ボディから取得
$name = $request->getPayload()->getString('name');
```

ボディが不正な JSON の場合、`toArray()` と `getPayload()` は `\JsonException` をスローします。ボディが空の場合は、空の配列として扱われます。

### リクエストの情報

```php
$method = $request->getMethod();       // HTTP メソッド
$isPost = $request->isMethod('POST');  // メソッドの比較
$path = $request->getPathInfo();       // クエリ文字列を除いたパス
$isSecure = $request->isSecure();      // HTTPS かどうか
$isAjax = $request->isAjax();          // X-Requested-With が XMLHttpRequest かどうか
$clientIp = $request->getClientIp();   // クライアントの IP アドレス
```

> [!WARNING]
> `getClientIp()` は、`X-Forwarded-For` ヘッダーがある場合、その先頭の値を返します。このヘッダーはクライアントが自由に設定できます。信頼できるプロキシが上書きする環境でない限り、アクセス制限などの判定には使用しないでください。

## DI コンテナから注入する

[Kernel コンポーネント](../kernel/README.md)を使用すると、起動時に現在の `Request` がコンテナに登録され、コンストラクターで受け取れます。

```php
use WPPack\Component\HttpFoundation\Request;

final class ProductSearch
{
    public function __construct(
        private readonly Request $request,
    ) {}

    public function getPage(): int
    {
        return $this->request->query->getInt('page', 1);
    }
}
```

## テスト用のリクエストを作成する

`Request::create()` は、任意の内容のリクエストを作成します。

```php
use WPPack\Component\HttpFoundation\Request;

$request = Request::create('/search?q=foo');
$request = Request::create('/contact', 'POST', ['name' => 'John']);
```
