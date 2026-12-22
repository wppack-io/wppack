# WPPack Kernel

[![codecov](https://img.shields.io/codecov/c/github/wppack-io/wppack?component=kernel)](https://codecov.io/github/wppack-io/wppack)

Application bootstrap kernel for WordPress.

## Installation

```bash
composer require wppack/kernel
```

## Features

- Plugin and theme lifecycle management (register, compile, boot)
- Shared DI container across all plugins and themes
- `#[TextDomain]` attribute on a plugin class for automatic text domain loading via `load_plugin_textdomain()`

## Usage

```php
// my-plugin.php
use WPPack\Component\Kernel\Kernel;

Kernel::registerPlugin(new MyPlugin(__FILE__)); // extends AbstractPlugin

// functions.php
Kernel::registerTheme(new MyTheme(__FILE__)); // extends AbstractTheme
```

The kernel boots on the `init` hook (priority 0).

## Documentation

See [docs/components/kernel/](../../../docs/components/kernel/) for full documentation.

## License

MIT
