# Routing

English | [日本語](../../ja/components/routing/README.md)

Assigns controllers to URLs of your own. A path such as `/products/{product_slug}` in `#[Route]` registers a WordPress rewrite rule, and the template, JSON or redirect that the controller returns is sent.

```mermaid
flowchart LR
    url["URL"] --> rule["Rewrite rule"] --> controller["Controller"]
    controller --> template["Theme template"]
    controller --> response["JSON, redirect, file, ..."]
    controller -->|"null"| wp["Normal WordPress processing"]
```

## Where to start

| Goal | Page |
|---|---|
| Learn the basic usage | [Create the first route](#create-the-first-route) on this page |
| Set path parameters, HTTP methods and the trailing slash | [Defining routes](routes.md) |
| Generate URLs from route names | [Defining routes](routes.md#generating-urls) |
| Receive the request or the logged-in user, check permissions | [Controllers](controllers.md) |
| Use a template engine such as Twig | [Controllers](controllers.md#using-a-template-engine) |
| Return templates, JSON, redirects and files | [Responses and errors](responses.md) |
| Show error pages such as 404 and 403 | [Responses and errors](responses.md#errors) |
| Create REST API endpoints | [Rest](../rest/README.md) |
| Register routing-related hooks with attributes | [Routing in Hook](../hook/routing.md) |
| Look up parameters and methods | [Reference](reference.md) |

## Installation

```bash
composer require wppack/routing
```

## Create the first route

This example shows a theme template at `/products/foo`.

### 1. Define the controller

```php
use WPPack\Component\Routing\Attribute\Route;
use WPPack\Component\Routing\Response\TemplateResponse;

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
```

The value of `{product_slug}` is passed to the parameter with the matching name, `$productSlug`.

### 2. Create the template

The template reads the values from the controller with `get_query_var()`.

```php
<?php
// templates/single-product.php
$slug = get_query_var('product_slug');
get_header();
?>
<h1><?= esc_html($slug) ?></h1>
<?php get_footer(); ?>
```

### 3. Register the route

Register the route in the main file of the plugin.

```php
use WPPack\Component\HttpFoundation\Request;
use WPPack\Component\Routing\RouteRegistry;

$registry = new RouteRegistry(Request::createFromGlobals());
$registry->register(new ShowProductController());

// Regenerate the rewrite rules when the plugin is activated
register_activation_hook(__FILE__, static fn() => $registry->flush());
```

Pass a `Request` to `RouteRegistry`. It is used for passing the parameters, for the HTTP method restriction and for trailing slash redirects.

WordPress stores the rewrite rules, so they must be regenerated after you add or change a route. `flush()` calls `flush_rewrite_rules()`. Do not call it on every request.

## Defining several routes in one class

Add `#[Route]` to the methods.

```php
use WPPack\Component\HttpFoundation\Exception\NotFoundException;
use WPPack\Component\Routing\Attribute\Route;
use WPPack\Component\Routing\Response\TemplateResponse;

class ProductController
{
    public function __construct(
        private readonly ProductRepository $repository,
    ) {}

    #[Route('/products', name: 'product_list')]
    public function list(): TemplateResponse
    {
        return new TemplateResponse(
            get_template_directory() . '/templates/product-list.php',
            ['products' => $this->repository->findAll()],
        );
    }

    #[Route('/products/{product_slug}', name: 'product_detail')]
    public function show(string $productSlug): TemplateResponse
    {
        $product = $this->repository->findBySlug($productSlug);

        if ($product === null) {
            throw new NotFoundException('Product not found.'); // Shows the 404 page
        }

        return new TemplateResponse(
            get_template_directory() . '/templates/single-product.php',
            ['product' => $product],
        );
    }
}
```

## Registering in a DI container

```php
use WPPack\Component\DependencyInjection\ContainerBuilder;
use WPPack\Component\DependencyInjection\Reference;
use WPPack\Component\DependencyInjection\ServiceProviderInterface;
use WPPack\Component\HttpFoundation\Request;
use WPPack\Component\Routing\Generator\UrlGenerator;
use WPPack\Component\Routing\Generator\UrlGeneratorInterface;
use WPPack\Component\Routing\RouteRegistry;

final class RoutingServiceProvider implements ServiceProviderInterface
{
    public function register(ContainerBuilder $builder): void
    {
        $builder->register(RouteRegistry::class)
            ->addArgument(new Reference(Request::class));
        $builder->register(UrlGenerator::class)
            ->addArgument(new Reference(RouteRegistry::class));
        $builder->setAlias(UrlGeneratorInterface::class, UrlGenerator::class);

        $builder->register(ProductController::class)->autowire();
    }
}
```

The [Kernel component](../kernel/README.md) registers `Request` in the container. Register the controllers after the container is compiled.

```php
$registry = $container->get(RouteRegistry::class);
$registry->register($container->get(ProductController::class));
```

In a plugin or theme, we recommend placing the controllers in `src/Routing/Controller/`, separate from the REST API controllers (`src/Rest/Controller/`). For details, see the [plugin development guide](../../guides/plugin-development.md) and the [theme development guide](../../guides/theme-development.md).
