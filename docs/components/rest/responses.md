# Responses and errors

English | [日本語](../../ja/components/rest/responses.md)

How the return values and exceptions of controllers are converted to REST API responses.

| Return value or exception | Response |
|---|---|
| `JsonResponse` | Sends the data as JSON |
| `Response` | Sends the body as JSON. With a `Content-Type` other than JSON, sends the body as it is |
| `BinaryFileResponse` | Sends the file |
| Arrays and other values | Converted with `rest_ensure_response()` |
| `null` | 204 No Content |
| `HttpException` | Converted to a `WP_Error` |
| `AccessDeniedException` | Converted to a `WP_Error` (403, code `http_forbidden`) |

## Returning JSON

`AbstractRestController` has these helper methods.

| Method | Returns | Status |
|---|---|---|
| `json($data, $statusCode, $headers)` | `JsonResponse` | 200 (default) |
| `created($data, $headers)` | `JsonResponse` | 201 |
| `noContent($headers)` | `Response` | 204 |
| `response($data, $statusCode, $headers)` | `Response` | 200 (default) |

A string given to `response()` becomes the body as it is. Any other value is encoded as JSON. Without a `Content-Type`, a body that is valid JSON is sent as that data, and any other body as a JSON string.

## Returning other formats

```php
use WPPack\Component\HttpFoundation\BinaryFileResponse;

// CSV
return $this->response($csv, 200, [
    'Content-Type' => 'text/csv; charset=UTF-8',
    'Content-Disposition' => 'attachment; filename="products.csv"',
]);

// File
return new BinaryFileResponse('/path/to/report.pdf', 'monthly-report.pdf');
```

The `Content-Type`, `Content-Disposition` and `Content-Length` headers are added to a `BinaryFileResponse` automatically. The permission check, the status and the headers work as for any other REST API response.

For requests with `?_envelope`, and with `rest_do_request()`, the body of a `Response` is the data of the response, and the data of a `BinaryFileResponse` is `null`.

## Returning errors

Throw an [HTTP exception of HttpFoundation](../http-foundation/responses.md#http-exceptions).

```php
use WPPack\Component\HttpFoundation\Exception\BadRequestException;
use WPPack\Component\HttpFoundation\Exception\NotFoundException;

throw new BadRequestException('Invalid input.');
throw new NotFoundException('Product not found.', 'product_not_found');
```

The second example gives this response. Without the second argument, `code` is `http_not_found`.

```json
{
    "code": "product_not_found",
    "message": "Product not found.",
    "data": {"status": 404}
}
```
