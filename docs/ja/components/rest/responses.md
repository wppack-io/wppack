# レスポンスとエラー

[English](../../../components/rest/responses.md) | 日本語

コントローラーの戻り値と例外が、REST API のレスポンスに変換される方法を説明します。

| 戻り値、例外 | レスポンス |
|---|---|
| `JsonResponse` | データを JSON で送信 |
| `Response` | 本文を JSON で送信。`Content-Type` が JSON 以外の場合は、本文をそのまま送信 |
| `BinaryFileResponse` | ファイルを送信 |
| 配列などその他の値 | `rest_ensure_response()` で変換 |
| `null` | 204 No Content |
| `HttpException` | `WP_Error` に変換 |
| `AccessDeniedException` | `WP_Error` に変換（403、コードは `http_forbidden`） |

## JSON を返す

`AbstractRestController` の補助メソッドを使用できます。

| メソッド | 戻り値 | ステータス |
|---|---|---|
| `json($data, $statusCode, $headers)` | `JsonResponse` | 200（デフォルト） |
| `created($data, $headers)` | `JsonResponse` | 201 |
| `noContent($headers)` | `Response` | 204 |
| `response($data, $statusCode, $headers)` | `Response` | 200（デフォルト） |

`response()` に文字列を渡すと、そのまま本文になります。それ以外の値は、JSON にエンコードされます。`Content-Type` を指定しない場合、本文が正しい JSON であればそのデータが、それ以外であれば JSON の文字列が送信されます。

## JSON 以外の形式を返す

```php
use WPPack\Component\HttpFoundation\BinaryFileResponse;

// CSV
return $this->response($csv, 200, [
    'Content-Type' => 'text/csv; charset=UTF-8',
    'Content-Disposition' => 'attachment; filename="products.csv"',
]);

// ファイル
return new BinaryFileResponse('/path/to/report.pdf', 'monthly-report.pdf');
```

`BinaryFileResponse` には、`Content-Type`、`Content-Disposition`、`Content-Length` ヘッダーが自動で追加されます。権限の確認、ステータス、ヘッダーの扱いは、ほかの REST API のレスポンスと同じです。

`?_envelope` を付けたリクエストと `rest_do_request()` では、`Response` の本文がレスポンスのデータになり、`BinaryFileResponse` のデータは `null` になります。

## エラーを返す

[HttpFoundation の HTTP 例外](../http-foundation/responses.md#http-例外)をスローします。

```php
use WPPack\Component\HttpFoundation\Exception\BadRequestException;
use WPPack\Component\HttpFoundation\Exception\NotFoundException;

throw new BadRequestException('Invalid input.');
throw new NotFoundException('Product not found.', 'product_not_found');
```

2 つ目の例は、次のレスポンスになります。第 2 引数を省略した場合、`code` は `http_not_found` です。

```json
{
    "code": "product_not_found",
    "message": "Product not found.",
    "data": {"status": 404}
}
```
