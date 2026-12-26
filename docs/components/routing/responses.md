# Responses and errors

English | [日本語](../../ja/components/routing/responses.md)

The kinds of responses a controller can return, and how error pages are shown.

| Return value | Result |
|---|---|
| `TemplateResponse` | Shows a PHP template of the theme |
| `BlockTemplateResponse` | Shows a template of a block theme |
| `JsonResponse` | Sends JSON |
| `RedirectResponse` | Redirects |
| `BinaryFileResponse` | Sends a file |
| `Response` | Sends the body as it is |
| `null` | Continues with normal WordPress processing |

`TemplateResponse` and `BlockTemplateResponse` are in the namespace `WPPack\Component\Routing\Response`, the others in `WPPack\Component\HttpFoundation`.

## Theme templates

### Classic themes

Give the path of the PHP template and the values for it. The values are set with `set_query_var()`, and the template reads them with `get_query_var()`.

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

### Block themes

Give the slug of the template. A template in the `templates/` directory of the theme, or one created in the Site Editor, is used.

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

It is sent with `wp_send_json()`.

## Redirects

```php
return new RedirectResponse('/new-location');        // 302
return new RedirectResponse('/new-location', 301);   // 301

// Redirect to an external host
return new RedirectResponse('https://external.example.com/', safe: false);
```

By default, `wp_safe_redirect()` is used. For an external host that is not allowed, without `safe: false`, the request is not redirected and is handled as a 403 [error](#errors).

## Files

```php
// Download
return new BinaryFileResponse('/path/to/report.pdf');

// With a file name
return new BinaryFileResponse('/path/to/report.pdf', 'monthly-report.pdf');

// Show in the browser
return new BinaryFileResponse('/path/to/image.png', disposition: 'inline');

// With additional headers
return new BinaryFileResponse(
    '/path/to/file.zip',
    'archive.zip',
    headers: ['Cache-Control' => 'no-cache'],
);
```

The `Content-Type`, `Content-Disposition` and `Content-Length` headers are added automatically.

## HTML

Sends HTML directly, without the header and footer of the theme.

```php
return new Response('<html><body><h1>Hello</h1></body></html>');
return new Response('', 204, ['X-Custom' => 'value']);
```

## Continuing with WordPress

With `null`, WordPress shows the template for the result of the main query. Use it in a route that sets the main query with `vars` and shows its own output only under certain conditions.

```php
use WPPack\Component\Routing\Attribute\Route;
use WPPack\Component\Routing\Response\TemplateResponse;

#[Route('/events/{event_year}', name: 'event_by_year', vars: ['post_type' => 'event'])]
class EventByYearController
{
    public function __invoke(string $eventYear): ?TemplateResponse
    {
        if ((int) $eventYear >= 2020) {
            return null; // Shows the archive of the event post type of the theme
        }

        return new TemplateResponse(
            get_template_directory() . '/templates/event-legacy.php',
            ['event_year' => (int) $eventYear],
        );
    }
}
```

`null` is not a 404. In a route with only query variables of its own, the main query is the list of posts, and its template is shown with the status 200. To return a 404, throw a `NotFoundException`.

## Errors

An [HTTP exception](../http-foundation/responses.md#http-exceptions) thrown in a controller shows the error page for its status code. An `AccessDeniedException` is handled as a 403. Other exceptions are not caught.

```php
use WPPack\Component\HttpFoundation\Exception\ForbiddenException;
use WPPack\Component\HttpFoundation\Exception\NotFoundException;

throw new NotFoundException('Product not found.');
throw new ForbiddenException('Access denied.');
```

### Templates of error pages

The first one found in this order is used.

1. The block template `templates/{statusCode}.html`, such as `templates/403.html`
2. The PHP template `{statusCode}.php`, such as `403.php`
3. `wp_die()`

For a `NotFoundException`, `$wp_query->set_404()` is called too.

The template can read the thrown exception as `exception`.

```php
<?php
// 403.php
$exception = get_query_var('exception');
get_header();
?>
<h1>Access denied</h1>
<p><?= esc_html($exception->getMessage()) ?></p>
<?php get_footer(); ?>
```

### Handling errors with hooks

| Hook | Type | Arguments | Purpose |
|---|---|---|---|
| `wppack_routing_exception` | Action | `HttpException $e` | Logging and monitoring |
| `wppack_routing_exception_response` | Filter | `?Response $response`, `HttpException $e` | Replace the error page with another response |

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

// Return all errors as JSON
add_filter('wppack_routing_exception_response', static function (?Response $response, HttpException $e): JsonResponse {
    return new JsonResponse(
        ['error' => $e->getErrorCode(), 'message' => $e->getMessage()],
        $e->getStatusCode(),
    );
}, 10, 2);
```
