# Responses and HTTP exceptions

English | [日本語](../../ja/components/http-foundation/responses.md)

The response classes, and the exceptions that represent HTTP errors.

## JSON

```php
use WPPack\Component\HttpFoundation\JsonResponse;

$response = new JsonResponse(['message' => 'Success']);

// With a status code and headers
$response = new JsonResponse(['error' => 'Not found'], 404, ['X-Custom-Header' => 'value']);

$response->send();
```

The data is encoded with `JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE`. To change this, pass the fourth argument `$encodingOptions`.

## HTML and text

```php
use WPPack\Component\HttpFoundation\Response;

$response = new Response('Hello', 200, ['X-Custom' => 'value']);
$response->send(); // Sends the headers and the body
```

## Redirects

```php
use WPPack\Component\HttpFoundation\RedirectResponse;

$response = new RedirectResponse('/new-url');
$response = new RedirectResponse('https://external.example.com/', 302, safe: false);
```

`safe` is read by [Routing](../routing/responses.md#redirects). With `true` (the default), it refuses to redirect to an external host that is not allowed. When you send the response directly with `send()`, the target is not validated.

## Files

```php
use WPPack\Component\HttpFoundation\BinaryFileResponse;

$response = new BinaryFileResponse('/path/to/file.pdf', 'report.pdf', 'attachment');
```

Routing and Rest add the `Content-Type`, `Content-Disposition` and `Content-Length` headers when they send this response. When you send it directly with `send()`, pass them in the `$headers` argument.

## Sending from a hook

End the request with `exit` after `send()`. In an Ajax request, `wp_die()` changes the status code to 200.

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

## HTTP exceptions

HTTP errors can be thrown as exceptions. Routing, Rest and Ajax convert them to error responses in their own format.

```php
use WPPack\Component\HttpFoundation\Exception\ForbiddenException;
use WPPack\Component\HttpFoundation\Exception\NotFoundException;

throw new NotFoundException('User not found.');
throw new ForbiddenException('Access denied.', 'user_access_denied');
```

| Class | Status code | Default error code |
|---|---|---|
| `BadRequestException` | 400 | `http_bad_request` |
| `UnauthorizedException` | 401 | `http_unauthorized` |
| `ForbiddenException` | 403 | `http_forbidden` |
| `NotFoundException` | 404 | `http_not_found` |
| `MethodNotAllowedException` | 405 | `http_method_not_allowed` |
| `ConflictException` | 409 | `http_conflict` |
| `UnprocessableEntityException` | 422 | `http_unprocessable_entity` |

The constructor takes `(string $message, string $errorCode, ?\Throwable $previous)`, all optional. All of them extend `HttpException`. Read the values with `getStatusCode()` and `getErrorCode()`.

For a status code that is not in the table, use `HttpException`.

```php
use WPPack\Component\HttpFoundation\Exception\HttpException;

throw new HttpException('Too many requests.', 429, 'too_many_requests');
```
