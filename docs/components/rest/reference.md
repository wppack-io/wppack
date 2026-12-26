# Rest reference

English | [日本語](../../ja/components/rest/reference.md)

The attributes, classes and methods. For how to use them, see [Rest](README.md).

## `#[RestRoute]`

`WPPack\Component\Rest\Attribute\RestRoute`

| Parameter | Description | Class | Method |
|---|---|---|---|
| `route` | Path (first argument) | Common path | Rest of the path |
| `methods` | HTTP methods: `HttpMethod`, a string, or an array of them | When `__invoke()` is used | Required |
| `namespace` | REST API namespace | Required | - |
| `name` | Route name | When `__invoke()` is used | Optional |
| `requirements` | Regular expressions of the parameters | Optional | Optional |

## `#[Param]`

`WPPack\Component\Rest\Attribute\Param`

Added to a method parameter.

| Parameter | Type | Description |
|---|---|---|
| `description` | `?string` | Description |
| `enum` | `?array` | Allowed values |
| `minimum`, `maximum` | `?int` | Range of the number |
| `minLength`, `maxLength` | `?int` | Range of the string length |
| `pattern` | `?string` | Regular expression |
| `format` | `?string` | Format, such as `email`, `date-time` or `uri` |
| `items` | `?string` | Type of the array elements |
| `validate` | `?string` | Name of the method that validates the value |
| `sanitize` | `?string` | Name of the method that converts the value |

## `#[Permission]`

`WPPack\Component\Rest\Attribute\Permission`

Added to a class or method. Either `callback` or `public: true` is required.

| Parameter | Type | Default | Description |
|---|---|---|---|
| `callback` | `?string` | `null` | Name of the method that returns whether access is allowed |
| `public` | `bool` | `false` | Allow everyone |

## RestRegistry

`WPPack\Component\Rest\RestRegistry`

### Constructor

| Parameter | Type | Description |
|---|---|---|
| `request` | `Request` | Required. Request passed to the controllers |
| `security` | `?Security` | Used for `#[CurrentUser]` and the permission methods of `AbstractRestController` |
| `isGrantedChecker` | `?IsGrantedChecker` | Decides `#[IsGranted]`. `current_user_can()` if omitted |

### Methods

| Method | Returns | Description |
|---|---|---|
| `register(object $controller)` | `void` | Register a controller |
| `has(string $name)` | `bool` | Whether the route name exists |
| `get(string $name)` | `RestEntry` | Get a route. `RouteNotFoundException` if it does not exist |
| `all()` | `list<RestEntry>` | All routes |

## RestUrlGenerator

`WPPack\Component\Rest\RestUrlGenerator`

| Method | Returns | Description |
|---|---|---|
| `generate(string $name, array $parameters = [])` | `string` | Generate a URL from a route name |
| `url(string $path = '')` | `string` | Value of `rest_url()` |
| `prefix()` | `string` | Value of `rest_get_url_prefix()` |

## Differences from Routing

| | [Routing](../routing/README.md) | Rest |
|---|---|---|
| Registered with | `add_rewrite_rule()` | `register_rest_route()` |
| Hook | `init` | `rest_api_init` |
| Response | Templates, JSON, redirects, files and so on | JSON, files and so on |
| HTTP exceptions | Show an error page | Converted to a `WP_Error` |
| Request | `Request` | `Request`, `\WP_REST_Request` |
| Permissions | `#[IsGranted]` | `#[Permission]`, `#[IsGranted]` |
| URL generation | `UrlGenerator` | `RestUrlGenerator` |
