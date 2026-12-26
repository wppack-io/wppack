# Defining routes

English | [日本語](../../ja/components/routing/routes.md)

How to set paths, parameters and HTTP methods, and how to generate URLs. For all parameters of `#[Route]`, see the [reference](reference.md#route).

## Path parameters

`{param}` in a path matches one or more characters other than a slash. To restrict the format, set a regular expression in `requirements`.

```php
use WPPack\Component\Routing\Attribute\Route;
use WPPack\Component\Routing\Response\TemplateResponse;

#[Route(
    '/events/{event_year}/{event_month}',
    name: 'event_archive',
    requirements: ['event_year' => '\d{4}', 'event_month' => '\d{2}'],
)]
class EventArchiveController
{
    public function __invoke(string $eventYear, string $eventMonth): TemplateResponse
    {
        return new TemplateResponse(
            get_template_directory() . '/templates/event-archive.php',
            ['event_year' => (int) $eventYear, 'event_month' => (int) $eventMonth],
        );
    }
}
```

### Parameter names

The name in `{param}` becomes the name of a WordPress query variable. Different routes can use the same name, such as `/events/{event_year}` and `/events/{event_year}/{event_slug}`.

A route runs only if WordPress matched the URL of the request to the rewrite rule of that route. A query string such as `?event_year=2024` on another URL does not run it.

Names of standard WordPress query variables, such as `year`, `name` and `p`, can be used too. WordPress then also uses their values for the main query: with `/events/{year}`, for example, the main query is the archive of that year. To avoid this, use names of your own.

## Adding query variables

`vars` sets fixed WordPress query variables for the route, for example the post type of the main query.

```php
#[Route('/events/{event_year}', name: 'event_by_year', vars: ['post_type' => 'event'])]
```

## Restricting HTTP methods

Set the HTTP methods in `methods`, in uppercase. Requests with another method continue with normal WordPress processing.

```php
#[Route('/contact/send', name: 'contact_send', methods: ['POST'])]
```

## Trailing slash

Whether `path` ends with `/` decides the canonical form of the URL. A `GET` or `HEAD` request in the other form is redirected with a 301.

| `path` | Request | Redirected to |
|---|---|---|
| `/products/{product_slug}` | `/products/foo/` | `/products/foo` |
| `/products/{product_slug}/` | `/products/foo` | `/products/foo/` |

## Registering without attributes

If the path is only known at runtime, for example from a setting, register the route with `addRoute()`.

```php
$registry->addRoute(
    path: '/login/callback',
    controller: $controller,
    action: 'callback', // The default is __invoke
    name: 'login_callback',
    methods: ['GET'],
);
```

## Generating URLs

`UrlGenerator` generates URLs from a route name and parameters.

```php
use WPPack\Component\Routing\Generator\UrlGenerator;

$generator = new UrlGenerator($registry);

$generator->generate('product_detail', ['product_slug' => 'foo']);
// /products/foo

$generator->generate('event_archive', ['event_year' => 2024, 'event_month' => '03']);
// /events/2024/03
```

The return value is a path that starts with `/`. The parameter values are not URL-encoded. If you need a URL with the scheme and host, or if WordPress runs in a subdirectory, use `home_url($generator->generate(...))`.

A `RouteNotFoundException` is thrown if the route does not exist, and a `MissingParametersException` if parameters are missing.

After [registering it in a DI container](README.md#registering-in-a-di-container), inject it as `UrlGeneratorInterface`.

```php
use WPPack\Component\HttpFoundation\RedirectResponse;
use WPPack\Component\Routing\Attribute\Route;
use WPPack\Component\Routing\Generator\UrlGeneratorInterface;

#[Route('/items/{item_slug}', name: 'old_product_detail')]
class RedirectProductController
{
    public function __construct(
        private readonly UrlGeneratorInterface $urlGenerator,
    ) {}

    public function __invoke(string $itemSlug): RedirectResponse
    {
        return new RedirectResponse(
            $this->urlGenerator->generate('product_detail', ['product_slug' => $itemSlug]),
            301,
        );
    }
}
```

## Registering rewrite tags

`#[RewriteTag]` registers a WordPress rewrite tag. It is not needed if you only use `{param}`. Use it to share the tag with the WordPress permalink structure. A tag on the class is registered for all of its routes.

```php
use WPPack\Component\Routing\Attribute\RewriteTag;
use WPPack\Component\Routing\Attribute\Route;
use WPPack\Component\Routing\Response\TemplateResponse;

#[RewriteTag('%event_year%', '(\d{4})')]
class EventController
{
    #[RewriteTag('%event_slug%', '([^/]+)')]
    #[Route('/events/{event_year}/{event_slug}', name: 'event_detail', requirements: ['event_year' => '\d{4}'])]
    public function show(string $eventYear, string $eventSlug): TemplateResponse
    {
        return new TemplateResponse(
            get_template_directory() . '/templates/single-event.php',
            ['event_year' => (int) $eventYear, 'event_slug' => $eventSlug],
        );
    }
}
```
