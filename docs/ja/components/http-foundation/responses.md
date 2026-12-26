# レスポンスと HTTP 例外

[English](../../../components/http-foundation/responses.md) | 日本語

レスポンスのクラスと、HTTP エラーを表す例外を説明します。

## JSON

```php
use WPPack\Component\HttpFoundation\JsonResponse;

$response = new JsonResponse(['message' => 'Success']);

// ステータスコードとヘッダーを指定
$response = new JsonResponse(['error' => 'Not found'], 404, ['X-Custom-Header' => 'value']);

$response->send();
```

データは `JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE` でエンコードされます。変更するには、第 4 引数 `$encodingOptions` を指定します。

## HTML とテキスト

```php
use WPPack\Component\HttpFoundation\Response;

$response = new Response('Hello', 200, ['X-Custom' => 'value']);
$response->send(); // ヘッダーと本文を送信
```

## リダイレクト

```php
use WPPack\Component\HttpFoundation\RedirectResponse;

$response = new RedirectResponse('/new-url');
$response = new RedirectResponse('https://external.example.com/', 302, safe: false);
```

`safe` は [Routing](../routing/responses.md#リダイレクト) が参照する値です。`true`（デフォルト）の場合、許可されていない外部ホストへのリダイレクトを拒否します。`send()` で直接送信する場合、リダイレクト先は検証されません。

## ファイル

```php
use WPPack\Component\HttpFoundation\BinaryFileResponse;

$response = new BinaryFileResponse('/path/to/file.pdf', 'report.pdf', 'attachment');
```

`Content-Type`、`Content-Disposition`、`Content-Length` ヘッダーは、Routing と Rest がこのレスポンスを送信するときに追加します。`send()` で直接送信する場合は、引数 `$headers` で指定してください。

## フックの中で送信する

`send()` の後は `exit` で終了します。Ajax リクエストで `wp_die()` を呼び出すと、ステータスコードが 200 に変更されます。

```php
use WPPack\Component\Hook\Attribute\Action;
use WPPack\Component\Hook\Attribute\AsHookSubscriber;
use WPPack\Component\HttpFoundation\JsonResponse;
use WPPack\Component\HttpFoundation\Request;

#[AsHookSubscriber]
final class UserUpdateHandler
{
    public function __construct(
        private readonly Request $request,
    ) {}

    #[Action('wp_ajax_update_user')]
    public function onWpAjaxUpdateUser(): void
    {
        check_ajax_referer('update_user');

        $this->handle()->send();
        exit;
    }

    private function handle(): JsonResponse
    {
        if (!$this->request->isMethod('POST')) {
            return new JsonResponse(['error' => 'Method not allowed'], 405);
        }

        $userId = $this->request->post->getInt('user_id');

        if (!current_user_can('edit_user', $userId)) {
            return new JsonResponse(['error' => 'Forbidden'], 403);
        }

        $name = $this->request->post->getString('name');

        if ($name === '') {
            return new JsonResponse(['error' => 'Name is required'], 400);
        }

        wp_update_user(['ID' => $userId, 'display_name' => $name]);

        return new JsonResponse(['success' => true]);
    }
}
```

## HTTP 例外

HTTP エラーは例外としてスローできます。Routing、Rest、Ajax は、スローされた例外をそれぞれの形式のエラーレスポンスに変換します。

```php
use WPPack\Component\HttpFoundation\Exception\ForbiddenException;
use WPPack\Component\HttpFoundation\Exception\NotFoundException;

throw new NotFoundException('User not found.');
throw new ForbiddenException('Access denied.', 'user_access_denied');
```

| クラス | ステータスコード | デフォルトのエラーコード |
|---|---|---|
| `BadRequestException` | 400 | `http_bad_request` |
| `UnauthorizedException` | 401 | `http_unauthorized` |
| `ForbiddenException` | 403 | `http_forbidden` |
| `NotFoundException` | 404 | `http_not_found` |
| `MethodNotAllowedException` | 405 | `http_method_not_allowed` |
| `ConflictException` | 409 | `http_conflict` |
| `UnprocessableEntityException` | 422 | `http_unprocessable_entity` |

コンストラクターの引数は `(string $message, string $errorCode, ?\Throwable $previous)` で、すべて省略できます。いずれも `HttpException` を継承しています。値は `getStatusCode()` と `getErrorCode()` で取得できます。

表にないステータスコードには、`HttpException` を使用します。

```php
use WPPack\Component\HttpFoundation\Exception\HttpException;

throw new HttpException('Too many requests.', 429, 'too_many_requests');
```
