# WPPack Rest

[![codecov](https://img.shields.io/codecov/c/github/wppack-io/wppack?component=rest)](https://codecov.io/github/wppack-io/wppack)

REST API framework for WordPress.

## Installation

```bash
composer require wppack/rest
```

## Usage

### Controller

```php
use WPPack\Component\HttpFoundation\JsonResponse;
use WPPack\Component\HttpFoundation\Request;
use WPPack\Component\Rest\Attribute\Permission;
use WPPack\Component\Rest\Attribute\RestRoute;
use WPPack\Component\Rest\HttpMethod;
use WPPack\Component\Rest\RestRegistry;

#[RestRoute('/products', namespace: 'my-plugin/v1')]
#[Permission(public: true)]
final class ProductController
{
    #[RestRoute('/{id}', methods: HttpMethod::GET, name: 'product_show', requirements: ['id' => '\d+'])]
    public function show(int $id): JsonResponse
    {
        return new JsonResponse(['id' => $id, 'title' => get_the_title($id)]);
    }
}

$registry = new RestRegistry(Request::createFromGlobals());
$registry->register(new ProductController());
```

### RestUrlGenerator

```php
use WPPack\Component\Rest\RestUrlGenerator;

$restUrl = new RestUrlGenerator($registry);

$restUrl->url('wppack/v1/products');  // rest_url()
$restUrl->prefix();                   // rest_get_url_prefix()

// Named route URL generation
$restUrl->generate('product_show', ['id' => 42]);
// => https://example.com/wp-json/my-plugin/v1/products/42
```

## Documentation

See [docs/components/rest/](../../../docs/components/rest/) for full documentation.

## License

MIT
