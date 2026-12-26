# Routing reference

English | [日本語](../../ja/components/routing/reference.md)

The attributes, classes and methods. For how to use them, see [Routing](README.md).

## `#[Route]`

`WPPack\Component\Routing\Attribute\Route`

Added to a class that has `__invoke()`, or to a public method.

| Parameter | Type | Default | Description |
|---|---|---|---|
| `path` | `string` | (required) | URL path, such as `/products/{product_slug}` |
| `name` | `string` | `''` | Route name, used to generate URLs and to look up the route |
| `requirements` | `array<string, string>` | `[]` | Regular expressions of the parameters |
| `vars` | `array<string, string>` | `[]` | Fixed query variables |
| `position` | `RoutePosition` | `RoutePosition::Top` | Position of the rewrite rule. `Top` takes precedence over existing rules, `Bottom` comes after them |
| `methods` | `list<string>` | `[]` | HTTP methods, in uppercase. All methods if empty |

## `#[RewriteTag]`

`WPPack\Component\Routing\Attribute\RewriteTag`

Added to a class or method, any number of times.

| Parameter | Type | Description |
|---|---|---|
| `tag` | `string` | Tag, such as `%event_year%` |
| `regex` | `string` | Regular expression, such as `(\d{4})` |

## Conversion to rewrite rules

`#[Route]` is converted to these rewrite rules.

```
path: '/products/{product_slug}'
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

## RouteRegistry

`WPPack\Component\Routing\RouteRegistry`

### Constructor

All parameters are optional.

| Parameter | Type | Purpose |
|---|---|---|
| `request` | `?Request` | Passing the path parameters, checking `methods`, trailing slash redirects. If omitted, the path parameters are `null` |
| `security` | `?Security` | Permission methods of `AbstractController`, deciding `#[IsGranted]` |
| `renderer` | `?TemplateRendererInterface` | `render()` and `renderView()` |
| `isGrantedChecker` | `?IsGrantedChecker` | Changing how `#[IsGranted]` is decided |
| `argumentResolver` | `?ArgumentResolver` | Parameters such as `Request` and `#[CurrentUser]` |
| `optionManager` | `?OptionManager` | `invalidate()` (`wppack/option`) |

### Methods

| Method | Returns | Description |
|---|---|---|
| `register(object $controller)` | `void` | Register a controller with `#[Route]` |
| `addRoute(string $path, object $controller, ...)` | `void` | [Register without attributes](routes.md#registering-without-attributes) |
| `has(string $name)` | `bool` | Whether the route exists |
| `get(string $name)` | `RouteEntry` | Get a route. `RouteNotFoundException` if it does not exist |
| `all()` | `array<string, RouteEntry>` | All routes |
| `flush()` | `void` | Regenerate the rewrite rules with `flush_rewrite_rules()` |
| `invalidate()` | `void` | Delete the stored rewrite rules. WordPress regenerates them when they are next needed. `LogicException` without `optionManager` |
| `RouteRegistry::invalidateNetwork()` | `void` | Static method that deletes the stored rewrite rules of every site of the network (of the site on a single site) |

## AbstractController

`WPPack\Component\Routing\AbstractController`

| Method | Returns | Description |
|---|---|---|
| `renderTemplate($template, $context, $statusCode, $headers)` | `TemplateResponse` | PHP template |
| `renderBlockTemplate($slug, $context, $statusCode, $headers)` | `BlockTemplateResponse` | Block template |
| `render($view, $parameters, $statusCode, $headers)` | `Response` | HTML created with the template engine |
| `renderView($view, $parameters)` | `string` | HTML string created with the template engine |
| `json($data, $statusCode, $headers)` | `JsonResponse` | JSON |
| `redirect($url, $statusCode, $safe, $headers)` | `RedirectResponse` | Redirect |
| `file($path, $filename, $disposition, $headers)` | `BinaryFileResponse` | File |
| `getUser()` | `?\WP_User` | Get the current user |
| `getUserId()` | `int` | Get the ID of the current user, `0` if not logged in |
| `isGranted($attribute, $subject)` | `bool` | Check a permission |
| `denyAccessUnlessGranted($attribute, $subject, $message)` | `void` | Throw an `AccessDeniedException` without the permission |
