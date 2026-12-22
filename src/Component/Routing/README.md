# WPPack Routing

[![codecov](https://img.shields.io/codecov/c/github/wppack-io/wppack?component=routing)](https://codecov.io/github/wppack-io/wppack)

URL routing for WordPress.

## Installation

```bash
composer require wppack/routing
```

## Usage

```php
use WPPack\Component\HttpFoundation\Request;
use WPPack\Component\Routing\Attribute\Route;
use WPPack\Component\Routing\Response\TemplateResponse;
use WPPack\Component\Routing\RouteRegistry;

#[Route('/products/{product_slug}', name: 'product_detail')]
final class ShowProductController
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

Flush the rewrite rules after you change routes.

## Documentation

See [docs/components/routing/](../../../docs/components/routing/) for full documentation.

## License

MIT
