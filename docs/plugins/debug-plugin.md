# DebugPlugin

English | [日本語](../ja/plugins/debug-plugin.md)

A plugin that enables a development debug toolbar and profiler for WordPress. It is a thin layer that bootstraps, as a WordPress plugin, the data collection, toolbar rendering and profiling of the `wppack/debug` component.

## Overview

DebugPlugin is a thin wrapper of `wppack/debug`:

- **Data collection**: The DataCollectors of `wppack/debug` collect information on the request, events, the container and more
- **Toolbar rendering**: `ToolbarRenderer` / `ToolbarSubscriber` of `wppack/debug` output the toolbar at the bottom of the page
- **Profiling**: `Profiler` / `Profile` of `wppack/debug` measure execution times
- **Error handlers**: `ExceptionHandler` / `WpDieHandler` display errors in a readable form
- **Redirect handler**: `RedirectHandler` shows an intermediate page with the toolbar in POST → redirect → GET flows
- **Fatal error handler**: `FatalErrorHandler` displays fatal errors in a readable form through the `fatal-error-handler.php` drop-in
- **Early exception handler**: `ExceptionHandler` (lightweight mode) displays uncaught exceptions thrown before the DI container starts, through the same drop-in
- **Early redirect handler**: The same drop-in also registers a lightweight `RedirectHandler` for redirects made before the DI container starts. With the drop-in's own settings (toolbar off) it does not take effect, so these redirects are not intercepted
- **DebugPlugin** is responsible for the plugin bootstrap, the `DebugConfig` override (`enabled: true`, `showToolbar: true`), compiler pass registration, and drop-in management

## Architecture

### Packages

```
wppack/debug            ← Debug foundation (DataCollector, Profiler, Toolbar, ErrorHandler, FatalErrorHandler, ExceptionHandler)
    ↑
wppack/logger           ← PSR-3 logger (log output of the error handlers)
    ↑
wppack/debug-plugin     ← WordPress integration (bootstrap, configuration, DI, drop-in management)
```

### Layers

```
src/Plugin/DebugPlugin/
├── wppack-debug.php                              ← Bootstrap (Kernel::registerPlugin)
├── src/
│   ├── DebugPlugin.php                           ← PluginInterface implementation
│   └── DependencyInjection/
│       └── DebugPluginServiceProvider.php         ← Service registration
└── tests/
```

## Dependencies

| Package | Purpose |
|-----------|------|
| wppack/debug | Debug foundation (DataCollector, Profiler, Toolbar, ErrorHandler) |
| wppack/dependency-injection | DI container |
| wppack/kernel | Plugin bootstrap (PluginInterface) |
| wppack/hook | WordPress hook integration |
| wppack/logger | PSR-3 logger (log output of the error handlers) |
| wppack/stopwatch | Measures code execution time |
| wppack/templating | Template engine (panel rendering) |

## Namespace

```
WPPack\Plugin\DebugPlugin\
```

## Configuration

Set `WP_DEBUG` to `true` in `wp-config.php`, set the environment type to something other than `production`, and activate the plugin. If you do not specify the environment type, WordPress treats it as `production`, and neither the toolbar nor the error pages are shown.

```php
// wp-config.php
define('WP_DEBUG', true);
define('WP_ENVIRONMENT_TYPE', 'local'); // or 'development' / 'staging'
```

### Fatal error handler drop-in

When the plugin is activated, it installs `fatal-error-handler.php` in `wp-content/`. It creates a symbolic link, or copies the file where a link cannot be created. This drop-in registers three services early:

1. **`ExceptionHandler`** — Registered with `set_exception_handler()` when the drop-in is loaded (a lightweight mode with no DI dependencies). It catches uncaught exceptions thrown while plugins are loading, while the DI container is compiled, inside `Kernel::boot()`, and so on. After `DebugPlugin::boot()`, the `ExceptionHandler` with its DI dependencies injected takes over, and the early instance is kept as the previous handler
2. **`RedirectHandler`** — Intercepts redirects with the `wp_redirect` filter (a lightweight mode with no DI dependencies and no toolbar). It is inactive with the drop-in's settings. After `DebugPlugin::boot()`, the `RedirectHandler` with its DI dependencies injected takes over
3. **`FatalErrorHandler`** — Returned as the `WP_Fatal_Error_Handler` implementation. It catches fatal PHP errors (`E_ERROR`, `E_PARSE`, etc.) at shutdown

`ExceptionHandler` and `FatalErrorHandler` display a detailed error page rendered by `ErrorRenderer`.

At this stage the logged-in user cannot be determined yet, so the role is not checked: only the environment type and the IP (`127.0.0.1` / `::1`) decide whether anything is shown.

When the plugin is deactivated, only the drop-in installed by WPPack is removed (a symbolic link is identified by its target, a copy by its signature).

### `WPPACK_DEBUG_ENABLED` kill switch

Where the drop-in file cannot be deleted, such as in a serverless environment, you can disable it with the `WPPACK_DEBUG_ENABLED` constant:

```php
// wp-config.php
define('WPPACK_DEBUG_ENABLED', false);
```

| State | Behavior |
|------|------|
| Undefined + `WP_DEBUG=true` | Enabled (custom handlers; nothing is shown when the environment type is `production`) |
| Undefined + `WP_DEBUG=false` | Disabled (WordPress default) |
| `= false` | Forced off (a kill switch that needs no file deletion; it stops only the drop-in, and the plugin keeps working) |
| `= true` + `WP_DEBUG=true` | Enabled |
| `= true` + `WP_DEBUG=false` | Disabled (`WP_DEBUG` takes precedence) |

### Safety guards

The plugin is not loaded when `WP_DEBUG` is `false`.

Even when it is loaded, neither the toolbar nor the error pages are shown if any of these applies:

- `wp_get_environment_type()` returns `'production'`
- The IP the request comes from is not on the whitelist
- The current user does not have an allowed role

The toolbar is also not shown for AJAX, WP-Cron and REST API requests.

Since WordPress 7.2, when `WP_DEBUG` is not defined in `wp-config.php`, WordPress itself defines `WP_DEBUG` as `true` if the environment type is `local` / `development` (or a development mode is set). With the environment type `local` / `development`, activating the plugin is therefore enough for the debug features to work (the IP and role whitelists still apply). To turn them off, set `define('WP_DEBUG', false);` explicitly.

`DebugConfig` controls when the toolbar is shown (IP and role). By default, it is shown only for administrator access from localhost (`127.0.0.1` / `::1`). Where `REMOTE_ADDR` is another IP, such as behind Docker or a proxy, register `DebugConfig` again in `register()` of your own plugin (the definition of a plugin registered after DebugPlugin is the one used):

```php
use WPPack\Component\Debug\DebugConfig;

$builder->register(DebugConfig::class)
    ->setArgument('$enabled', true)
    ->setArgument('$showToolbar', true)
    ->setArgument('$ipWhitelist', ['127.0.0.1', '::1', '172.18.0.1'])
    ->setArgument('$roleWhitelist', ['administrator']);
```

The IP whitelist of the drop-in is fixed; this setting has no effect on it.

## Main classes

### DebugPlugin

Implementation of `PluginInterface`. It is registered with `Kernel::registerPlugin()`.

```php
namespace WPPack\Plugin\DebugPlugin;

final class DebugPlugin extends AbstractPlugin
{
    public function register(ContainerBuilder $builder): void;
    public function getCompilerPasses(): array;
    public function boot(Container $container): void;
    public function onActivate(): void;   // fatal-error-handler.php drop-in install
    public function onDeactivate(): void; // fatal-error-handler.php drop-in removal
}
```

#### Compiler passes

`getCompilerPasses()` adds these passes:

| Pass | Description |
|-----|------|
| `RegisterLoggerPass` | Registers the logger channels |
| `RegisterDataCollectorsPass` | Registers, among the services in the container, those with `#[AsDataCollector]` or the `debug.data_collector` tag |
| `RegisterPanelRenderersPass` | Registers, among the services in the container, those with `#[AsPanelRenderer]` or the `debug.panel_renderer` tag |
| `RegisterHookSubscribersPass` | Registers services tagged `hook.subscriber` |
| `InjectContainerSnapshotPass` | Injects the state of the container at compile time into `ContainerDataCollector` |

#### boot()

`boot()` starts these services:

- `ToolbarSubscriber::register()` — outputs the toolbar on the `wp_footer` / `admin_footer` hooks
- `RedirectHandler::register()` — intercepts redirects with the `wp_redirect` filter and shows an intermediate page
- `ExceptionHandler::register()` — displays exceptions in a readable form with `set_exception_handler()`
- `WpDieHandler::register()` — displays errors in a readable form with the `wp_die_handler` / `wp_die_ajax_handler` / `wp_die_json_handler` filters

#### onActivate() / onDeactivate()

Life cycle of the `fatal-error-handler.php` drop-in:

- **`onActivate()`**: If `wp-content/fatal-error-handler.php` does not exist and the directory is writable, creates a symbolic link to `drop-in/fatal-error-handler.php` of `wppack/debug` (copies the file if that fails)
- **`onDeactivate()`**: Checks the link target or the signature (`WPPack Fatal Error Handler Drop-in`) and removes only the drop-in made by WPPack

### DependencyInjection\DebugPluginServiceProvider

DI service provider.

```php
namespace WPPack\Plugin\DebugPlugin\DependencyInjection;

final class DebugPluginServiceProvider implements ServiceProviderInterface
{
    public function register(ContainerBuilder $builder): void;
}
```

What it does:

1. Registers `LoggerServiceProvider` (if not registered yet)
2. Registers `DebugServiceProvider` (DataCollectors, Profiler, Toolbar, ErrorHandler)
3. Registers the `logger.debug` channel (if not registered yet)
4. Overrides `DebugConfig` with `enabled: true`, `showToolbar: true`

## Data collection panels

The standard DataCollectors provided by `wppack/debug`:

| Panel | Description |
|-------|------|
| `wordpress` | WordPress version, environment type, multisite, debug constants |
| `plugin` | Active plugins |
| `theme` | Active theme |
| `request` | Request/response information (method, URL, headers, parameters) |
| `router` | Matched rewrite rule, template, query variables |
| `rest` | REST API endpoints |
| `ajax` | WordPress AJAX |
| `http_client` | HTTP API calls (URL, status, time) |
| `wp_error` | `WP_Error`s that occurred |
| `stopwatch` | Times of the WordPress life cycle and of Stopwatch measurements |
| `memory` | Memory usage |
| `database` | List of queries, duplicates, slow queries |
| `cache` | Hit rate of the object cache |
| `event` | WordPress hooks fired and their execution time |
| `security` | Current user, roles, capabilities |
| `logger` | Logs, PHP errors, deprecation warnings |
| `container` | Services, compiler passes and tags of the DI container |
| `asset` | Scripts and stylesheets |
| `widget` | Widgets |
| `shortcode` | Shortcodes |
| `admin` | Admin pages |
| `mail` | Mail sent with `wp_mail()` |
| `scheduler` | WP-Cron and Action Scheduler tasks |
| `translation` | Loaded translations and untranslated strings |
| `feed` | Feeds |
| `environment` | PHP version, extensions and ini settings, OPcache, server, runtime environment (Lambda, ECS, Docker, etc.) |
| `dump` | Values passed to `DumpDataCollector::capture()` |
| `debug_bar_panel` | Panel compatible with the Debug Bar plugin (shown only when it is active) |

In addition, the `performance` panel, which has no collector of its own, shows a summary of the results of the other panels. For details of each collector, see the [list of data collectors](../components/debug/collectors.md).

### Adding a custom DataCollector

Create a class with the `#[AsDataCollector]` attribute and register it as a service in `register()` of your own plugin, and it appears in the toolbar:

```php
use WPPack\Component\Debug\Attribute\AsDataCollector;
use WPPack\Component\Debug\DataCollector\AbstractDataCollector;

#[AsDataCollector(name: 'my_collector', priority: 50)]
final class MyDataCollector extends AbstractDataCollector
{
    public function getName(): string { return 'my_collector'; }
    public function getLabel(): string { return 'My Data'; }

    public function collect(): void
    {
        $this->data = ['key' => 'value'];
    }

    public function getIndicatorValue(): string { return '42'; }
}

// Register it in register(ContainerBuilder $builder) of your own plugin
$builder->register(MyDataCollector::class);
```
