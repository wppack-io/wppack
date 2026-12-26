# レスポンスとエラー

[English](../../../components/routing/responses.md) | 日本語

コントローラーが返すレスポンスの種類と、エラーページの表示方法を説明します。

| 戻り値 | 動作 |
|---|---|
| `TemplateResponse` | テーマの PHP テンプレートを表示 |
| `BlockTemplateResponse` | ブロックテーマのテンプレートを表示 |
| `JsonResponse` | JSON を送信 |
| `RedirectResponse` | リダイレクト |
| `BinaryFileResponse` | ファイルを送信 |
| `Response` | 本文をそのまま送信 |
| `null` | WordPress の通常の処理に進む |

`TemplateResponse` と `BlockTemplateResponse` の名前空間は `WPPack\Component\Routing\Response`、それ以外は `WPPack\Component\HttpFoundation` です。

## テーマのテンプレート

### クラシックテーマ

PHP テンプレートのパスと、テンプレートに渡す値を指定します。値は `set_query_var()` で設定され、テンプレートでは `get_query_var()` で取得します。

```php
return new TemplateResponse(
    get_template_directory() . '/templates/single-member.php',
    ['member' => $member],
);
```

```php
<?php
// templates/single-member.php
$member = get_query_var('member');
get_header();
?>
<div class="member-profile">
    <h1><?= esc_html($member->name) ?></h1>
</div>
<?php get_footer(); ?>
```

### ブロックテーマ

テンプレートのスラッグを指定します。テーマの `templates/` ディレクトリのテンプレート、またはサイトエディターで作成したテンプレートが使用されます。

```php
// templates/single-portfolio.html
return new BlockTemplateResponse(
    slug: 'single-portfolio',
    context: ['portfolio_slug' => $portfolioSlug],
);
```

## JSON

```php
return new JsonResponse(['products' => $products]);
return new JsonResponse(['error' => 'Invalid input'], 400);
```

`wp_send_json()` で送信されます。

## リダイレクト

```php
return new RedirectResponse('/new-location');        // 302
return new RedirectResponse('/new-location', 301);   // 301

// 外部のホストへのリダイレクト
return new RedirectResponse('https://external.example.com/', safe: false);
```

デフォルトでは `wp_safe_redirect()` が使用されます。`safe: false` を指定せずに、許可されていない外部のホストを指定した場合は、リダイレクトせずに 403 の[エラー](#エラー)として処理されます。

## ファイル

```php
// ダウンロード
return new BinaryFileResponse('/path/to/report.pdf');

// ファイル名を指定
return new BinaryFileResponse('/path/to/report.pdf', 'monthly-report.pdf');

// ブラウザーで表示
return new BinaryFileResponse('/path/to/image.png', disposition: 'inline');

// ヘッダーを追加
return new BinaryFileResponse(
    '/path/to/file.zip',
    'archive.zip',
    headers: ['Cache-Control' => 'no-cache'],
);
```

`Content-Type`、`Content-Disposition`、`Content-Length` ヘッダーは自動で追加されます。

## HTML

テーマのヘッダーとフッターを使用せずに、HTML を直接送信します。

```php
return new Response('<html><body><h1>Hello</h1></body></html>');
return new Response('', 204, ['X-Custom' => 'value']);
```

## WordPress の処理に進む

`null` を返すと、WordPress がメインクエリの結果に応じたテンプレートを表示します。`vars` でメインクエリを指定したルートで、特定の条件の場合だけ独自の表示に切り替えるときに使用します。

```php
use WPPack\Component\Routing\Attribute\Route;
use WPPack\Component\Routing\Response\TemplateResponse;

#[Route('/events/{event_year}', name: 'event_by_year', vars: ['post_type' => 'event'])]
class EventByYearController
{
    public function __invoke(string $eventYear): ?TemplateResponse
    {
        if ((int) $eventYear >= 2020) {
            return null; // テーマの event 投稿タイプのアーカイブを表示
        }

        return new TemplateResponse(
            get_template_directory() . '/templates/event-legacy.php',
            ['event_year' => (int) $eventYear],
        );
    }
}
```

`null` は 404 にはなりません。独自のクエリ変数だけを使用するルートでは、メインクエリは投稿の一覧になり、そのテンプレートがステータス 200 で表示されます。404 を返すには、`NotFoundException` をスローします。

## エラー

コントローラーで [HTTP 例外](../http-foundation/responses.md#http-例外)をスローすると、ステータスコードに応じたエラーページが表示されます。`AccessDeniedException` は 403 として処理されます。それ以外の例外はキャッチされません。

```php
use WPPack\Component\HttpFoundation\Exception\ForbiddenException;
use WPPack\Component\HttpFoundation\Exception\NotFoundException;

throw new NotFoundException('Product not found.');
throw new ForbiddenException('Access denied.');
```

### エラーページのテンプレート

次の順に検索し、最初に見つかったものを使用します。

1. ブロックテンプレート `templates/{statusCode}.html`（例: `templates/403.html`）
2. PHP テンプレート `{statusCode}.php`（例: `403.php`）
3. `wp_die()`

`NotFoundException` の場合は、`$wp_query->set_404()` も呼び出されます。

テンプレートでは、スローされた例外を `exception` として取得できます。

```php
<?php
// 403.php
$exception = get_query_var('exception');
get_header();
?>
<h1>アクセスが拒否されました</h1>
<p><?= esc_html($exception->getMessage()) ?></p>
<?php get_footer(); ?>
```

### フックでエラーを処理する

| フック | 種類 | 引数 | 用途 |
|---|---|---|---|
| `wppack_routing_exception` | アクション | `HttpException $e` | ログへの記録、監視 |
| `wppack_routing_exception_response` | フィルター | `?Response $response`, `HttpException $e` | エラーページを別のレスポンスに変更 |

```php
use WPPack\Component\HttpFoundation\Exception\HttpException;
use WPPack\Component\HttpFoundation\JsonResponse;
use WPPack\Component\HttpFoundation\Response;

add_action('wppack_routing_exception', static function (HttpException $e) use ($logger): void {
    $logger->error('Routing exception', [
        'status' => $e->getStatusCode(),
        'message' => $e->getMessage(),
    ]);
});

// すべてのエラーを JSON で返す
add_filter('wppack_routing_exception_response', static function (?Response $response, HttpException $e): JsonResponse {
    return new JsonResponse(
        ['error' => $e->getErrorCode(), 'message' => $e->getMessage()],
        $e->getStatusCode(),
    );
}, 10, 2);
```
