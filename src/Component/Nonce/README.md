# WPPack Nonce

[![codecov](https://img.shields.io/codecov/c/github/wppack-io/wppack?component=nonce)](https://codecov.io/github/wppack-io/wppack)

CSRF token management for WordPress. Object-oriented wrapper for the WordPress Nonce API.

## Installation

```bash
composer require wppack/nonce
```

## Usage

```php
use WPPack\Component\Nonce\NonceManager;

$nonce = new NonceManager();

// Create and verify nonces
$token = $nonce->create('my-action');
$valid = $nonce->verify($token, 'my-action');

// Generate hidden input
$field = $nonce->field('my-action');

// Generate nonce URL
$url = $nonce->url('https://example.com/action', 'my-action');
```

## Named Hook Attributes

Provided by `wppack/hook`:

```php
use WPPack\Component\Hook\Attribute\Nonce\Filter\NonceLifeFilter;

final class NonceLifetimeCustomizer
{
    #[NonceLifeFilter(priority: 10)]
    public function customizeLifetime(int $seconds): int
    {
        return HOUR_IN_SECONDS * 4;
    }
}
```

## Documentation

See [docs/components/nonce/](../../../docs/components/nonce/) for full documentation.

## License

MIT
