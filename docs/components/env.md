# Env component

English | [日本語](../ja/components/env.md)

**Package:** `wppack/env`
**Namespace:** `WPPack\Component\Env\`
**Category:** Data

A component that reads a setting from a constant or from the environment variable of the same name.

## Installation

```bash
composer require wppack/env
```

## Basic usage

```php
use WPPack\Component\Env\Env;

$dsn = Env::string('CACHE_DSN');                        // ?string
$ttl = Env::int('WPPACK_CACHE_MAX_TTL');                // ?int
$enabled = Env::bool('WPPACK_CACHE_ENABLED') ?? true;
$options = Env::json('WPPACK_CACHE_OPTIONS') ?? [];
```

Every method returns `null` for a setting that is not set, or whose value is not of the type. Give the default with `??`.

## How a setting is read

The first value found in this order is used:

1. The constant (`define()` in `wp-config.php`)
2. `$_ENV`
3. `getenv()`

An empty string counts as not set.

## Reference

| Method | Returns | Behavior |
|---|---|---|
| `Env::string($name)` | `?string` | The value as a string. A constant that is `false` counts as not set |
| `Env::int($name)` | `?int` | `null` for a value that is not a number |
| `Env::bool($name)` | `?bool` | `true` for `1`, `true`, `yes` and `on` in any case, `false` for any other string |
| `Env::json($name)` | `?array` | An array or JSON as a constant, JSON as an environment variable. A value that is not an array gives a warning and `null` |
| `Env::source($name)` | `?string` | Where the setting is set: `Env::CONSTANT` or `Env::VARIABLE` |
