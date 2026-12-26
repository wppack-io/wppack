# Kernel

English | [日本語](../../ja/components/kernel/README.md)

Lets several plugins and themes share a single DI container. Register your plugins and themes with the Kernel, and it registers all services, compiles the container and runs the initialization in a fixed order.

```mermaid
flowchart LR
    plugin["Plugin"] -->|"registerPlugin()"| kernel["Kernel"]
    theme["Theme"] -->|"registerTheme()"| kernel
    kernel -->|"init hook"| register["Register services"] --> compile["Compile"] --> boot["Initialize"]
```

## Where to start

| Goal | Page |
|---|---|
| Register a plugin | [Registering a plugin](#registering-a-plugin) on this page |
| Register a theme | [Registering a theme](#registering-a-theme) on this page |
| Control when it runs, for example in tests | [Booting manually](#booting-manually) on this page |
| Add activation code, translations or a drop-in | [Implementing plugins and themes](plugins-and-themes.md) |
| Look up the execution order, methods and exceptions | [Reference](reference.md) |

## Installation

```bash
composer require wppack/kernel
```

## Registering a plugin

This example is a plugin that registers the classes in `src/` as services and adds the hooks of the classes with `#[AsHookSubscriber]` to WordPress. The hooks are registered with [Hook](../hook/README.md) (`wppack/hook`).

### 1. Define the plugin class

```php
// MyPlugin.php
use WPPack\Component\DependencyInjection\Container;
use WPPack\Component\DependencyInjection\ContainerBuilder;
use WPPack\Component\DependencyInjection\ServiceDiscovery;
use WPPack\Component\Hook\DependencyInjection\HookServiceProvider;
use WPPack\Component\Hook\DependencyInjection\RegisterHookSubscribersPass;
use WPPack\Component\Hook\HookDiscovery;
use WPPack\Component\Kernel\AbstractPlugin;

final class MyPlugin extends AbstractPlugin
{
    // Register the services
    public function register(ContainerBuilder $builder): void
    {
        $builder->addServiceProvider(new HookServiceProvider());

        $discovery = new ServiceDiscovery($builder);
        $discovery->discover(__DIR__ . '/src', 'MyPlugin\\');
    }

    // Return what runs at compile time
    public function getCompilerPasses(): array
    {
        return [new RegisterHookSubscribersPass()];
    }

    // Initialize after compilation
    public function boot(Container $container): void
    {
        // Creating HookDiscovery adds the hooks to WordPress
        $container->get(HookDiscovery::class);
    }
}
```

### 2. Register it in the main file

```php
// my-plugin.php
use WPPack\Component\Kernel\Kernel;

Kernel::registerPlugin(new MyPlugin(__FILE__));
```

All registered plugins and themes are booted automatically on the `init` hook (priority 0). Plugins and themes do not need to know about each other.

`registerPlugin()` also registers the activation and deactivation hooks of the plugin. If it is called after boot (for example, in the request that activates the plugin in the admin), it registers only these hooks, and `register()` and `boot()` are not run.

## Registering a theme

Register a class that extends `AbstractTheme` in `functions.php`. `register()`, `getCompilerPasses()` and `boot()` have the same roles as in a plugin.

```php
// MyTheme.php
use WPPack\Component\DependencyInjection\ContainerBuilder;
use WPPack\Component\DependencyInjection\ServiceDiscovery;
use WPPack\Component\Kernel\AbstractTheme;

final class MyTheme extends AbstractTheme
{
    public function register(ContainerBuilder $builder): void
    {
        $discovery = new ServiceDiscovery($builder);
        $discovery->discover(__DIR__ . '/src', 'MyTheme\\');
    }
}
```

```php
// functions.php
use WPPack\Component\Kernel\Kernel;

Kernel::registerTheme(new MyTheme(__FILE__));
```

Plugins are always registered and booted before themes. A theme can therefore override or extend the services that plugins registered.

If `registerTheme()` is called after boot, a `KernelAlreadyBootedException` is thrown.

## Booting manually

In tests or a custom bootstrap, create an instance of `Kernel` and call `boot()`.

```php
use WPPack\Component\Kernel\Kernel;

$kernel = new Kernel(debug: true, autoBoot: false);
$kernel->addPlugin(new MyPlugin('/path/to/my-plugin/my-plugin.php'));
$kernel->addTheme(new MyTheme('/path/to/my-theme/functions.php'));

$container = $kernel->boot();
```
