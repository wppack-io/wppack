# wppack/env

[![codecov](https://img.shields.io/codecov/c/github/wppack-io/wppack?component=env)](https://codecov.io/github/wppack-io/wppack)

Reader for constants and environment variables. A setting comes from the
constant of its name, or else from the environment variable of that name.

## Install

```bash
composer require wppack/env
```

## Usage

```php
use WPPack\Component\Env\Env;

$dsn = Env::string('CACHE_DSN');                        // ?string
$ttl = Env::int('WPPACK_CACHE_MAX_TTL');                // ?int
$enabled = Env::bool('WPPACK_CACHE_ENABLED') ?? true;
$options = Env::json('WPPACK_CACHE_OPTIONS') ?? [];
```

## Documentation

See [`docs/components/env.md`](../../../docs/components/env.md).

## License

MIT — see [LICENSE](LICENSE).
