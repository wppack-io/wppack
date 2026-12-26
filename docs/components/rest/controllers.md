# Controllers

English | [日本語](../../ja/components/rest/controllers.md)

How to set routes, parameters and permissions, and how to receive the request.

## Defining routes

The path of a route is the path of the class followed by the path of the method.

`{param}` matches one or more characters other than a slash. To restrict the format, set a regular expression in `requirements`.

```php
#[RestRoute('/{id}', methods: HttpMethod::GET, requirements: ['id' => '\d+'])]
```

`requirements` can be set on both the class and the method. For the same parameter, the method takes precedence.

The WordPress form `(?P<id>\d+)` works too, but `RestUrlGenerator` can fill in values only for the `{param}` form.

A method can have more than one `#[RestRoute]`.

### Classes with a single endpoint

If you set `methods` in `#[RestRoute]` on the class, `__invoke()` runs.

```php
use WPPack\Component\Rest\Attribute\Permission;
use WPPack\Component\Rest\Attribute\RestRoute;
use WPPack\Component\Rest\HttpMethod;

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

The same class can also have methods with other routes.

## Validating parameters

The method parameters are registered as request parameters. The name, the type, whether it is required and the default value come from the parameter definition.

| Item | Conversion |
|---|---|
| Name | Converted to snake_case (`$perPage` → `per_page`) |
| Type | `int` → `integer`, `float` → `number`, `bool` → `boolean`, `string` → `string`, `array` → `array`, anything else → `string` |
| Required | If there is no default value |
| Default value | The default value of the parameter (not registered if it is `null`) |

Add ranges and formats with `#[Param]`.

```php
use WPPack\Component\Rest\Attribute\Param;
use WPPack\Component\Rest\Attribute\RestRoute;
use WPPack\Component\Rest\HttpMethod;

#[RestRoute(methods: HttpMethod::GET)]
public function list(
    #[Param(minimum: 1, maximum: 100, description: 'Items per page')] int $perPage = 10,
    #[Param(enum: ['date', 'title'])] string $orderby = 'date',
): array {
    // ...
}
```

For all settings, see the [reference](reference.md#param).

### Validating with your own methods

`validate` is the name of a method that validates the value, and `sanitize` the name of a method that converts it. Both are public methods of the controller and receive the same arguments.

```php
#[RestRoute('/{sku}', methods: HttpMethod::GET)]
public function show(#[Param(validate: 'isValidSku', sanitize: 'normalizeSku')] string $sku): JsonResponse
{
    // ...
}

public function isValidSku(mixed $value, \WP_REST_Request $request, string $key): bool
{
    return is_string($value) && preg_match('/^[a-z0-9-]+$/i', $value) === 1;
}

public function normalizeSku(mixed $value, \WP_REST_Request $request, string $key): string
{
    return strtoupper((string) $value);
}
```

With `sanitize`, the standard validation and type conversion of WordPress do not run. Convert the type in the `sanitize` method, and do the validation you need in the `validate` method.

## Restricting access

These attributes decide who can access a route. They can be added to a class or a method.

| Attribute | Condition |
|---|---|
| `#[IsGranted('edit_posts')]` | Users with the permission ([Role component](../role/README.md)) |
| `#[IsGranted('edit_post', subject: 42)]` | Users with the permission for the given object |
| `#[Permission(callback: 'canDelete')]` | If the public method of the controller returns `true` |
| `#[Permission(public: true)]` | Everyone |

```php
use WPPack\Component\HttpFoundation\Response;
use WPPack\Component\Rest\Attribute\Permission;
use WPPack\Component\Rest\Attribute\RestRoute;
use WPPack\Component\Rest\HttpMethod;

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
```

`#[Permission]` on a method replaces the one on the class. For `#[IsGranted]`, those on the class and those on the method must all pass. If a route has both `#[Permission]` and `#[IsGranted]`, both must pass. `#[IsGranted]` is checked even together with `#[Permission(public: true)]`.

> [!WARNING]
> Everyone can access a route with neither `#[Permission]` nor `#[IsGranted]`.

## Receiving the request

To read headers or the body, add a parameter of the type `Request` of [HttpFoundation](../http-foundation/README.md).

```php
use WPPack\Component\HttpFoundation\JsonResponse;
use WPPack\Component\HttpFoundation\Request;

public function show(int $id, Request $request): JsonResponse
{
    $token = $request->headers->get('Authorization');
    $body = $request->getContent();
    // ...
}
```

Path parameters are also available with `$request->attributes->get('id')`. A parameter of the WordPress type `\WP_REST_Request` works too.

## Receiving the logged-in user

If `RestRegistry` has `Security` of the [Security component](../security/README.md), a parameter with `#[CurrentUser]` receives the logged-in user.

```php
use WPPack\Component\HttpFoundation\JsonResponse;
use WPPack\Component\Rest\Attribute\RestRoute;
use WPPack\Component\Rest\HttpMethod;
use WPPack\Component\Role\Attribute\IsGranted;
use WPPack\Component\Security\Attribute\CurrentUser;

#[RestRoute('/me', methods: HttpMethod::GET)]
#[IsGranted('read')]
public function me(#[CurrentUser] \WP_User $user): JsonResponse
{
    return $this->json(['id' => $user->ID, 'name' => $user->display_name]);
}
```

`getUser()`, `getUserId()`, `isGranted()` and `denyAccessUnlessGranted()` of `AbstractRestController` are available too.
