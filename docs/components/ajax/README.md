# Ajax component

English | [日本語](../../ja/components/ajax/README.md)

**Package:** `wppack/ajax`
**Namespace:** `WPPack\Component\Ajax\`
**Category:** HTTP

A component that modernizes AJAX handling in WordPress. It replaces procedural callbacks with object-oriented, attribute-based handlers that are type-safe and have automatic security features.

> [!WARNING]
> WordPress Admin Ajax (`admin-ajax.php`) is a legacy mechanism. For new development, we recommend the [REST API](../rest/README.md) and [`@wordpress/api-fetch`](https://developer.wordpress.org/block-editor/reference-guides/packages/packages-api-fetch/). Use this component to maintain existing AJAX handlers, or for cases that the REST API does not cover well (e.g. integration with third-party plugins that depend on `admin-ajax.php`).

## Installation

```bash
composer require wppack/ajax
```

## Features

- **Attribute-based AJAX handler definition** — define handlers declaratively with `#[Ajax]`
- **Three kinds of access control** — switch between logged-in, logged-out, and all users with the `Access` enum
- **Automatic security features** — built-in nonce verification and permission checks
- **Type-safe responses** — a returned `JsonResponse` is sent with `wp_send_json_*`
- **Named Hook attributes** — for low-level WordPress AJAX hooks (provided by the Hook component)

## Basic concept

### Before (plain WordPress)

```php
// Supporting all users requires registering two actions manually
add_action('wp_ajax_my_search', 'handle_search_ajax');
add_action('wp_ajax_nopriv_my_search', 'handle_search_ajax');

function handle_search_ajax() {
    if (!wp_verify_nonce($_POST['nonce'], 'my_nonce')) {
        wp_die('Security check failed');
    }

    $query = sanitize_text_field($_POST['query']);
    $results = get_posts(['s' => $query, 'post_type' => 'product']);

    $data = [];
    foreach ($results as $post) {
        $data[] = [
            'id' => $post->ID,
            'title' => $post->post_title,
        ];
    }

    wp_send_json_success($data);
}
```

### After (WPPack)

```php
use WPPack\Component\Ajax\Attribute\Ajax;
use WPPack\Component\HttpFoundation\JsonResponse;
use WPPack\Component\HttpFoundation\Request;

class ProductController
{
    #[Ajax(action: 'my_search', checkReferer: 'my_nonce')]
    public function search(Request $request): JsonResponse
    {
        $query = sanitize_text_field($request->post->getString('query'));
        $results = get_posts(['s' => $query, 'post_type' => 'product']);

        return new JsonResponse(array_map(fn ($post) => [
            'id' => $post->ID,
            'title' => $post->post_title,
        ], $results));
    }
}
```

### Access control before/after

```php
// Before: logged-in users only
add_action('wp_ajax_update_product', 'handle_update');
// Guests are excluded by not registering wp_ajax_nopriv_

// Before: logged-out users only
add_action('wp_ajax_nopriv_get_preview', 'handle_preview');
// Logged-in users are excluded by not registering wp_ajax_

// Before: all users
add_action('wp_ajax_search', 'handle_search');
add_action('wp_ajax_nopriv_search', 'handle_search');
```

```php
use WPPack\Component\Ajax\Access;
use WPPack\Component\Ajax\Attribute\Ajax;

// After: specify explicitly with the Access enum
#[Ajax(action: 'update_product', access: Access::Authenticated)]
public function update(): JsonResponse { /* ... */ }

#[Ajax(action: 'get_preview', access: Access::Guest)]
public function preview(): JsonResponse { /* ... */ }

#[Ajax(action: 'search')]  // The default is Access::Public
public function search(): JsonResponse { /* ... */ }
```

## Core classes

### Access enum

An enum of three access levels. They correspond to how WordPress AJAX hooks are registered.

| Case | Description | Registered hooks |
|--------|------|----------------|
| `Access::Public` | All users (default) | `wp_ajax_{action}` + `wp_ajax_nopriv_{action}` |
| `Access::Authenticated` | Logged-in users only | `wp_ajax_{action}` only |
| `Access::Guest` | Logged-out users only | `wp_ajax_nopriv_{action}` only |

### Ajax attribute

A method-level attribute that defines an AJAX handler declaratively.

| Parameter | Type | Default | Description |
|-----------|------|-----------|------|
| `action` | `string` | (required) | WordPress AJAX action name |
| `access` | `Access` | `Access::Public` | Access level |
| `checkReferer` | `?string` | `null` | Nonce action name. When set, the request is verified with `check_ajax_referer()` |
| `priority` | `int` | `10` | Hook priority |

A method can have multiple `#[Ajax]` attributes.

> [!NOTE]
> For capability checks, use the `#[IsGranted('capability')]` attribute together with `#[Ajax]`. `#[IsGranted]` is provided by the [Role component](../role/). You can put it on a class or a method.

#### Basic example

```php
use WPPack\Component\Ajax\Attribute\Ajax;
use WPPack\Component\HttpFoundation\JsonResponse;

class ProductController
{
    // Accessible to all users
    #[Ajax(action: 'get_products')]
    public function getProducts(): JsonResponse
    {
        $products = get_posts(['post_type' => 'product']);

        return new JsonResponse($products);
    }
}
```

#### Handler with authentication

```php
#[Ajax(action: 'update_product', access: Access::Authenticated)]
public function updateProduct(): JsonResponse
{
    $result = wp_update_post([
        'ID' => (int) $_POST['product_id'],
        'post_title' => sanitize_text_field($_POST['title']),
    ]);

    return $result ? new JsonResponse(['success' => true]) : new JsonResponse(['error' => 'Update failed.'], 400);
}
```

#### Handler with nonce + capability

```php
use WPPack\Component\Role\Attribute\IsGranted;

#[Ajax(
    action: 'delete_product',
    access: Access::Authenticated,
    checkReferer: 'delete_product_nonce',
)]
#[IsGranted('delete_posts')]
public function deleteProduct(): JsonResponse
{
    // AjaxHandlerRegistry verifies the nonce and permissions automatically
    wp_delete_post((int) $_POST['product_id']);

    return new JsonResponse(['success' => true]);
}
```

#### Guest-only handler

```php
#[Ajax(action: 'get_preview', access: Access::Guest)]
public function getPreview(): JsonResponse
{
    return new JsonResponse(['message' => 'Preview for guests']);
}
```

### JsonResponse

When a handler returns an `HttpFoundation\JsonResponse`, `AjaxHandlerRegistry` calls `wp_send_json_success()` or `wp_send_json_error()` depending on the status code.

```php
use WPPack\Component\HttpFoundation\JsonResponse;

// Success response (statusCode < 400)
$response = new JsonResponse(['key' => 'value']);                // 200 → wp_send_json_success
$response = new JsonResponse(['created' => true], 201);         // 201 → wp_send_json_success

// Error response (statusCode >= 400)
$response = new JsonResponse(['error' => 'Something went wrong'], 400);  // → wp_send_json_error
$response = new JsonResponse(['error' => 'Not found'], 404);            // → wp_send_json_error
```

| Status code | WordPress function | Result |
|----------------|---------------|------|
| < 400 | `wp_send_json_success()` | Success |
| >= 400 | `wp_send_json_error()` | Error |

The `headers` of the `JsonResponse` are not sent.

### Error responses with HttpException

When a handler throws an `HttpException` of HttpFoundation, it is converted to `wp_send_json_error()`. `data` contains the exception message. If the status code is 500 or higher, the message is replaced with `An internal error occurred.`. Exceptions other than `HttpException` are not converted.

```php
use WPPack\Component\HttpFoundation\Exception\NotFoundException;

throw new NotFoundException('Product not found.');
// → 404 {"success": false, "data": "Product not found."}
```

### AbstractAjaxController

A class that extends `AbstractAjaxController` can use the Security methods and the `json()` response helper. It follows the same pattern as `AbstractController` in Routing and `AbstractRestController` in Rest.

```php
use WPPack\Component\Ajax\AbstractAjaxController;
use WPPack\Component\Ajax\Attribute\Ajax;
use WPPack\Component\Ajax\Access;
use WPPack\Component\HttpFoundation\Exception\ForbiddenException;
use WPPack\Component\HttpFoundation\JsonResponse;

class ProductController extends AbstractAjaxController
{
    #[Ajax(action: 'delete_product', access: Access::Authenticated)]
    public function delete(): JsonResponse
    {
        if (!$this->isGranted('delete_posts')) {
            throw new ForbiddenException();
        }

        wp_delete_post((int) $_POST['product_id']);

        return $this->json(['deleted' => true]);
    }

    #[Ajax(action: 'get_product', access: Access::Authenticated)]
    public function get(): JsonResponse
    {
        $user = $this->getUser();

        return $this->json([
            'user' => $user?->display_name,
            'can_edit' => $this->isGranted('edit_posts'),
        ]);
    }
}
```

#### Available methods

| Method | Description |
|---------|------|
| `getUser(): ?\WP_User` | Get the current authenticated user |
| `getUserId(): int` | Get the ID of the current user (`0` if not logged in) |
| `isGranted(string, mixed): bool` | Authorization check |
| `denyAccessUnlessGranted(string, mixed, string): void` | Throws `AccessDeniedException` if not authorized |
| `json(mixed, int, array): JsonResponse` | Create a JSON response |

> [!WARNING]
> Extending `AbstractAjaxController` requires the `wppack/security` package, even if you only use `json()`. `getUser()`, `isGranted()`, and `denyAccessUnlessGranted()` throw a `LogicException` when Security is not set.

> [!NOTE]
> The `AccessDeniedException` thrown by `denyAccessUnlessGranted()` is not an `HttpException`, so it is not converted to a JSON error response. To return a 403, use `#[IsGranted]`, or throw `ForbiddenException` as in the example above.

#### Choosing between `#[IsGranted]` and `AbstractAjaxController`

`#[IsGranted('capability')]` is a declarative permission check that runs automatically before the handler. Use `isGranted()` / `denyAccessUnlessGranted()` of `AbstractAjaxController` for advanced authorization with custom voters of the Security component. For simple capability checks, `#[IsGranted]` is the better fit. If you pass `Security` to `AjaxHandlerRegistry`, `#[IsGranted]` uses the voters too.

### AjaxHandlerRegistry

The service class that reads `#[Ajax]` attributes and registers the handlers on WordPress hooks.

#### What register() does

1. Scan the methods with `ReflectionClass`
2. Find the `#[Ajax]` attributes
3. Register hooks according to `Access`:
   - `Public` → `add_action('wp_ajax_{action}', ...)` + `add_action('wp_ajax_nopriv_{action}', ...)`
   - `Authenticated` → `add_action('wp_ajax_{action}', ...)` only
   - `Guest` → `add_action('wp_ajax_nopriv_{action}', ...)` only
4. When the callback runs:
   - `checkReferer` is set → verify with `check_ajax_referer()`
   - `#[IsGranted]` is set → verify with `IsGrantedChecker::check()` (403 error on failure)
   - Call the method
   - If the return value is a `JsonResponse`, send it with `wp_send_json_success()` / `wp_send_json_error()`

```php
use WPPack\Component\Ajax\AjaxHandlerRegistry;

$registry = new AjaxHandlerRegistry();
$registry->register(new ProductController());
$registry->register(new UserController());
```

#### DI container integration

```php
use WPPack\Component\Ajax\AjaxHandlerRegistry;
use WPPack\Component\DependencyInjection\ContainerBuilder;
use WPPack\Component\DependencyInjection\Reference;
use WPPack\Component\DependencyInjection\ServiceProviderInterface;
use WPPack\Component\HttpFoundation\Request;

// Register in a service provider
final class AjaxServiceProvider implements ServiceProviderInterface
{
    public function register(ContainerBuilder $builder): void
    {
        $builder->register(AjaxHandlerRegistry::class)
            ->addArgument(new Reference(Request::class));
        $builder->register(ProductController::class);
    }
}

// Register the handlers on the init hook
add_action('init', function () use ($container) {
    $registry = $container->get(AjaxHandlerRegistry::class);
    $registry->register($container->get(ProductController::class));
});
```

#### Passing a Request to the constructor

When you pass a `Request` to the `AjaxHandlerRegistry` constructor, that instance is injected into handler methods. If you omit it, `Request::createFromGlobals()` is used automatically.

```php
use WPPack\Component\Ajax\AjaxHandlerRegistry;
use WPPack\Component\HttpFoundation\Request;

$registry = new AjaxHandlerRegistry(Request::createFromGlobals());
```

#### Passing Security to the constructor

When you pass `Security`, it is set automatically on handlers that extend `AbstractAjaxController`. `getUser()`, `isGranted()`, and `denyAccessUnlessGranted()` become available.

```php
use WPPack\Component\Ajax\AjaxHandlerRegistry;
use WPPack\Component\Security\Security;

$registry = new AjaxHandlerRegistry(security: $security);
$registry->register(new ProductController()); // Security is set automatically if the class extends AbstractAjaxController
```

### Request injection

Type-hint a handler method parameter as `Request`, and the request object is injected automatically.

```php
use WPPack\Component\Ajax\Attribute\Ajax;
use WPPack\Component\HttpFoundation\JsonResponse;
use WPPack\Component\HttpFoundation\Request;

class ProductController
{
    #[Ajax(action: 'search_products')]
    public function search(Request $request): JsonResponse
    {
        $query = $request->post->getString('query');
        $results = get_posts(['s' => $query, 'post_type' => 'product']);

        return new JsonResponse($results);
    }
}
```

### CurrentUser injection

Put the `#[CurrentUser]` attribute on a `\WP_User` parameter to inject the logged-in user. This requires the `wppack/security` package.

```php
use WPPack\Component\Ajax\Attribute\Ajax;
use WPPack\Component\Ajax\Access;
use WPPack\Component\HttpFoundation\JsonResponse;
use WPPack\Component\HttpFoundation\Request;
use WPPack\Component\Security\Attribute\CurrentUser;

class ProfileController
{
    #[Ajax(action: 'get_profile', access: Access::Authenticated)]
    public function getProfile(#[CurrentUser] \WP_User $user): JsonResponse
    {
        return new JsonResponse([
            'name' => $user->display_name,
            'email' => $user->user_email,
        ]);
    }

    #[Ajax(action: 'update_profile', access: Access::Authenticated)]
    public function updateProfile(Request $request, #[CurrentUser] \WP_User $user): JsonResponse
    {
        wp_update_user([
            'ID' => $user->ID,
            'display_name' => $request->post->getString('name'),
        ]);

        return new JsonResponse(['success' => true]);
    }
}
```

`Request` and `#[CurrentUser]` are injected correctly regardless of parameter order.

## Security

### checkReferer — nonce verification

`checkReferer` is the **nonce action name** (a string) passed to WordPress's `check_ajax_referer($action)`.

WordPress nonces are created and verified with an "action name" as the key. When you set a string in `checkReferer`, `check_ajax_referer()` is called automatically before the handler runs and verifies the nonce token in the request (the `_ajax_nonce` or `_wpnonce` parameter). With `null` (the default), verification is skipped.

The nonce action name does not have to match the AJAX action name. You can choose it freely, and multiple handlers can share the same nonce action name.

```php
// PHP side — create the nonce (output in a template)
wp_create_nonce('delete_product_nonce')  // → "a1b2c3d4e5"

// PHP side — handler definition
#[Ajax(action: 'delete_product', checkReferer: 'delete_product_nonce')]
public function delete(): JsonResponse { /* ... */ }
// → AjaxHandlerRegistry runs check_ajax_referer('delete_product_nonce') automatically
```

```javascript
// JavaScript side — include the nonce in the request
jQuery.post(ajaxurl, {
    action: 'delete_product',
    _ajax_nonce: '<?= wp_create_nonce("delete_product_nonce") ?>',
    product_id: 123,
});
```

Combining a nonce with a permission check:

```php
#[Ajax(
    action: 'publish_post',
    access: Access::Authenticated,
    checkReferer: 'publish_post_nonce',
)]
#[IsGranted('publish_posts')]
public function publish(): JsonResponse { /* ... */ }
```

### Recommended patterns

| Use case | access | `#[IsGranted]` | checkReferer |
|-------------|--------|-----------|-------------|
| Public search | `Public` | - | - |
| Reading data of logged-in users | `Authenticated` | - | - |
| Changing data | `Authenticated` | `edit_posts` | Recommended |
| Deleting data | `Authenticated` | `delete_posts` | Required |
| Administrator-only operations | `Authenticated` | `manage_options` | Required |

## Using from JavaScript

```javascript
// With jQuery
jQuery.post(ajaxurl, {
    action: 'search_products',
    _ajax_nonce: wppackAjax.nonce,
    query: 'laptop',
}, function (response) {
    if (response.success) {
        console.log(response.data);
    }
});

// With the Fetch API
const formData = new FormData();
formData.append('action', 'search_products');
formData.append('_ajax_nonce', wppackAjax.nonce);
formData.append('query', 'laptop');

const response = await fetch(ajaxurl, {
    method: 'POST',
    body: formData,
});
const result = await response.json();
```

## Named Hook attributes

→ See the [Hook component documentation](../hook/ajax.md).

## Class reference

| Class | Description |
|-------|------|
| `AbstractAjaxController` | Base class that provides the Security methods and the `json()` helper |
| `Access` | Enum of three access levels (Public / Authenticated / Guest) |
| `Attribute\Ajax` | Method-level AJAX handler attribute |
| `AjaxHandlerRegistry` | Service that scans attributes and registers hooks |

## When to use this component

**Good fit:**
- Dynamic admin interfaces with real-time updates
- Front-end search and filtering
- Form submission without a page reload
- Live content loading and infinite scroll
- Interactive dashboards

**Consider alternatives for:**
- Full REST API endpoints (use the REST component)
- Server-side form handling
- Simple page navigation

## Placement in plugins and themes

When you create AJAX handlers in a plugin or theme, we recommend the following directory structure.

```
src/
└── Ajax/
    └── Handler/
        ├── SearchHandler.php
        ├── FilterHandler.php
        └── FormHandler.php
```

> For details, see the [plugin development guide](../../guides/plugin-development.md) and the [theme development guide](../../guides/theme-development.md).

## Dependencies

### Required
- **HttpFoundation component** — `Request` / `JsonResponse` / HTTP exceptions
- **Role component** — `#[IsGranted]`

### Recommended
- **Security component** — `AbstractAjaxController` and `#[CurrentUser]`
- **Cache component** — response caching
- **Logger component** — request logging
