# Rest component

English | [日本語](../../ja/components/rest/README.md)

A controller framework that wraps the WordPress REST API in modern PHP. It provides Symfony-style attribute-based routing, type-safe requests and responses, and exception-based error handling.

## Installation

```bash
composer require wppack/rest
```

## Basic usage

### Defining a controller

```php
use WPPack\Component\Rest\AbstractRestController;
use WPPack\Component\Rest\Attribute\RestRoute;
use WPPack\Component\Rest\Attribute\Param;
use WPPack\Component\Rest\Attribute\Permission;
use WPPack\Component\HttpFoundation\Exception\NotFoundException;
use WPPack\Component\Rest\HttpMethod;
use WPPack\Component\HttpFoundation\Request;
use WPPack\Component\HttpFoundation\JsonResponse;
use WPPack\Component\HttpFoundation\Response;
use WPPack\Component\Role\Attribute\IsGranted;

#[RestRoute('/products', namespace: 'my-plugin/v1')]
#[Permission(public: true)]
class ProductController extends AbstractRestController
{
    #[RestRoute(methods: HttpMethod::GET, name: 'product_list')]
    public function list(
        #[Param(minimum: 1, maximum: 100)] int $perPage = 10,
        #[Param(minimum: 1)] int $page = 1,
    ): array {
        return ['data' => get_posts([
            'post_type' => 'product',
            'posts_per_page' => $perPage,
            'paged' => $page,
        ])];
    }

    #[RestRoute('/{id}', methods: HttpMethod::GET, name: 'product_show', requirements: ['id' => '\d+'])]
    public function show(int $id): JsonResponse
    {
        $product = get_post($id);
        if (!$product) {
            throw new NotFoundException('Product not found.');
        }

        return $this->json(['id' => $product->ID, 'title' => $product->post_title]);
    }

    #[RestRoute(methods: HttpMethod::POST)]
    #[IsGranted('edit_posts')]
    public function create(
        #[Param(minLength: 3)] string $title,
        Request $request,
    ): JsonResponse {
        $id = wp_insert_post(['post_title' => $title, 'post_type' => 'product']);
        return $this->created(['id' => $id]);
    }

    #[RestRoute('/{id}', methods: HttpMethod::DELETE, requirements: ['id' => '\d+'])]
    #[Permission(callback: 'canDelete')]
    public function delete(int $id): Response
    {
        wp_delete_post($id, true);
        return $this->noContent();
    }

    public function canDelete(\WP_REST_Request $request): bool
    {
        return current_user_can('delete_post', $request->get_param('id'));
    }
}
```

### Registering routes

```php
use WPPack\Component\HttpFoundation\Request;
use WPPack\Component\Rest\RestRegistry;

$registry = new RestRegistry(Request::createFromGlobals());
$registry->register(new ProductController());
```

`register()` adds the route registration to `rest_api_init`. Call it before `rest_api_init` fires.

Arguments of `RestRegistry`:

| Argument | Type | Purpose |
|------|------|------|
| `request` | `Request` | Required. The `Request` injected into controllers |
| `security` | `?Security` | `#[CurrentUser]` injection and the Security methods of `AbstractRestController` |
| `isGrantedChecker` | `?IsGrantedChecker` | Decides `#[IsGranted]`. If omitted, `current_user_can()` is used |

Extending `AbstractRestController` is optional. You can also return a `JsonResponse` or an array directly without extending it.

### DI container integration

`RestServiceProvider` registers `RestRegistry` and `RestUrlGenerator`. The compiler pass `RegisterRestControllersPass` passes services registered in the container to `RestRegistry` if their class has `#[RestRoute]` or if they have the `rest.controller` tag.

```php
use WPPack\Component\Rest\DependencyInjection\RegisterRestControllersPass;
use WPPack\Component\Rest\DependencyInjection\RestServiceProvider;
use WPPack\Component\Rest\RestRegistry;

$builder->addServiceProvider(new RestServiceProvider());
$builder->addCompilerPass(new RegisterRestControllersPass());
$builder->register(ProductController::class);

$container = $builder->compile();

// Controllers are registered when RestRegistry is retrieved
$container->get(RestRegistry::class);
```

`RestRegistry` receives the `Request` service of the container (registered by the Kernel component). If `Security` is registered in the container, `Security` and `IsGrantedChecker` are passed too. Add `RestServiceProvider` after `Security`.

## Attributes

### `#[RestRoute]`

Can be used at both the class level and the method level.

| Parameter | Description | Class level | Method level |
|-----------|------|:---:|:---:|
| `route` | Route path (first argument) | Prefix | Sub-route |
| `namespace` | REST API namespace | Required | - |
| `methods` | HTTP methods | For `__invoke` | Required |
| `name` | Route name (for URL generation) | For `__invoke` | Optional |
| `requirements` | Regular expression constraints for path parameters | Optional | Optional (merged) |

The attribute is `IS_REPEATABLE`, so a method can have multiple `#[RestRoute]` attributes.

#### Path-based route definition

`{param}` placeholders are automatically converted to `(?P<param>[^/]+)`. Use `requirements` to specify the regular expression pattern:

```php
// {id} → (?P<id>[^/]+) (default)
#[RestRoute('/{id}', methods: HttpMethod::GET)]

// {id} → (?P<id>\d+) (with requirements)
#[RestRoute('/{id}', methods: HttpMethod::GET, requirements: ['id' => '\d+'])]
```

Class-level and method-level `requirements` are merged (the method takes precedence).

The conventional `(?P<param>...)` form also works as is. However, `RestUrlGenerator` can fill in values only for the `{param}` form.

#### `__invoke` controller

When you specify `methods` in the class-level `#[RestRoute]`, the `__invoke()` method is used as the handler:

```php
#[RestRoute('/health', namespace: 'my-plugin/v1', methods: HttpMethod::GET, name: 'health_check')]
#[Permission(public: true)]
class HealthController
{
    public function __invoke(): array
    {
        return ['status' => 'ok'];
    }
}
```

An `__invoke` handler and regular method routes can be combined in the same class.

### `#[Param]`

Used at the parameter level. The name, type, required, and default are inferred from the PHP parameter definition. Specify only additional validation constraints.

```php
#[Param(minimum: 1, maximum: 100, description: 'Items per page')]
int $perPage = 10
```

| Parameter | Type | Description |
|-----------|------|------|
| `description` | `?string` | Description |
| `enum` | `?array` | List of allowed values |
| `minimum` / `maximum` | `?int` | Range of the number |
| `minLength` / `maxLength` | `?int` | Range of the string length |
| `pattern` | `?string` | Regular expression pattern |
| `format` | `?string` | Format (`email`, `date-time`, `uri`, and so on) |
| `items` | `?string` | Type of the elements of an `array` |
| `validate` | `?string` | Name of the controller method used for validation. It returns `bool` |
| `sanitize` | `?string` | Name of the controller method used for sanitization. It returns the sanitized value |

The `validate` and `sanitize` methods must be public and accept `($value, \WP_REST_Request $request, string $key)`. When you specify `sanitize`, the standard WordPress schema validation and type conversion do not run, so do the type conversion and any validation you need in that method and in `validate`.

**Inference rules:**
- **Name**: the PHP parameter name converted to snake_case (`$perPage` → `per_page`)
- **Type**: `int` → `'integer'`, `string` → `'string'`, `bool` → `'boolean'`, `float` → `'number'`, `array` → `'array'`, anything else → `'string'`
- **required**: `true` when there is no default value
- **default**: the PHP default value as is (not set when it is `null`)

### `#[Permission]`

Used at the class level (default) and the method level (override). It controls the REST-specific `callback` and `public`.

```php
#[Permission(callback: 'canDelete')]       // use a controller method as the callback
#[Permission(public: true)]                // public endpoint
```

The callback must be a public method that accepts a `\WP_REST_Request` and returns `bool`.

Use `#[IsGranted]` (`WPPack\Component\Role\Attribute\IsGranted` in the Role component) for capability checks:

```php
#[IsGranted('edit_posts')]                 // capability check
#[IsGranted('edit_post', subject: 42)]     // object-level permission
```

All `#[IsGranted]` attributes on the class and the method, and the `#[Permission]` callback, must pass. If you use both `#[Permission(public: true)]` and `#[IsGranted]`, the `#[IsGranted]` check still runs.

> [!WARNING]
> A route with neither `#[Permission]` nor `#[IsGranted]` is accessible to everyone.

## Responses

### Response flow

```
Return value of the controller method → conversion for the WP REST API
├── JsonResponse            → WP_REST_Response (data + status + headers)
├── Response                → WP_REST_Response (body + status + headers; a JSON body is decoded)
│   └── with a Content-Type other than JSON → the body is sent as it is
├── BinaryFileResponse      → the file is sent
├── array and other values  → converted with rest_ensure_response()
├── null                    → 204 No Content
├── throw HttpException     → converted to WP_Error
└── throw AccessDeniedException → converted to WP_Error (403)
```

### `AbstractRestController` helpers

| Method | Return type | Status |
|---------|--------|-----------|
| `json($data, $statusCode, $headers)` | `JsonResponse` | 200 (default) |
| `created($data, $headers)` | `JsonResponse` | 201 |
| `noContent($headers)` | `Response` | 204 |
| `response($data, $statusCode, $headers)` | `Response` | 200 (default) |

A string passed to `response()` as `$data` is used as the body as is, and any other value is encoded as JSON. Without a `Content-Type` the REST API sends the body as JSON: a body that is valid JSON is returned as that data, and any other body as a JSON string.

### Other formats than JSON

A `Response` with a `Content-Type` other than JSON is sent as it is, and a `BinaryFileResponse` sends its file. The permission check, the status and the headers are those of every REST response.

```php
use WPPack\Component\HttpFoundation\BinaryFileResponse;

return $this->response($csv, 200, [
    'Content-Type' => 'text/csv; charset=UTF-8',
    'Content-Disposition' => 'attachment; filename="products.csv"',
]);

return new BinaryFileResponse('/path/to/report.pdf', 'monthly-report.pdf');
```

`BinaryFileResponse` adds `Content-Type`, `Content-Disposition` and `Content-Length`, as in [routes](../routing/README.md). With `?_envelope`, and in `rest_do_request()`, the text of a `Response` is the data of the response, and that of a file is `null`.

### Using Security

When you pass `Security` (`wppack/security`) to `RestRegistry`, you can inject the logged-in user with `#[CurrentUser]` and use `getUser()`, `getUserId()`, `isGranted()`, and `denyAccessUnlessGranted()` of `AbstractRestController`.

```php
use WPPack\Component\Security\Attribute\CurrentUser;

#[RestRoute('/me', methods: HttpMethod::GET)]
#[IsGranted('read')]
public function me(#[CurrentUser] \WP_User $user): JsonResponse
{
    return $this->json(['id' => $user->ID, 'name' => $user->display_name]);
}
```

The `AccessDeniedException` thrown by `denyAccessUnlessGranted()` is converted to a `WP_Error` with the code `http_forbidden` and the status 403.

## Request

Controller methods can receive a `Request` (HttpFoundation) or a `\WP_REST_Request` (WordPress native).

```php
use WPPack\Component\HttpFoundation\Request;

public function show(Request $request): JsonResponse
{
    $headers = $request->headers->get('Authorization');
    $body = $request->getContent();
    // ...
}
```

URL parameters are also available with `$request->attributes->get('id')`.

You can also receive `\WP_REST_Request` directly:

```php
public function show(\WP_REST_Request $request): JsonResponse
{
    // Use the native WordPress API
}
```

## Exception-based error handling

A thrown `HttpException` is automatically converted to a `WP_Error`.

```php
use WPPack\Component\HttpFoundation\Exception\NotFoundException;
use WPPack\Component\HttpFoundation\Exception\BadRequestException;
use WPPack\Component\HttpFoundation\Exception\ForbiddenException;

throw new NotFoundException('Product not found.');      // 404
throw new BadRequestException('Invalid input.');        // 400
throw new ForbiddenException('Access denied.');         // 403
```

### Exceptions

| Class | Status | Default errorCode |
|--------|-----------|---------------------|
| `BadRequestException` | 400 | `http_bad_request` |
| `UnauthorizedException` | 401 | `http_unauthorized` |
| `ForbiddenException` | 403 | `http_forbidden` |
| `NotFoundException` | 404 | `http_not_found` |
| `MethodNotAllowedException` | 405 | `http_method_not_allowed` |
| `ConflictException` | 409 | `http_conflict` |
| `UnprocessableEntityException` | 422 | `http_unprocessable_entity` |

You can change the errorCode with the second argument (e.g. `new NotFoundException('Product not found.', 'product_not_found')`).

## Named Hook attributes

→ See the [Hook component documentation](../hook/rest.md).

## Differences from the Routing component

| | Routing | Rest |
|---|---------|------|
| Registered with | `add_rewrite_rule()` | `register_rest_route()` |
| Hook | `init` | `rest_api_init` |
| Response | Template/Block/Redirect and more | Response/JsonResponse |
| Error handling | `throw HttpException` → error page | `throw HttpException` → `WP_Error` |
| Request | `Request` + automatic parameter injection | `Request` / `WP_REST_Request` |
| Permissions | `#[IsGranted]` | `#[Permission]` + `#[IsGranted]` |
| Path-based definition | `{param}` → rewrite rule | `{param}` → `(?P<param>...)` |
| `__invoke` | Supported | Supported |
| URL generation | `UrlGenerator::generate()` | `RestUrlGenerator::generate()` |

## RestUrlGenerator

A utility class that generates REST API URLs. It wraps `rest_url()` / `rest_get_url_prefix()` and also generates URLs from named routes.

```php
use WPPack\Component\Rest\RestUrlGenerator;

// Inject RestRegistry through the DI container or manually
$restUrl = new RestUrlGenerator($registry);

// Basic URL generation
$restUrl->url('wppack/v1/s3/presigned-url');
// => https://example.com/wp-json/wppack/v1/s3/presigned-url

$restUrl->prefix();
// => 'wp-json'

// Generate a URL from a named route
$restUrl->generate('product_show', ['id' => 42]);
// => https://example.com/wp-json/my-plugin/v1/products/42

$restUrl->generate('product_list');
// => https://example.com/wp-json/my-plugin/v1/products
```

**Main uses:**
- Generating URLs from named routes (with parameters)
- Passing REST API URLs to JavaScript when you want to inject the generator through DI instead of calling `rest_url()` directly

### Looking up named routes

You can also look up named routes directly in `RestRegistry`:

```php
$registry->has('product_show');  // true
$registry->get('product_show'); // RestEntry
```

A `RouteNotFoundException` is thrown for an unknown route name. `generate()` throws a `MissingParametersException` when parameters are missing.

## Placement in plugins and themes

When you create REST controllers in a plugin or theme, we recommend the following directory structure.

```
src/
└── Rest/
    └── Controller/
        ├── ProductController.php
        ├── UserController.php
        └── OrderController.php
```

> For details, see the [plugin development guide](../../guides/plugin-development.md) and the [theme development guide](../../guides/theme-development.md).
