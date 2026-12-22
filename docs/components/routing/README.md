# Routing Component

English | [日本語](../../ja/components/routing/README.md)

**Package:** `wppack/routing`
**Namespace:** `WPPack\Component\Routing\`
**Category:** HTTP

Wraps the WordPress rewrite rule API in a Symfony-style Controller + Route + Response pattern. It supports path-based route definitions modeled on the Symfony Router, and URL generation with `UrlGenerator`.

## Installation

```bash
composer require wppack/routing
```

## Basic concept

### Before (plain WordPress)

```php
add_action('init', function () {
    add_rewrite_rule('^products/([^/]+)/?$', 'index.php?product_slug=$matches[1]', 'top');
});
add_filter('query_vars', function ($vars) {
    $vars[] = 'product_slug';
    return $vars;
});
add_action('template_redirect', function () {
    $slug = get_query_var('product_slug');
    if (!$slug) return;
    get_header();
    echo '<h1>' . esc_html($slug) . '</h1>';
    get_footer();
    exit;
});
```

### After (WPPack — path-based route definition)

```php
use WPPack\Component\HttpFoundation\Request;
use WPPack\Component\Routing\Attribute\Route;
use WPPack\Component\Routing\Response\TemplateResponse;
use WPPack\Component\Routing\RouteRegistry;

#[Route('/products/{product_slug}', name: 'product_detail')]
class ShowProductController
{
    public function __invoke(string $productSlug): TemplateResponse
    {
        return new TemplateResponse(
            get_template_directory() . '/templates/single-product.php',
            ['product_slug' => $productSlug],
        );
    }
}

$registry = new RouteRegistry(Request::createFromGlobals());
$registry->register(new ShowProductController());
```

`{product_slug}` is automatically converted to the regular expression `[^/]+`, and the WordPress rewrite rule and query string are generated.

Pass a `Request` to `RouteRegistry`. Route parameter injection, the `methods` restriction, and trailing slash redirects all use the `Request`.

## Route parameters

| Parameter | Type | Default | Description |
|-----------|------|-----------|------|
| `path` | `string` | (required) | URL path pattern (e.g. `/products/{slug}`) |
| `name` | `string` | `''` | Route identifier (required for URL generation, and for routes without a `{param}`) |
| `requirements` | `array<string, string>` | `[]` | Regular expressions for parameters (same as Symfony) |
| `vars` | `array<string, string>` | `[]` | Static query variables |
| `position` | `RoutePosition` | `Top` | `Top` (takes precedence over existing rules) / `Bottom` |
| `methods` | `list<string>` | `[]` | HTTP methods the route handles (uppercase). Empty means all methods. Requests that do not match continue with normal WordPress processing |

### Path to regex/query conversion

`{param}` placeholders are automatically converted to WordPress rewrite rules:

```
path: '/products/{product_slug}'
requirements: []
→ regex: ^products/(?P<product_slug>[^/]+)/?$
→ query: index.php?product_slug=$matches[1]

path: '/events/{event_year}/{event_month}'
requirements: ['event_year' => '\d{4}', 'event_month' => '\d{2}']
→ regex: ^events/(?P<event_year>\d{4})/(?P<event_month>\d{2})/?$
→ query: index.php?event_year=$matches[1]&event_month=$matches[2]

path: '/events/{event_year}'
vars: ['post_type' => 'event']
→ regex: ^events/(?P<event_year>[^/]+)/?$
→ query: index.php?post_type=event&event_year=$matches[1]

path: '/products'
name: 'product_list'
→ regex: ^products/?$
→ query: index.php?_route_product_list=1
```

### Naming parameters

The name in `{param}` becomes a WordPress query variable as is. A request matches a route when any of the route's query variables has a value. For this reason, note the following two points.

- **Do not use the names of standard WordPress query variables**, such as `year`, `day`, `page`, `name`, and `p`. Variables that WordPress converts to integers, `year` in particular, are `0` on every page, so the route would run on every page of the site.
- **Do not use the same name in different routes.** If you register both `/events/{event_year}` and `/events/{event_year}/{event_slug}`, both controllers run for either URL. Use separate names, such as `/events/{archive_year}` and `/events/{event_year}/{event_slug}`.

### Trailing slash

Whether `path` ends with `/` determines the canonical URL. If the URL of a `GET` / `HEAD` request differs from the canonical form, it is redirected to the canonical URL with a 301.

- `path: '/products/{product_slug}'` → `/products/foo/` redirects to `/products/foo`
- `path: '/products/{product_slug}/'` → `/products/foo` redirects to `/products/foo/`

## URL generation

`UrlGenerator` generates URLs from a route name and parameters (the equivalent of Symfony's `UrlGenerator`).

### UrlGeneratorInterface

```php
namespace WPPack\Component\Routing\Generator;

interface UrlGeneratorInterface
{
    /**
     * @param array<string, string|int> $parameters
     * @throws RouteNotFoundException
     * @throws MissingParametersException
     */
    public function generate(string $name, array $parameters = []): string;
}
```

### Examples

```php
use WPPack\Component\Routing\Generator\UrlGenerator;

$generator = new UrlGenerator($registry);

// Single parameter
$url = $generator->generate('product_detail', ['product_slug' => 'foo']);
// → /products/foo

// Multiple parameters
$url = $generator->generate('event_archive', ['event_year' => 2024, 'event_month' => '03']);
// → /events/2024/03

// Unknown route → RouteNotFoundException
$generator->generate('nonexistent'); // throws RouteNotFoundException

// Missing parameter → MissingParametersException
$generator->generate('product_detail'); // throws MissingParametersException
```

The return value is a path that starts with `/`. Values are not URL-encoded. If you need a URL with the scheme and host, or if WordPress runs in a subdirectory, use it as `home_url($generator->generate(...))`.

### Registration with DI

```php
use WPPack\Component\DependencyInjection\ContainerBuilder;
use WPPack\Component\DependencyInjection\Reference;
use WPPack\Component\DependencyInjection\ServiceProviderInterface;
use WPPack\Component\HttpFoundation\RedirectResponse;
use WPPack\Component\HttpFoundation\Request;
use WPPack\Component\Routing\Generator\UrlGenerator;
use WPPack\Component\Routing\Generator\UrlGeneratorInterface;
use WPPack\Component\Routing\RouteRegistry;

// Register in a service provider
final class RoutingServiceProvider implements ServiceProviderInterface
{
    public function register(ContainerBuilder $builder): void
    {
        $builder->register(RouteRegistry::class)
            ->addArgument(new Reference(Request::class));
        $builder->register(UrlGenerator::class)
            ->addArgument(new Reference(RouteRegistry::class));
        $builder->setAlias(UrlGeneratorInterface::class, UrlGenerator::class);
    }
}

// Inject into a controller
class ProductController
{
    public function __construct(
        private readonly UrlGeneratorInterface $urlGenerator,
    ) {}

    public function redirectToProduct(string $slug): RedirectResponse
    {
        $url = $this->urlGenerator->generate('product_detail', ['product_slug' => $slug]);

        return new RedirectResponse($url);
    }
}
```

## Response types

A controller returns `?Response`. Returning `null` hands the request over to normal WordPress processing.

`TemplateResponse` and `BlockTemplateResponse` are in the `WPPack\Component\Routing\Response` namespace. `Response`, `JsonResponse`, `RedirectResponse`, and `BinaryFileResponse` are in the `WPPack\Component\HttpFoundation` namespace.

### TemplateResponse (classic template)

Specifies a PHP template file of the WordPress theme. The normal theme output, including `wp_head()` / `wp_footer()`, is rendered. `context` is passed with `set_query_var()`, and the template reads it with `get_query_var()`.

```php
#[Route('/member/{member_slug}', name: 'member_profile')]
class ShowMemberController
{
    public function __invoke(string $memberSlug): TemplateResponse
    {
        $member = $this->findMember($memberSlug);

        if (!$member) {
            throw new NotFoundException('Member not found.'); // show the 404 page
        }

        return new TemplateResponse(
            get_template_directory() . '/templates/single-member.php',
            ['member' => $member],
        );
    }
}
```

Template file (`templates/single-member.php`):

```php
<?php
$member = get_query_var('member');
get_header();
?>
<div class="member-profile">
    <h1><?= esc_html($member->name) ?></h1>
</div>
<?php get_footer(); ?>
```

### BlockTemplateResponse (FSE block template)

Specifies an FSE template of a block theme. A template in the theme's `templates/` directory or one created in the Site Editor is used.

```php
#[Route('/portfolio/{portfolio_slug}', name: 'portfolio_detail')]
class ShowPortfolioController
{
    public function __invoke(string $portfolioSlug): BlockTemplateResponse
    {
        return new BlockTemplateResponse(
            slug: 'single-portfolio',
            context: ['portfolio_slug' => $portfolioSlug],
        );
    }
}
```

The theme's `templates/single-portfolio.html` is used. This requires a block theme and WordPress 5.9+.

### JsonResponse

JSON API response. It is sent with `wp_send_json()`, which ends the request.

```php
class ProductApiController
{
    #[Route('/api/products', name: 'api_products')]
    public function list(): JsonResponse
    {
        $products = $this->repository->findAll();

        return new JsonResponse(['products' => $products]);
    }
}
```

### RedirectResponse

HTTP redirect. By default it uses `wp_safe_redirect()` (restricted to the same domain). For external redirects, specify `safe: false`. If you keep `safe` and specify an external host that is not allowed, the request is not redirected and is handled as a 403 error (see [Error handling](#error-handling)).

```php
return new RedirectResponse('/new-location');                     // 302 + wp_safe_redirect
return new RedirectResponse('/new-location', 301);                // 301 permanent redirect
return new RedirectResponse('https://external.com', safe: false); // redirect to an external site
```

### BinaryFileResponse (file download)

A response that sends a file. The equivalent of Symfony's `BinaryFileResponse`. The `Content-Type`, `Content-Disposition`, and `Content-Length` headers are added automatically.

```php
// Send as a download (default)
return new BinaryFileResponse('/path/to/report.pdf');

// Custom file name
return new BinaryFileResponse('/path/to/report.pdf', 'monthly-report.pdf');

// Show in the browser (inline)
return new BinaryFileResponse('/path/to/image.png', disposition: 'inline');

// With cache headers
return new BinaryFileResponse(
    '/path/to/file.zip',
    'archive.zip',
    headers: ['Cache-Control' => 'no-cache'],
);
```

### Response (HTML content)

Sends HTML directly and ends the request. Use it when you do not need the theme's header and footer.

```php
return new Response('<html><body><h1>Hello</h1></body></html>');
return new Response('Not Found', 404);
return new Response('', 204, ['X-Custom' => 'value']);
```

### null (hand over to WordPress)

When a controller returns `null`, normal WordPress template processing continues, and the template that matches the result of the main query is shown. This is useful for a route that sets a WordPress query with `vars` and switches to its own output only under certain conditions.

```php
#[Route('/events/{event_year}', name: 'event_by_year', vars: ['post_type' => 'event'])]
class EventByYearController
{
    public function __invoke(string $eventYear): ?TemplateResponse
    {
        if ((int) $eventYear >= 2020) {
            return null; // show the theme's archive for the event post type
        }

        return new TemplateResponse(
            get_template_directory() . '/templates/event-legacy.php',
            ['event_year' => (int) $eventYear],
        );
    }
}
```

`null` does not result in a 404. On a route that has only its own query variables, the WordPress main query is the list of posts, so the post list template is shown with status 200. To return a 404, throw `NotFoundException`.

## AbstractController

Provides helper methods similar to Symfony's `AbstractController`. Using it is optional — a controller can be a POPO (plain old PHP object) and return responses created with `new`. Extending `AbstractController` requires the `wppack/security` package to be installed, even if you do not use the Security features.

```php
use WPPack\Component\HttpFoundation\Exception\NotFoundException;
use WPPack\Component\Routing\AbstractController;
use WPPack\Component\Routing\Attribute\Route;
use WPPack\Component\Routing\Response\TemplateResponse;

#[Route('/products/{product_slug}', name: 'product_detail')]
class ShowProductController extends AbstractController
{
    public function __invoke(string $productSlug): TemplateResponse
    {
        $product = $this->findProduct($productSlug);

        if (!$product) {
            throw new NotFoundException('Product not found.');
        }

        return $this->renderTemplate(
            get_template_directory() . '/templates/single-product.php',
            ['product' => $product],
        );
    }
}
```

**Helper methods:**

| Method | Return type | Purpose |
|---------|--------|------|
| `$this->render($view, $parameters, $statusCode, $headers)` | `Response` | Render with Templating (Symfony style) |
| `$this->renderView($view, $parameters)` | `string` | Render with Templating (HTML string) |
| `$this->renderTemplate($template, $context, $statusCode, $headers)` | `TemplateResponse` | WordPress classic template |
| `$this->renderBlockTemplate($slug, $context, $statusCode, $headers)` | `BlockTemplateResponse` | WordPress FSE block template |
| `$this->json($data, $statusCode, $headers)` | `JsonResponse` | JSON response |
| `$this->redirect($url, $statusCode, $safe, $headers)` | `RedirectResponse` | Redirect |
| `$this->file($path, $filename, $disposition, $headers)` | `BinaryFileResponse` | File download |
| `$this->getUser()` | `?\WP_User` | Get the authenticated user |
| `$this->getUserId()` | `int` | Get the ID of the authenticated user (`0` if not logged in) |
| `$this->isGranted($attribute, $subject)` | `bool` | Permission check |
| `$this->denyAccessUnlessGranted($attribute, $subject, $message)` | `void` | Throws an exception without permission |

### Example with a multi-action controller

```php
class EventController extends AbstractController
{
    #[Route('/api/events', name: 'event_api')]
    public function api(): JsonResponse
    {
        return $this->json(['events' => $this->repository->findAll()]);
    }

    #[Route('/events/export', name: 'event_export')]
    public function export(): BinaryFileResponse
    {
        $path = $this->generateCsv();

        return $this->file($path, 'events.csv');
    }

    #[Route('/events', name: 'event_archive')]
    public function archive(): TemplateResponse
    {
        return $this->renderTemplate(
            get_template_directory() . '/templates/event-archive.php',
            ['events' => $this->repository->findAll()],
            headers: ['Cache-Control' => 'public, max-age=3600'],
        );
    }

    #[Route('/events/block', name: 'event_block')]
    public function blockPage(): BlockTemplateResponse
    {
        return $this->renderBlockTemplate('event-archive');
    }
}
```

## Error handling

When a controller throws an `HttpException`, the Routing component catches it and shows the appropriate error page. It does not catch exceptions other than `HttpException`.

### Basic usage

```php
use WPPack\Component\HttpFoundation\Exception\NotFoundException;
use WPPack\Component\HttpFoundation\Exception\ForbiddenException;

#[Route('/products/{product_slug}', name: 'product_detail')]
class ShowProductController
{
    public function __invoke(string $productSlug): TemplateResponse
    {
        $product = $this->findProduct($productSlug);

        if (!$product) {
            throw new NotFoundException('Product not found.');
        }

        if (!current_user_can('read_product', $product->id)) {
            throw new ForbiddenException('Access denied.');
        }

        return new TemplateResponse(
            get_template_directory() . '/templates/single-product.php',
            ['product' => $product],
        );
    }
}
```

You can throw in the same way when you use `AbstractController`:

```php
class ProductController extends AbstractController
{
    #[Route('/products/{product_slug}', name: 'product_detail')]
    public function show(string $productSlug): TemplateResponse
    {
        $product = $this->findProduct($productSlug);

        if (!$product) {
            throw new NotFoundException();
        }

        return $this->renderTemplate(
            get_template_directory() . '/templates/single-product.php',
            ['product' => $product],
        );
    }
}
```

### Template lookup order

When an exception occurs, the error template is looked up in this order:

1. **FSE block template** — `templates/{statusCode}.html` (e.g. `templates/404.html`, `templates/403.html`)
2. **Classic template** — `{statusCode}.php` (e.g. `404.php`, `403.php`)
3. **`wp_die()` fallback** — when no template is found

For `NotFoundException`, WordPress's `$wp_query->set_404()` is also called, so the behavior is consistent with the theme's 404 template.

### Error templates in the theme

The `exception` variable (an `HttpException` object) is passed to the template with `set_query_var()`.

**Classic themes:**

Place `403.php`, `500.php`, and so on in the theme root:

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

**Block themes:**

Place `templates/403.html`, `templates/500.html`, and so on, and edit them in the Site Editor or as HTML files.

### Hook points

| Hook | Type | Arguments | Purpose |
|--------|------|------|------|
| `wppack_routing_exception` | action | `HttpException $e` | Logging and monitoring |
| `wppack_routing_exception_response` | filter | `null`, `HttpException $e` → `?Response` | Override with a custom response |

```php
use WPPack\Component\HttpFoundation\Exception\HttpException;
use WPPack\Component\HttpFoundation\JsonResponse;
use WPPack\Component\HttpFoundation\Response;

// Logging (inject a LoggerInterface through DI or a closure)
add_action('wppack_routing_exception', function (HttpException $e) use ($logger): void {
    $logger->error('Routing exception', [
        'status' => $e->getStatusCode(),
        'message' => $e->getMessage(),
    ]);
});

// Return all errors as JSON (for APIs)
add_filter('wppack_routing_exception_response', function (?Response $response, HttpException $e): JsonResponse {
    return new JsonResponse(
        ['error' => $e->getErrorCode(), 'message' => $e->getMessage()],
        $e->getStatusCode(),
    );
}, 10, 2);
```

## Single-action controller (\_\_invoke)

As in Symfony, put a class-level `#[Route]` on a class that has an `__invoke()` method.

```php
use WPPack\Component\Routing\Attribute\Route;
use WPPack\Component\Routing\Response\TemplateResponse;

#[Route('/member/{member_slug}', name: 'member_profile')]
class ShowMemberController
{
    public function __invoke(string $memberSlug): TemplateResponse
    {
        return new TemplateResponse(
            get_template_directory() . '/templates/single-member.php',
            ['member_slug' => $memberSlug],
        );
    }
}
```

## Multi-action controller

Define multiple `#[Route]` methods in one controller class.

```php
use WPPack\Component\Routing\Attribute\Route;
use WPPack\Component\HttpFoundation\Exception\NotFoundException;
use WPPack\Component\Routing\Response\TemplateResponse;

class ProductController
{
    #[Route('/products', name: 'product_list')]
    public function list(): TemplateResponse
    {
        return new TemplateResponse(
            get_template_directory() . '/templates/product-list.php',
        );
    }

    #[Route('/products/{product_slug}', name: 'product_detail')]
    public function show(string $productSlug): TemplateResponse
    {
        $product = $this->findProduct($productSlug);

        if (!$product) {
            throw new NotFoundException('Product not found.');
        }

        return new TemplateResponse(
            get_template_directory() . '/templates/single-product.php',
            ['product' => $product],
        );
    }
}
```

## Using with DI

A controller is an ordinary class that supports constructor injection.

```php
#[Route('/portfolio/{portfolio_slug}', name: 'portfolio_detail')]
class ShowPortfolioController
{
    public function __construct(
        private readonly PortfolioRepository $repository,
    ) {}

    public function __invoke(string $portfolioSlug): TemplateResponse
    {
        $portfolio = $this->repository->findBySlug($portfolioSlug);

        if (!$portfolio) {
            throw new NotFoundException('Portfolio not found.');
        }

        return new TemplateResponse(
            get_template_directory() . '/templates/single-portfolio.php',
            ['portfolio' => $portfolio],
        );
    }
}

$registry->register($container->get(ShowPortfolioController::class));
```

## requirements (parameter regular expressions)

`requirements` specifies the regular expression pattern of each parameter. The API is the same as the Symfony Router.

```php
#[Route(
    '/events/{event_year}/{event_month}',
    name: 'event_archive',
    requirements: ['event_year' => '\d{4}', 'event_month' => '\d{2}'],
)]
class EventArchiveController
{
    public function __invoke(string $eventYear, string $eventMonth): TemplateResponse
    {
        // $eventYear is always a value that matches \d{4}
        // $eventMonth is always a value that matches \d{2}
        return new TemplateResponse(
            get_template_directory() . '/templates/event-archive.php',
            ['event_year' => (int) $eventYear, 'event_month' => (int) $eventMonth],
        );
    }
}
```

## vars (static query variables)

`vars` specifies static WordPress query variables for the route, for example `post_type`.

```php
#[Route('/events/{event_year}', name: 'event_by_year', vars: ['post_type' => 'event'])]
class EventByYearController
{
    public function __invoke(string $eventYear): TemplateResponse
    {
        // query: index.php?post_type=event&event_year=$matches[1]
        return new TemplateResponse(
            get_template_directory() . '/templates/event-year.php',
            ['event_year' => (int) $eventYear],
        );
    }
}
```

## Rewrite tags (advanced)

`#[RewriteTag]` registers a WordPress rewrite tag. You usually do not need it with path-based `{param}`. Use it to integrate with the WordPress permalink structure. Class-level tags are shared by all routes.

```php
use WPPack\Component\Routing\Attribute\RewriteTag;
use WPPack\Component\Routing\Attribute\Route;
use WPPack\Component\Routing\Response\TemplateResponse;

#[RewriteTag('%event_year%', '(\d{4})')]
#[RewriteTag('%event_month%', '(\d{2})')]
class EventController
{
    #[RewriteTag('%archive_year%', '(\d{4})')]
    #[RewriteTag('%archive_month%', '(\d{2})')]
    #[Route('/events/{archive_year}/{archive_month}', name: 'event_archive', requirements: ['archive_year' => '\d{4}', 'archive_month' => '\d{2}'])]
    public function archive(string $archiveYear, string $archiveMonth): TemplateResponse
    {
        return new TemplateResponse(
            get_template_directory() . '/templates/event-archive.php',
            [
                'archive_year' => (int) $archiveYear,
                'archive_month' => (int) $archiveMonth,
            ],
        );
    }

    #[RewriteTag('%event_slug%', '([^/]+)')]
    #[Route('/events/{event_year}/{event_month}/{event_slug}', name: 'event_detail', requirements: ['event_year' => '\d{4}', 'event_month' => '\d{2}'])]
    public function show(string $eventYear, string $eventMonth, string $eventSlug): TemplateResponse
    {
        return new TemplateResponse(
            get_template_directory() . '/templates/single-event.php',
            [
                'event_year' => (int) $eventYear,
                'event_month' => (int) $eventMonth,
                'event_slug' => $eventSlug,
            ],
        );
    }
}
```

## Automatic injection of Request and parameters

When you pass a `Request` to the `RouteRegistry` constructor, route parameters are injected into the parameters of the controller method. If you also pass an `ArgumentResolver` that contains `RequestValueResolver`, the `Request` object can be injected too.

- camelCase parameter names match snake_case query vars automatically (e.g. `$productSlug` → `product_slug`)
- Route parameters are also stored in `Request::$attributes`, so you can read them with `$request->attributes->get('product_slug')`
- Route parameter values are passed as strings
- Without a `Request`, all route parameters are `null`

```php
use WPPack\Component\HttpFoundation\ArgumentResolver;
use WPPack\Component\HttpFoundation\Request;
use WPPack\Component\HttpFoundation\RequestValueResolver;
use WPPack\Component\Routing\AbstractController;
use WPPack\Component\Routing\Attribute\Route;
use WPPack\Component\Routing\Response\TemplateResponse;
use WPPack\Component\Routing\RouteRegistry;

$request = Request::createFromGlobals();
$argumentResolver = new ArgumentResolver([
    new RequestValueResolver($request),
]);

$registry = new RouteRegistry($request, argumentResolver: $argumentResolver);

class ProductController extends AbstractController
{
    #[Route('/products/{product_slug}', name: 'product_detail')]
    public function show(Request $request, string $productSlug): TemplateResponse
    {
        // $productSlug is resolved from the query var 'product_slug' (camelCase → snake_case)
        // $request->attributes->get('product_slug') also works
        return $this->renderTemplate(
            get_template_directory() . '/templates/single-product.php',
            ['slug' => $productSlug],
        );
    }
}
```

## Security integration

### Permission checks with `#[IsGranted]`

Put `#[IsGranted]` (Role component) on a class or method to check permissions before the controller runs. Without permission, the request is handled as a `ForbiddenException` (403) by the [error handling](#error-handling). If you put it on both the class and the method, all of them must pass.

```php
use WPPack\Component\Role\Attribute\IsGranted;

#[Route('/reports/{report_id}', name: 'report_detail')]
#[IsGranted('edit_posts')]
class ShowReportController
{
    public function __invoke(string $reportId): TemplateResponse
    {
        return new TemplateResponse(
            get_template_directory() . '/templates/report.php',
            ['report_id' => (int) $reportId],
        );
    }
}
```

If you pass `Security` to `RouteRegistry`, the Security component (including voters) makes the decision. Otherwise `current_user_can()` is used.

To use the Security helper methods of `AbstractController`, pass `Security` to `RouteRegistry`. To inject the user with the `#[CurrentUser]` attribute, pass an `ArgumentResolver` that contains `CurrentUserValueResolver`.

### Injecting WP_User with `#[CurrentUser]`

```php
use WPPack\Component\Role\Attribute\IsGranted;
use WPPack\Component\Security\Attribute\CurrentUser;

class DashboardController extends AbstractController
{
    #[Route('/dashboard/{dashboard_page}', name: 'dashboard')]
    #[IsGranted('read')]
    public function index(#[CurrentUser] \WP_User $user, string $dashboardPage): TemplateResponse
    {
        return $this->renderTemplate(
            get_template_directory() . '/templates/dashboard.php',
            [
                'user' => $user,
                'page' => $dashboardPage,
            ],
        );
    }
}
```

### Security helper methods

A class that extends `AbstractController` can use the following Security methods (when `Security` is passed to `RouteRegistry`):

- `$this->getUser()` — get the authenticated user (`?\WP_User`)
- `$this->isGranted($attribute, $subject)` — permission check (`bool`)
- `$this->denyAccessUnlessGranted($attribute, $subject, $message)` — throw `WPPack\Component\Security\Exception\AccessDeniedException` without permission

`AccessDeniedException` is not an `HttpException`, so it is not converted to a 403 error page. To return a 403, use `#[IsGranted]`, or check the result of `isGranted()` and throw `ForbiddenException`.

### Setup

```php
use WPPack\Component\HttpFoundation\ArgumentResolver;
use WPPack\Component\HttpFoundation\Request;
use WPPack\Component\HttpFoundation\RequestValueResolver;
use WPPack\Component\Routing\RouteRegistry;
use WPPack\Component\Security\Security;
use WPPack\Component\Security\ValueResolver\CurrentUserValueResolver;

$request = Request::createFromGlobals();
$security = $container->get(Security::class);
$argumentResolver = new ArgumentResolver([
    new RequestValueResolver($request),
    new CurrentUserValueResolver($security),
]);

$registry = new RouteRegistry($request, $security, argumentResolver: $argumentResolver);
```

## Templating integration

When you pass a `TemplateRendererInterface` to `RouteRegistry`, the `render()` / `renderView()` methods of `AbstractController` can render with a template engine such as Twig.

```php
use WPPack\Component\HttpFoundation\Request;
use WPPack\Component\HttpFoundation\Response;
use WPPack\Component\Routing\AbstractController;
use WPPack\Component\Routing\Attribute\Route;
use WPPack\Component\Routing\RouteRegistry;
use WPPack\Component\Templating\TemplateRendererInterface;

class ProductController extends AbstractController
{
    #[Route('/products/{product_slug}', name: 'product_detail')]
    public function show(string $productSlug): Response
    {
        $product = $this->findProduct($productSlug);

        return $this->render('product/show.html.twig', [
            'product' => $product,
        ]);
    }
}

$request = Request::createFromGlobals();
$registry = new RouteRegistry(
    $request,
    renderer: $container->get(TemplateRendererInterface::class),
);
$registry->register(new ProductController());
```

`render()` renders the template with `TemplateRendererInterface::render()` and returns a `Response` that contains the HTML. `renderView()` returns only the rendered HTML string.

## RouteRegistry

```php
use WPPack\Component\Routing\RouteRegistry;

$request = Request::createFromGlobals();
$registry = new RouteRegistry($request, $security, argumentResolver: $argumentResolver);

// Single-action controller
$registry->register(new ShowProductController());

// Multi-action controller (all #[Route] methods are registered)
$registry->register(new EventController());

// Check registration
$registry->has('product_detail');         // true
$registry->all();         // array<string, RouteEntry>

// Get a route (RouteNotFoundException if not found)
$registry->get('product_detail');         // RouteEntry

// Flush rewrite rules (on plugin activation only!)
register_activation_hook(__FILE__, fn() => $registry->flush());
```

WordPress stores the rewrite rules, so you must flush them after you add or change routes. `flush()` calls `flush_rewrite_rules()`. `invalidate()` deletes the stored rules, and WordPress rebuilds them the next time it needs them. To use `invalidate()`, pass an `OptionManager` (`wppack/option`) as the `optionManager` constructor argument. Without it, a `LogicException` is thrown.

Use `addRoute()` to register a route without attributes. It suits paths that are decided at runtime.

```php
$registry->addRoute(
    path: '/login/callback',
    controller: $controller,
    action: 'callback',       // default is '__invoke'
    name: 'login_callback',
    methods: ['GET'],
);
```

All constructor arguments are optional:

| Argument | Type | Purpose |
|------|------|------|
| `request` | `?Request` | Route parameter injection, the `methods` check, trailing slash redirects |
| `security` | `?Security` | Security helpers of `AbstractController`, `#[IsGranted]` decisions |
| `renderer` | `?TemplateRendererInterface` | `render()` / `renderView()` |
| `isGrantedChecker` | `?IsGrantedChecker` | Replaces how `#[IsGranted]` is decided |
| `argumentResolver` | `?ArgumentResolver` | Injection of `Request`, `#[CurrentUser]`, and so on |
| `optionManager` | `?OptionManager` | `invalidate()` |

## Named Hook attributes

→ See the [Hook component documentation](../hook/routing.md).

## Placement in plugins and themes

When you create front-end page controllers in a plugin or theme, we recommend the following directory structure.

```
src/
└── Routing/
    └── Controller/
        ├── ProductPageController.php
        ├── EventController.php
        └── ArchiveController.php
```

Keep them in a separate directory from REST API controllers (`src/Rest/Controller/`).

> For details, see the [plugin development guide](../../guides/plugin-development.md) and the [theme development guide](../../guides/theme-development.md).

## Dependencies

### Required

- **HttpFoundation Component** — Request/Response foundation
- **Mime Component** — used to detect the MIME type in `BinaryFileResponse`
- **Role Component** — used for `#[IsGranted]`

### Recommended

- **Hook Component** — used for Named Hook attributes
- **DependencyInjection Component** — used for DI in controllers
- **Security Component** — used for `AbstractController`, `#[CurrentUser]` injection, and `getUser()` / `isGranted()`
- **Templating Component** — used for template rendering with `render()` / `renderView()`
- **Option Component** — used for `RouteRegistry::invalidate()`
