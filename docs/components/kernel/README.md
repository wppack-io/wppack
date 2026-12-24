# Kernel component

English | [日本語](../../ja/components/kernel/README.md)

**Package:** `wppack/kernel`
**Namespace:** `WPPack\Component\Kernel\`
**Category:** Substrate (Runtime)

This component manages the lifecycle (register → compile → boot) of a single DI container for the whole WordPress application. You register each plugin as a `PluginInterface` and each theme as a `ThemeInterface` with the Kernel. Calling `boot()` then does everything from building the container to initializing the services.

## Installation

```bash
composer require wppack/kernel
```

## Basic concepts

### Why you need a Kernel

In WordPress, plugins and themes run independently of each other. A DI container, however, needs a fixed order: compile the container after all services are registered, and run initialization after that.

Kernel manages this order and runs the following phases in sequence:

1. **Register phase** — register the services of all plugins and themes in the ContainerBuilder
2. **Compile phase** — apply the compiler passes and finalize the container
3. **Boot phase** — run initialization with the finalized container

### Relation to the WordPress hook order

```mermaid
flowchart TB
    subgraph handler["$result = Handler::run()"]
        create["Kernel::create($request)<br/>Creates the Kernel instance and keeps the Request (pre-WP)"] --> path["return $filePath"]
    end
    require["require $result<br/>Loads WordPress (global scope)"]
    core["WordPress core loads<br/>($wpdb etc. are available)"]
    subgraph register["Register phase: registerPlugin() / registerTheme()"]
        mu["MU plugins load"] --> plugins["Each plugin file runs"] --> loaded["plugins_loaded"] --> theme["Theme functions.php runs"] --> after["after_setup_theme"]
    end
    init["init (priority 0)<br/>autoBoot() → boot()"]
    run["wp_loaded and later<br/>Boot phase is complete"]
    handler --> require --> core --> register
    register -->|"autoBoot hook added on the first addPlugin/addTheme"| init
    init --> run
```

The [Handler component](../handler/README.md) calls `Kernel::create()`. If you do not use Handler, the first `registerPlugin()` / `registerTheme()` creates the Kernel instance.

## Usage

### Basic usage

Register with the Kernel in one line in the main file of each plugin or theme. `boot()` is called automatically on the `init` hook (priority 0):

```php
// my-plugin.php
use WPPack\Component\Kernel\Kernel;

Kernel::registerPlugin(new MyPlugin(__FILE__));
```

```php
// functions.php
use WPPack\Component\Kernel\Kernel;

Kernel::registerTheme(new MyTheme(__FILE__));
```

The first call to `registerPlugin()` creates the shared Kernel instance and schedules `boot()` on the `init` hook. It also calls `register_activation_hook()` / `register_deactivation_hook()` with the entry point path from `PluginInterface::getFile()`.

`registerTheme()` creates the Kernel instance and schedules `boot()` in the same way. Plugins and themes do not need to know about each other.

If `registerPlugin()` is called after boot (for example, in the request that activates the plugin in the admin), only the activation and deactivation hooks are registered; services are not registered and `boot()` is not called. `registerTheme()` after boot throws a `KernelAlreadyBootedException`.

### Constructor options

```php
$kernel = new Kernel(
    environment: null,   // null → taken from wp_get_environment_type() ('production' if not set)
    debug: null,         // null → taken from the WP_DEBUG constant (false if not defined)
    autoBoot: true,      // true → boot() the shared instance automatically on init (priority 0)
);
```

Automatic boot applies only to the shared instance (the one `getInstance()` / `create()` return). If you create an instance with `new Kernel()`, call `boot()` yourself.

An instance created through `getInstance()` (including by `registerPlugin` / `registerTheme`) uses the default values, which are taken from WordPress.

### Manual boot

In tests or a custom bootstrap, you can work with an instance directly:

```php
$kernel = new Kernel(debug: true, autoBoot: false);
$kernel->addPlugin(new MyPlugin('/path/to/my-plugin/my-plugin.php'));
$kernel->addTheme(new MyTheme('/path/to/my-theme/functions.php'));

$container = $kernel->boot();
```

### Implementing a plugin

`PluginInterface` extends `ServiceProviderInterface` and adds path resolution, compiler passes, boot logic, and activation/deactivation hooks. If you extend `AbstractPlugin`, you get the path resolution methods and default implementations:

```php
use WPPack\Component\DependencyInjection\ContainerBuilder;
use WPPack\Component\DependencyInjection\Container;
use WPPack\Component\DependencyInjection\ServiceDiscovery;
use WPPack\Component\Kernel\AbstractPlugin;

final class MyPlugin extends AbstractPlugin
{
    public function register(ContainerBuilder $builder): void
    {
        $discovery = new ServiceDiscovery($builder);
        $discovery->discover(__DIR__ . '/src', 'MyPlugin\\');
    }

    public function getCompilerPasses(): array
    {
        return [new RegisterHandlersPass()];
    }

    public function boot(Container $container): void
    {
        // Initialization after the container is finalized
    }

    public function onActivate(): void
    {
        // On plugin activation (create tables, and so on)
    }

    public function onDeactivate(): void
    {
        // On plugin deactivation
    }
}
```

### Implementing a theme

`ThemeInterface` extends `ServiceProviderInterface` and adds path resolution, compiler passes, and boot logic. If you extend `AbstractTheme`, you get the path resolution methods and default implementations:

```php
use WPPack\Component\DependencyInjection\ContainerBuilder;
use WPPack\Component\DependencyInjection\Container;
use WPPack\Component\DependencyInjection\ServiceDiscovery;
use WPPack\Component\Kernel\AbstractTheme;

final class MyTheme extends AbstractTheme
{
    public function register(ContainerBuilder $builder): void
    {
        $discovery = new ServiceDiscovery($builder);
        $discovery->discover(__DIR__ . '/src', 'MyTheme\\');
    }

    public function getCompilerPasses(): array
    {
        return [];
    }

    public function boot(Container $container): void
    {
        // Initialization after the container is finalized
    }
}
```

## Boot sequence

`Kernel::boot()` runs in this order:

```
1. Register the Request service
2. Call register() of all plugins
3. Call register() of all themes
4. Collect getCompilerPasses() of all plugins and addCompilerPass()
5. Collect getCompilerPasses() of all themes and addCompilerPass()
6. Finalize the container with ContainerBuilder::compile()
7. For each plugin, load the #[TextDomain] translations and call boot()
8. Call boot() of all themes
```

`WPPack\Component\HttpFoundation\Request` is registered in the container as a public service. It is the Request passed to `create($request)` if there is one, and otherwise the result of `Request::createFromGlobals()`.

**Plugins are always registered and booted before themes.** Themes can therefore override or extend services that plugins registered.

Compiler passes run on one shared container. If several plugins return a pass of the same class, the pass runs once per plugin. Write your own passes so that running them more than once is safe.

## Guards

Kernel prevents the following invalid operations:

### Booting twice

```php
$kernel = new Kernel();
$kernel->boot();
$kernel->boot(); // KernelAlreadyBootedException
```

### Adding plugins or themes after boot

```php
$kernel = new Kernel();
$kernel->boot();
$kernel->addPlugin(new MyPlugin($pluginFile)); // KernelAlreadyBootedException
$kernel->addTheme(new MyTheme($themeFile));    // KernelAlreadyBootedException
```

### Getting the container before boot

```php
$kernel = new Kernel();
$kernel->getContainer(); // LogicException
```

`getContainer()` works only after `boot()` has completed. Inside the `boot()` method of a plugin or theme, use the `$container` argument.

## Complete example

A complete workflow in a WordPress plugin:

```php
// my-plugin.php (main plugin file)
use WPPack\Component\Kernel\Kernel;

Kernel::registerPlugin(new MyPlugin(__FILE__));
```

When you pass the entry point's `__FILE__` to the `AbstractPlugin` constructor, `onActivate()` / `onDeactivate()` are registered on the WordPress activation and deactivation hooks. You can also get the plugin's path information with `getPath()` / `getUrl()` / `getBasename()`.

```php
// MyPlugin.php
use WPPack\Component\DependencyInjection\ContainerBuilder;
use WPPack\Component\DependencyInjection\Container;
use WPPack\Component\DependencyInjection\ServiceDiscovery;
use WPPack\Component\DependencyInjection\WordPress\WordPressServiceProvider;
use WPPack\Component\Hook\DependencyInjection\HookServiceProvider;
use WPPack\Component\Hook\DependencyInjection\RegisterHookSubscribersPass;
use WPPack\Component\Hook\HookDiscovery;
use WPPack\Component\Kernel\AbstractPlugin;

final class MyPlugin extends AbstractPlugin
{
    public function register(ContainerBuilder $builder): void
    {
        // Register the WordPress services
        $builder->addServiceProvider(new WordPressServiceProvider());

        // Services for hook registration (Hook component)
        $builder->addServiceProvider(new HookServiceProvider());

        // Set parameters (with the path resolution methods of AbstractPlugin)
        $builder->setParameter('plugin.dir', $this->getPath());
        $builder->setParameter('plugin.url', $this->getUrl());

        // Discover services
        $discovery = new ServiceDiscovery($builder);
        $discovery->discover(
            __DIR__ . '/src',
            'MyPlugin\\',
        );
    }

    public function getCompilerPasses(): array
    {
        return [
            new RegisterHookSubscribersPass(),
        ];
    }

    public function boot(Container $container): void
    {
        // Initialization after the container is finalized
        // Creating HookDiscovery registers the hooks of the #[AsHookSubscriber] classes
        $container->get(HookDiscovery::class);
    }

    public function onActivate(): void
    {
        // On plugin activation (create tables, and so on)
    }

    public function onDeactivate(): void
    {
        // On plugin deactivation
    }
}
```

## Extending

The `Kernel` class is `final` and cannot be extended. Customize how the container is built in these ways:

- Add service providers and configuration files in `register()`
- Add compiler passes with `getCompilerPasses()` to modify definitions, including those of services registered by other plugins
- Get services from the finalized container and initialize them in `boot()`

### Installing a drop-in (`ManagesDropin`)

A plugin that installs a drop-in such as `object-cache.php` in `WP_CONTENT_DIR` can use the `ManagesDropin` trait:

```php
use WPPack\Component\DependencyInjection\ContainerBuilder;
use WPPack\Component\Kernel\AbstractPlugin;
use WPPack\Component\Kernel\ManagesDropin;

final class MyCachePlugin extends AbstractPlugin
{
    use ManagesDropin;

    public function register(ContainerBuilder $builder): void {}

    public function onActivate(): void
    {
        $this->installDropin();
    }

    public function onDeactivate(): void
    {
        $this->uninstallDropin();
    }

    private function getDropinFilename(): string
    {
        return 'object-cache.php';
    }

    private function getDropinSignature(): string
    {
        return 'My Object Cache Drop-in';
    }

    private function resolveDropinSource(): ?string
    {
        return $this->getPath() . 'drop-in/object-cache.php';
    }
}
```

`installDropin()` creates a symbolic link, or copies the file if the link cannot be created. It does nothing if a file with the same name already exists or `WP_CONTENT_DIR` is not writable. `uninstallDropin()` deletes only a symbolic link that points to this plugin's file, or a file whose first 512 bytes contain the string from `getDropinSignature()`.

## API reference

### Kernel

#### Static methods

| Method | Returns | Description |
|---------|--------|------|
| `create(?Request $request = null)` | `self` | Create or get the shared instance and keep the Request. Safe to call before WordPress loads |
| `registerPlugin(PluginInterface $plugin)` | `void` | Register a plugin with the shared instance and register its activation and deactivation hooks (after boot, only the hooks) |
| `registerTheme(ThemeInterface $theme)` | `void` | Register a theme with the shared instance (`KernelAlreadyBootedException` after boot) |
| `getInstance()` | `self` | Get the shared instance (created on the first call) |

#### Instance methods

| Method | Returns | Description |
|---------|--------|------|
| `addPlugin(PluginInterface $plugin)` | `self` | Add a plugin (`KernelAlreadyBootedException` after boot) |
| `addTheme(ThemeInterface $theme)` | `self` | Add a theme (`KernelAlreadyBootedException` after boot) |
| `boot()` | `Container` | Run register → compile → boot (`KernelAlreadyBootedException` if called twice) |
| `getContainer()` | `Container` | Get the compiled container (`LogicException` before boot) |
| `getEnvironment()` | `string` | Environment name (`production`, `development`, `staging`, `local`) |
| `isDebug()` | `bool` | Whether debug mode is on |
| `isBooted()` | `bool` | Whether the Kernel has booted |
| `getPlugins()` | `PluginInterface[]` | Registered plugins |
| `getThemes()` | `ThemeInterface[]` | Registered themes |

### PluginInterface

Extends `ServiceProviderInterface`.

| Method | Returns | Description |
|---------|--------|------|
| `getFile()` | `string` | File path of the plugin entry point |
| `getPath()` | `string` | Plugin directory path (with a trailing slash) |
| `getUrl()` | `string` | Plugin directory URL (with a trailing slash) |
| `getBasename()` | `string` | Plugin basename (same as `plugin_basename()`) |
| `register(ContainerBuilder $builder)` | `void` | Register services in the ContainerBuilder |
| `getCompilerPasses()` | `CompilerPassInterface[]` | Return the compiler passes |
| `boot(Container $container)` | `void` | Initialization after the container is finalized |
| `onActivate()` | `void` | Runs on plugin activation |
| `onDeactivate()` | `void` | Runs on plugin deactivation |

### ThemeInterface

Extends `ServiceProviderInterface`.

| Method | Returns | Description |
|---------|--------|------|
| `getFile()` | `string` | File path of the theme entry point (`functions.php`) |
| `getPath()` | `string` | Theme directory path (with a trailing slash) |
| `getUrl()` | `string` | Theme directory URL (with a trailing slash) |
| `register(ContainerBuilder $builder)` | `void` | Register services in the ContainerBuilder |
| `getCompilerPasses()` | `CompilerPassInterface[]` | Return the compiler passes |
| `boot(Container $container)` | `void` | Initialization after the container is finalized |

### AbstractPlugin

The default implementation of `PluginInterface`. The constructor takes `$pluginFile`, and the class resolves paths with `plugin_dir_path()` / `plugin_dir_url()` / `plugin_basename()`. `getCompilerPasses()`, `boot()`, `onActivate()`, and `onDeactivate()` have empty default implementations.

#### `isNetworkActivated(): bool`

Returns whether the plugin is network-activated on a multisite install. On a single site, it always returns `false`. Internally it calls `is_plugin_active_for_network()` (loading `wp-admin/includes/plugin.php` if needed).

It is mainly used in `boot()` to pass the network activation status to registries such as `AdminPageRegistry`:

```php
public function boot(Container $container): void
{
    $pageRegistry = $container->get(AdminPageRegistry::class);
    $pageRegistry->register($page, $this->isNetworkActivated());
}
```

### AbstractTheme

The default implementation of `ThemeInterface`. The constructor takes `$themeFile`, and the class resolves paths with `dirname()` / `get_theme_root_uri()`. `getCompilerPasses()` and `boot()` have empty default implementations.

### KernelAlreadyBootedException

Extends `LogicException` and implements `Exception\ExceptionInterface`. It is thrown when you boot twice, or add a plugin or theme after boot.

## The `#[TextDomain]` attribute

Kernel provides the `#[TextDomain]` attribute to declare the text domain of a plugin. Place it on the plugin class. Before the plugin's `boot()`, Kernel reads the attribute with reflection and calls `load_plugin_textdomain()`. If you have several text domains, repeat the attribute.

The attribute is not read on theme classes. In a theme, call `load_theme_textdomain()` in `boot()`.

```php
use WPPack\Component\DependencyInjection\ContainerBuilder;
use WPPack\Component\Kernel\AbstractPlugin;
use WPPack\Component\Kernel\Attribute\TextDomain;

#[TextDomain(domain: 'my-plugin')]
final class MyPlugin extends AbstractPlugin
{
    public function register(ContainerBuilder $builder): void
    {
        // ...
    }
}
```

| Parameter | Type | Default | Description |
|-----------|-----|-----------|------|
| `domain` | `string` | *(required)* | Text domain name |
| `path` | `string` | `'languages'` | Directory of the language files (relative to the plugin directory) |

Use it together with the `Translator` class of the Translation component. See the [Translation component](../translation/) for details.

## Main classes

| Class | Description |
|-------|------|
| `Kernel` | Application kernel (lifecycle management) |
| `PluginInterface` | Interface for plugins |
| `AbstractPlugin` | Default implementation of `PluginInterface` (with path resolution) |
| `ThemeInterface` | Interface for themes |
| `AbstractTheme` | Default implementation of `ThemeInterface` (with path resolution) |
| `ManagesDropin` | Trait to install and remove a drop-in |
| `Attribute\TextDomain` | Attribute that loads a text domain automatically |
| `Exception\KernelAlreadyBootedException` | Thrown on a second boot |
| `Exception\ExceptionInterface` | Common interface of this component's exceptions |
