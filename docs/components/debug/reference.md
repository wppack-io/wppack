# Debug reference

English | [日本語](../../ja/components/debug/reference.md)

See [Debug](README.md) for how to use it.

## Compiler passes

| Class | Behavior |
|---|---|
| `RegisterDataCollectorsPass` | Passes the services with `#[AsDataCollector]` or the `debug.data_collector` tag to `Profile`, `ToolbarSubscriber` and `RedirectHandler` |
| `RegisterPanelRenderersPass` | Passes the services with `#[AsPanelRenderer]` or the `debug.panel_renderer` tag to `ToolbarRenderer` |
| `InjectContainerSnapshotPass` | Passes the services, tags, compiler passes and parameters at compile time to `ContainerDataCollector` |

Collectors and renderers are passed in the order of `priority` in the attribute. The priority of services that only have the tag is 0.

## Showing the toolbar without a DI container

Pass the same `Profile` to `ToolbarSubscriber` and `ToolbarRenderer`.

```php
use WPPack\Component\Debug\DebugConfig;
use WPPack\Component\Debug\Profiler\Profile;
use WPPack\Component\Debug\Toolbar\ToolbarRenderer;
use WPPack\Component\Debug\Toolbar\ToolbarSubscriber;

$config = new DebugConfig(enabled: true, showToolbar: true);
$profile = new Profile();

$subscriber = new ToolbarSubscriber(
    config: $config,
    renderer: new ToolbarRenderer($profile), // Pass the same Profile
    profile: $profile,
    collectors: $collectors,  // iterable<DataCollectorInterface>
);

// Hooks wp_footer / admin_footer (priority: 9999)
$subscriber->register();
```

## Profile

Holds the information about the request and the collectors.

```php
use WPPack\Component\Debug\Profiler\Profile;

$profile = new Profile(token: 'abc123');
$profile->setUrl('/wp-admin/edit.php');
$profile->setMethod('GET');
$profile->setStatusCode(200);

// Add collectors
$profile->addCollector($requestCollector);
$profile->addCollector($databaseCollector);

// Elapsed time (ms since REQUEST_TIME_FLOAT)
echo $profile->getTime();
```

## Classes

| Class | Description |
|---|---|
| `DebugConfig` | Configuration |
| `DependencyInjection\DebugServiceProvider` | Registers the services of Debug |
| `Profiler\Profile` | Holds the information about the request and the collectors |
| `Profiler\Profiler` | Measures the execution time of a closure |
| `DataCollector\DataCollectorInterface` | Interface of the [data collectors](collectors.md) |
| `DataCollector\AbstractDataCollector` | Base class of the data collectors |
| `Toolbar\ToolbarRenderer` | Creates the HTML of the toolbar |
| `Toolbar\ToolbarSubscriber` | Outputs the toolbar on `wp_footer` and `admin_footer` |
| `Toolbar\Panel\RendererInterface` | Interface of the [panel renderers](toolbar.md) |
| `Toolbar\Panel\AbstractPanelRenderer` | Base class of the panel renderers |
| `ErrorHandler\ErrorRenderer` | Creates the HTML of the [error page](error-pages.md) |
| `ErrorHandler\ExceptionHandler` | Shows uncaught exceptions |
| `ErrorHandler\WpDieHandler` | Shows `wp_die()` |
| `ErrorHandler\FatalErrorHandler` | Shows fatal errors |
| `ErrorHandler\RedirectHandler` | Shows the intermediate page for redirects |
| `ErrorHandler\FlattenException` | Converts an exception into information for display |
| `Handler\DebugHandler` | Passes the logs of Logger to the toolbar |
