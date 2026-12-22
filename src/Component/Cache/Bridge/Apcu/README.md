# WPPack APCu Cache

[![codecov](https://img.shields.io/codecov/c/github/wppack-io/wppack?component=apcu_cache)](https://codecov.io/github/wppack-io/wppack)

APCu cache adapter for the WPPack Cache component.

## Installation

```bash
composer require wppack/apcu-cache
```

## Requirements

- PHP 8.2+
- `ext-apcu`
- `wppack/cache` ^1.0
- APCu enabled in php.ini (`apc.enabled=1`)

## DSN Format

```php
'apcu://'
```

## Configuration (wp-config.php)

```php
define('CACHE_DSN', 'apcu://');
define('WPPACK_CACHE_PREFIX', 'wp:');
```

## CLI Usage

APCu requires `apc.enable_cli=1` in php.ini for CLI scripts (e.g., WP-CLI).

```ini
; php.ini
apc.enable_cli=1
```

## Limitations

- **Local only**: APCu uses the shared memory of the PHP processes on one server. The cache is not shared across servers.
- **CLI mode**: Each CLI process has its own cache store, separate from web requests.
- **No persistence**: Cache is lost on PHP restart.

## Documentation

See [docs/components/cache/apcu-cache.md](../../../../../docs/components/cache/apcu-cache.md) for full documentation.
