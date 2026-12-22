# WPPack Debug

[![codecov](https://img.shields.io/codecov/c/github/wppack-io/wppack?component=debug)](https://codecov.io/github/wppack-io/wppack)

Web debug toolbar and error handler for WordPress. Provides a Symfony-inspired profiling toolbar, data collectors, panel renderers, and a styled exception page.

> [!WARNING]
> **This component is intended for development environments only.** It is disabled when `wp_get_environment_type()` returns `'production'`. Known sensitive keys (passwords, tokens, API keys) in POST parameters, cookies, and headers are masked, but SQL queries are shown as they are. Configure `ipWhitelist` and `roleWhitelist` to restrict access.

## Installation

```bash
composer require wppack/debug
```

To use it as a WordPress plugin without any code, install [`wppack/debug-plugin`](../../Plugin/DebugPlugin/) instead.

## Quick Start

```php
use WPPack\Component\Debug\DebugConfig;
use WPPack\Component\Debug\DependencyInjection\DebugServiceProvider;
use WPPack\Component\Debug\DependencyInjection\InjectContainerSnapshotPass;
use WPPack\Component\Debug\DependencyInjection\RegisterDataCollectorsPass;
use WPPack\Component\Debug\DependencyInjection\RegisterPanelRenderersPass;
use WPPack\Component\Debug\ErrorHandler\ExceptionHandler;
use WPPack\Component\Debug\Toolbar\ToolbarSubscriber;
use WPPack\Component\DependencyInjection\ContainerBuilder;

$builder = new ContainerBuilder();
$builder->addServiceProvider(new DebugServiceProvider());
$builder->register(DebugConfig::class) // The default is disabled
    ->setArgument('$enabled', true)
    ->setArgument('$showToolbar', true);
$builder->addCompilerPass(new RegisterDataCollectorsPass());
$builder->addCompilerPass(new RegisterPanelRenderersPass());
$builder->addCompilerPass(new InjectContainerSnapshotPass());

$container = $builder->compile();
$container->get(ToolbarSubscriber::class)->register(); // wp_footer / admin_footer
$container->get(ExceptionHandler::class)->register();  // set_exception_handler()
```

This requires `wppack/dependency-injection`. The 27 built-in [data collectors](../../../docs/components/debug/collectors.md) cover the request, database, cache, memory, HTTP client, hooks, mail, logs, and more.

## Configuration

| `DebugConfig` argument | Type | Default | Description |
|----------|------|---------|-------------|
| `enabled` | `bool` | `false` | Master switch; has no effect when `WP_DEBUG` is `false` or in production |
| `showToolbar` | `bool` | `false` | Show the toolbar (not in Ajax, cron, and REST API requests) |
| `ipWhitelist` | `string[]` | `['127.0.0.1', '::1']` | Allowed client IPs |
| `roleWhitelist` | `string[]` | `['administrator']` | Allowed user roles (empty = not checked) |

## Custom Data Collector

`RegisterDataCollectorsPass` finds services with the `#[AsDataCollector]` attribute. Without a panel renderer of its own, the data is shown as a key / value table:

```php
use WPPack\Component\Debug\Attribute\AsDataCollector;
use WPPack\Component\Debug\DataCollector\AbstractDataCollector;

#[AsDataCollector(name: 'my_collector', priority: 50)]
final class MyCustomCollector extends AbstractDataCollector
{
    public function getName(): string
    {
        return 'my_collector';
    }

    public function collect(): void
    {
        $this->data = ['custom_metric' => 42];
    }

    public function getIndicatorValue(): string
    {
        return (string) ($this->data['custom_metric'] ?? 0);
    }
}
```

For a custom panel, extend `AbstractPanelRenderer`, implement `RendererInterface`, and add `#[AsPanelRenderer]`. See [Creating a custom panel renderer](../../../docs/components/debug/toolbar.md#creating-a-custom-panel-renderer).

## Error Handlers

- **`ExceptionHandler`** — Shows uncaught exceptions with a stack trace, code snippets, and the previous exceptions
- **`WpDieHandler`** — Formats `wp_die()` output (HTML, Ajax, JSON) and finds the original call site
- **`RedirectHandler`** — Shows an intermediate page with the toolbar before a redirect
- **`FatalErrorHandler`** — Shows fatal PHP errors, through the `fatal-error-handler.php` drop-in

## Documentation

See [docs/components/debug/](../../../docs/components/debug/) for full documentation.

## Third-party Notices

This component includes SVG icon data from [Lucide Icons](https://lucide.dev), licensed under the [ISC License](https://github.com/lucide-icons/lucide/blob/main/LICENSE).

## License

MIT
