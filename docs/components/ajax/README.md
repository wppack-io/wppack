# Ajax

English | [日本語](../../ja/components/ajax/README.md)

Creates handlers for WordPress Admin Ajax (`admin-ajax.php`) as methods with attributes. The nonce verification, the permission check and the sending of the response follow from the attributes and the return value.

> [!WARNING]
> Admin Ajax is a legacy mechanism. For new development, we recommend the [REST API](../rest/README.md) and [`@wordpress/api-fetch`](https://developer.wordpress.org/block-editor/reference-guides/packages/packages-api-fetch/). Use this component to maintain existing Ajax handlers, or for cases that the REST API does not cover well, such as integration with third-party plugins that depend on `admin-ajax.php`.

## Where to start

| Goal | Page |
|---|---|
| Create a handler and call it from JavaScript | [Create the first handler](#create-the-first-handler) on this page |
| Allow only logged-in users, check the nonce and permissions | [Restricting access](#restricting-access) on this page |
| Receive the request or the logged-in user | [Receiving arguments](#receiving-arguments) on this page |
| Return a success or error response | [Returning responses](#returning-responses) on this page |
| Register in a DI container | [Registering in a DI container](#registering-in-a-di-container) on this page |
| Register Ajax-related hooks with attributes | [Ajax in Hook](../hook/ajax.md) |
| Look up the processing order, classes and methods | [Reference](reference.md) |

## Installation

```bash
composer require wppack/ajax
```

## Create the first handler

### 1. Define the handler

Add `#[Ajax]` to a public method and return a `JsonResponse`.

```php
use WPPack\Component\Ajax\Attribute\Ajax;
use WPPack\Component\HttpFoundation\JsonResponse;
use WPPack\Component\HttpFoundation\Request;

class ProductController
{
    #[Ajax(action: 'search_products', checkReferer: 'search_products_nonce')]
    public function search(Request $request): JsonResponse
    {
        $query = sanitize_text_field($request->post->getString('query'));
        $products = get_posts(['s' => $query, 'post_type' => 'product']);

        return new JsonResponse(array_map(static fn(\WP_Post $post): array => [
            'id' => $post->ID,
            'title' => $post->post_title,
        ], $products));
    }
}
```

### 2. Register it

```php
use WPPack\Component\Ajax\AjaxHandlerRegistry;

add_action('init', static function (): void {
    $registry = new AjaxHandlerRegistry();
    $registry->register(new ProductController());
});
```

### 3. Call it from JavaScript

This example assumes that `wppackAjax.nonce` holds the value created with `wp_create_nonce('search_products_nonce')`.

```javascript
const formData = new FormData();
formData.append('action', 'search_products');
formData.append('_ajax_nonce', wppackAjax.nonce);
formData.append('query', 'laptop');

const response = await fetch(ajaxurl, {
    method: 'POST',
    body: formData,
});
const result = await response.json();

if (result.success) {
    console.log(result.data);
}
```

With jQuery:

```javascript
jQuery.post(ajaxurl, {
    action: 'search_products',
    _ajax_nonce: wppackAjax.nonce,
    query: 'laptop',
}, function (response) {
    if (response.success) {
        console.log(response.data);
    }
});
```

## Restricting access

`#[Ajax]` and `#[IsGranted]` provide three checks.

| Check | How to specify |
|---|---|
| Whether the user is logged in | `access` of `#[Ajax]` |
| Whether the nonce is valid | `checkReferer` of `#[Ajax]` |
| Whether the user has the permission | `#[IsGranted]` |

```php
use WPPack\Component\Ajax\Access;
use WPPack\Component\Ajax\Attribute\Ajax;
use WPPack\Component\HttpFoundation\JsonResponse;
use WPPack\Component\HttpFoundation\Request;
use WPPack\Component\Role\Attribute\IsGranted;

class ProductController
{
    #[Ajax(
        action: 'delete_product',
        access: Access::Authenticated,
        checkReferer: 'delete_product_nonce',
    )]
    #[IsGranted('delete_posts')]
    public function delete(Request $request): JsonResponse
    {
        wp_delete_post($request->post->getInt('product_id'));

        return new JsonResponse(['deleted' => true]);
    }
}
```

### Login state

| `access` | Users |
|---|---|
| `Access::Public` | All users (default) |
| `Access::Authenticated` | Logged-in users only |
| `Access::Guest` | Logged-out users only |

### nonce

`checkReferer` is the action name of the nonce. Before the handler runs, `check_ajax_referer()` is called to verify the `_ajax_nonce` or `_wpnonce` parameter of the request. If it is not set, nothing is verified.

The action name of the nonce does not have to match the Ajax action name, and several handlers can share one name.

### Permissions

`#[IsGranted]` is an attribute of the [Role component](../role/README.md). It can be added to a class or a method. The permission is checked before the handler runs, and a 403 error is returned without it.

### Recommended combinations

| Use case | `access` | `#[IsGranted]` | `checkReferer` |
|---|---|---|---|
| Public search | `Public` | - | - |
| Reading data of logged-in users | `Authenticated` | - | - |
| Changing data | `Authenticated` | `edit_posts` | Recommended |
| Deleting data | `Authenticated` | `delete_posts` | Required |
| Administrator-only operations | `Authenticated` | `manage_options` | Required |

## Receiving arguments

A handler method can receive the following arguments, in any order.

| Argument | Value |
|---|---|
| Parameter of the type `Request` | The current request ([HttpFoundation](../http-foundation/README.md)) |
| Parameter of the type `\WP_User` with `#[CurrentUser]` | The current user |

```php
use WPPack\Component\Ajax\Access;
use WPPack\Component\Ajax\Attribute\Ajax;
use WPPack\Component\HttpFoundation\JsonResponse;
use WPPack\Component\HttpFoundation\Request;
use WPPack\Component\Security\Attribute\CurrentUser;

class ProfileController
{
    #[Ajax(action: 'update_profile', access: Access::Authenticated, checkReferer: 'update_profile_nonce')]
    public function update(Request $request, #[CurrentUser] \WP_User $user): JsonResponse
    {
        wp_update_user([
            'ID' => $user->ID,
            'display_name' => $request->post->getString('name'),
        ]);

        return new JsonResponse(['updated' => true]);
    }
}
```

## Returning responses

A returned `JsonResponse` is sent with one of these functions, depending on the status code. The `headers` of the `JsonResponse` are not sent.

| Status code | Function |
|---|---|
| Below 400 | `wp_send_json_success()` |
| 400 or higher | `wp_send_json_error()` |

```php
return new JsonResponse(['key' => 'value']);             // 200, {"success": true, "data": {"key": "value"}}
return new JsonResponse(['error' => 'Not found'], 404);  // 404, {"success": false, "data": {"error": "Not found"}}
```

### Returning errors with exceptions

An [HTTP exception of HttpFoundation](../http-foundation/responses.md#http-exceptions) thrown in a handler is sent with `wp_send_json_error()`.

```php
use WPPack\Component\HttpFoundation\Exception\NotFoundException;

throw new NotFoundException('Product not found.');
// 404, {"success": false, "data": "Product not found."}
```

If the status code is 500 or higher, the message is replaced with `An internal error occurred.`. Exceptions other than HTTP exceptions and `AccessDeniedException` are not converted.

## Checking permissions in a handler

A class that extends `AbstractAjaxController` can use methods such as `isGranted()`, `denyAccessUnlessGranted()` and `getUser()`. Use them for checks that `#[IsGranted]` alone cannot express, such as authorization with the voters of the [Security component](../security/README.md).

```php
use WPPack\Component\Ajax\AbstractAjaxController;
use WPPack\Component\Ajax\Access;
use WPPack\Component\Ajax\Attribute\Ajax;
use WPPack\Component\HttpFoundation\JsonResponse;
use WPPack\Component\HttpFoundation\Request;

class ProductController extends AbstractAjaxController
{
    #[Ajax(action: 'delete_product', access: Access::Authenticated, checkReferer: 'delete_product_nonce')]
    public function delete(Request $request): JsonResponse
    {
        $productId = $request->post->getInt('product_id');
        $this->denyAccessUnlessGranted('delete_post', $productId);

        wp_delete_post($productId);

        return $this->json(['deleted' => true]);
    }
}
```

`denyAccessUnlessGranted()` throws an `AccessDeniedException` without the permission. It is sent as a 403 error.

To use these methods, pass `Security` to `AjaxHandlerRegistry`. `#[IsGranted]` then uses the voters too.

```php
use WPPack\Component\Ajax\AjaxHandlerRegistry;

$registry = new AjaxHandlerRegistry(security: $security);
$registry->register(new ProductController());
```

> [!WARNING]
> Without `Security`, `getUser()`, `isGranted()` and `denyAccessUnlessGranted()` throw a `LogicException`.

## Registering in a DI container

```php
use WPPack\Component\Ajax\AjaxHandlerRegistry;
use WPPack\Component\DependencyInjection\ContainerBuilder;
use WPPack\Component\DependencyInjection\Reference;
use WPPack\Component\DependencyInjection\ServiceProviderInterface;
use WPPack\Component\HttpFoundation\Request;

final class AjaxServiceProvider implements ServiceProviderInterface
{
    public function register(ContainerBuilder $builder): void
    {
        $builder->register(AjaxHandlerRegistry::class)
            ->addArgument(new Reference(Request::class));
        $builder->register(ProductController::class);
    }
}
```

The [Kernel component](../kernel/README.md) registers `Request` in the container. Register the handlers after the container is compiled.

```php
$registry = $container->get(AjaxHandlerRegistry::class);
$registry->register($container->get(ProductController::class));
```

In a plugin or theme, we recommend placing the handler classes in `src/Ajax/Handler/`. For details, see the [plugin development guide](../../guides/plugin-development.md) and the [theme development guide](../../guides/theme-development.md).
