# WPPack DependencyInjection

[![codecov](https://img.shields.io/codecov/c/github/wppack-io/wppack?component=dependency_injection)](https://codecov.io/github/wppack-io/wppack)

PSR-11 compliant service container with autowiring and configuration management for WordPress.

## Installation

```bash
composer require wppack/dependency-injection
```

## ContainerValueResolver

`ContainerValueResolver` resolves method parameters by looking up their type in the PSR-11 container. Used with `ArgumentResolver` from the HttpFoundation component.

```php
use WPPack\Component\DependencyInjection\ValueResolver\ContainerValueResolver;
use WPPack\Component\HttpFoundation\ArgumentResolver;
use WPPack\Component\HttpFoundation\RequestValueResolver;

$argumentResolver = new ArgumentResolver([
    new RequestValueResolver($request),
    new ContainerValueResolver($container),
]);
```

## Documentation

See [docs/ja/components/dependency-injection/](../../../docs/ja/components/dependency-injection/) (Japanese) for full documentation.

## License

MIT
