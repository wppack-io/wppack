# Rest

English | [日本語](../../ja/components/rest/README.md)

Creates WordPress REST API endpoints as controller classes. `#[RestRoute]` sets the routes. The types and default values of the request parameters are registered with WordPress from the definition of the method parameters.

## Where to start

| Goal | Page |
|---|---|
| Learn the basic usage | [Create the first endpoint](#create-the-first-endpoint) on this page |
| Set routes and HTTP methods | [Controllers](controllers.md#defining-routes) |
| Validate parameters | [Controllers](controllers.md#validating-parameters) |
| Restrict access | [Controllers](controllers.md#restricting-access) |
| Return JSON, CSV, files and errors | [Responses and errors](responses.md) |
| Register controllers automatically | [Registering in a DI container](#registering-in-a-di-container) on this page |
| Generate the URLs of endpoints | [Generating URLs](#generating-urls) on this page |
| Register REST API-related hooks with attributes | [Rest in Hook](../hook/rest.md) |
| Look up parameters and methods | [Reference](reference.md) |

## Installation

```bash
composer require wppack/rest
```

## Create the first endpoint

### 1. Define the controller

`#[RestRoute]` on the class sets the common path and the namespace. `#[RestRoute]` on the methods sets the rest of the path and the HTTP method.

```php
use WPPack\Component\HttpFoundation\Exception\NotFoundException;
use WPPack\Component\HttpFoundation\JsonResponse;
use WPPack\Component\Rest\AbstractRestController;
use WPPack\Component\Rest\Attribute\Param;
use WPPack\Component\Rest\Attribute\Permission;
use WPPack\Component\Rest\Attribute\RestRoute;
use WPPack\Component\Rest\HttpMethod;
use WPPack\Component\Role\Attribute\IsGranted;

#[RestRoute('/products', namespace: 'my-plugin/v1')]
#[Permission(public: true)]
class ProductController extends AbstractRestController
{
    // GET /wp-json/my-plugin/v1/products?per_page=10&page=1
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

    // GET /wp-json/my-plugin/v1/products/42
    #[RestRoute('/{id}', methods: HttpMethod::GET, name: 'product_show', requirements: ['id' => '\d+'])]
    public function show(int $id): JsonResponse
    {
        $product = get_post($id);

        if ($product === null || $product->post_type !== 'product') {
            throw new NotFoundException('Product not found.');
        }

        return $this->json(['id' => $product->ID, 'title' => $product->post_title]);
    }

    // POST /wp-json/my-plugin/v1/products
    #[RestRoute(methods: HttpMethod::POST)]
    #[IsGranted('edit_posts')]
    public function create(#[Param(minLength: 3)] string $title): JsonResponse
    {
        $id = wp_insert_post(['post_title' => $title, 'post_type' => 'product']);

        return $this->created(['id' => $id]);
    }
}
```

`AbstractRestController` provides helper methods such as `json()` and `created()`. Extending it is optional.

### 2. Register it

Register it before the `rest_api_init` hook.

```php
use WPPack\Component\HttpFoundation\Request;
use WPPack\Component\Rest\RestRegistry;

add_action('init', static function (): void {
    $registry = new RestRegistry(Request::createFromGlobals());
    $registry->register(new ProductController());
});
```

## Registering in a DI container

`RestServiceProvider` registers `RestRegistry` and `RestUrlGenerator`. With `RegisterRestControllersPass`, the services whose class has `#[RestRoute]`, and the services with the `rest.controller` tag, are passed to `RestRegistry` automatically.

```php
use WPPack\Component\Rest\DependencyInjection\RegisterRestControllersPass;
use WPPack\Component\Rest\DependencyInjection\RestServiceProvider;
use WPPack\Component\Rest\RestRegistry;

$builder->addServiceProvider(new RestServiceProvider());
$builder->addCompilerPass(new RegisterRestControllersPass());
$builder->register(ProductController::class);

$container = $builder->compile();

// Getting RestRegistry registers the controllers
$container->get(RestRegistry::class);
```

The `Request` service of the container is used. The [Kernel component](../kernel/README.md) registers it.

If `Security` of the [Security component](../security/README.md) is registered in the container, `Security` and `IsGrantedChecker` are passed too. Add `RestServiceProvider` after `Security` is registered.

In a plugin or theme, we recommend placing the controllers in `src/Rest/Controller/`. For details, see the [plugin development guide](../../guides/plugin-development.md) and the [theme development guide](../../guides/theme-development.md).

## Generating URLs

`RestUrlGenerator` generates URLs from a route name and parameters, for example to pass them to JavaScript.

```php
use WPPack\Component\Rest\RestUrlGenerator;

$restUrl = new RestUrlGenerator($registry);

$restUrl->generate('product_show', ['id' => 42]);
// https://example.com/wp-json/my-plugin/v1/products/42

// Without a route name
$restUrl->url('my-plugin/v1/products');
// https://example.com/wp-json/my-plugin/v1/products

$restUrl->prefix();
// wp-json
```

A `RouteNotFoundException` is thrown if the route does not exist, and a `MissingParametersException` if parameters are missing.
