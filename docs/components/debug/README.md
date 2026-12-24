# Debug component

English | [日本語](../../ja/components/debug/README.md)

> [!WARNING]
> **This component is for development environments only.**
>
> - **Never use it in production.** It is disabled automatically when `wp_get_environment_type() === 'production'`.
> - The collected data can contain **confidential information** such as request headers, POST parameters and database queries. Known sensitive keys such as passwords and tokens are masked automatically, but this does not cover every case.
> - Set `ipWhitelist` and `roleWhitelist` to restrict access.
> - In staging environments, we recommend `enabled: false` by default and turning it on only when needed.

The Debug component provides a Symfony-style web debug toolbar and a formatted error page for WordPress. It renders its own UI on `wp_footer` / `admin_footer`, and offers profiling and monitoring through an extensible system of collectors and panel renderers.

## What this component does

- **Web debug toolbar** — fixed to the bottom of the page, with inline CSS / JS and no external assets
- **Error page** — stack trace with code context, previous exceptions, and a button that copies the text
- **Database query analysis** — query count, total time, duplicate and slow query detection, optimization suggestions
- **Memory usage tracking** — snapshot-based measurement, ratio to the memory limit
- **Execution time measurement** — timing per WordPress lifecycle phase, custom measurements with Stopwatch
- **`WP_Error` tracking** — code, message and origin of every `WP_Error` created during the request
- **Cache statistics** — object cache hit rate, tracking of transient operations
- **Extensible collector system** — register custom collectors with the `#[AsDataCollector]` attribute
- **Panel renderer system** — register custom panels with the `#[AsPanelRenderer]` attribute
- **Third-party extension integration** — imports Debug Bar panel extensions through an adapter

## Installation

```bash
composer require wppack/debug
```

## Basic concepts

### Before (traditional WordPress)

```php
// Basic debugging with limited information
define('WP_DEBUG', true);
define('SAVEQUERIES', true);

global $wpdb;
print_r($wpdb->queries);

echo 'Memory: ' . memory_get_usage(true);

$start = microtime(true);
// Some code
echo 'Time: ' . (microtime(true) - $start);
```

### After (WPPack Debug)

```php
use WPPack\Component\Debug\DebugConfig;
use WPPack\Component\Debug\Profiler\Profiler;
use WPPack\Component\Stopwatch\Stopwatch;

// Configuration — passed as constructor arguments
$config = new DebugConfig(enabled: true, showToolbar: true);

// Measure any operation with Stopwatch
$stopwatch = new Stopwatch();
$stopwatch->start('my_operation', 'business');
// ... some work ...
$event = $stopwatch->stop('my_operation');
echo $event->duration; // ms

// Profile a closure with Profiler
$profiler = new Profiler($stopwatch);
$result = $profiler->profile('order.create', function () use ($data) {
    return createOrder($data);
});

// Once ToolbarSubscriber::register() is called, the toolbar is rendered on wp_footer
// Once ExceptionHandler::register() is called, uncaught exceptions show the error page
```

## Core features

### Debug configuration (DebugConfig)

```php
use WPPack\Component\Debug\DebugConfig;

$config = new DebugConfig(
    enabled: true,                                  // Enable debugging
    showToolbar: true,                              // Show the toolbar
    ipWhitelist: ['127.0.0.1', '::1'],             // Allowed IPs
    roleWhitelist: ['administrator'],               // Allowed roles
);

$config->isEnabled();           // Checks enabled + WP_DEBUG + !production
$config->isAccessAllowed();    // isEnabled + IP whitelist + role whitelist
$config->shouldShowToolbar();   // isAccessAllowed + showToolbar + !ajax/cron/REST
$config->isAllowedIp($ip);     // Checks the IP whitelist
$config->isAllowedRole();      // Checks the role whitelist
```

`isEnabled()` returns `false` when `WP_DEBUG` is defined as `false`, or when `wp_get_environment_type()` is `'production'`. If `roleWhitelist` is an empty array, the role is not checked.

### Stopwatch (timers)

The timers come from the [Stopwatch component](../stopwatch/).

```php
use WPPack\Component\Stopwatch\Stopwatch;

$stopwatch = new Stopwatch();

// Start and stop a measurement
$stopwatch->start('database.query', 'database');
// ... execute query ...
$event = $stopwatch->stop('database.query');

echo $event->name;       // 'database.query'
echo $event->category;   // 'database'
echo $event->duration;   // ms (float)
echo $event->memory;     // bytes (at stop)

// Run several measurements at the same time
$stopwatch->start('cache.get');
$stopwatch->start('template.render');
$stopwatch->stop('cache.get');
$stopwatch->stop('template.render');

// Get all events
$events = $stopwatch->getEvents();
```

### Profiler (closure profiling)

```php
use WPPack\Component\Debug\Profiler\Profiler;
use WPPack\Component\Stopwatch\Stopwatch;

$profiler = new Profiler(new Stopwatch());

// Returns the result of the closure. The third argument sets the category (default: 'default')
$user = $profiler->profile('user.fetch', function () use ($id) {
    return $database->find('users', $id);
});

// Can be nested
$result = $profiler->profile('order.create', function () use ($profiler, $data) {
    $user = $profiler->profile('order.user_lookup', function () use ($data) {
        return findUser($data['user_id']);
    });

    return $profiler->profile('order.save', function () use ($data) {
        return saveOrder($data);
    });
});

// Get the Stopwatch events
$events = $profiler->getStopwatch()->getEvents();
```

### Profile (request profile data)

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

## Data collectors

### Built-in collectors

| Collector | Name | Indicator | Description |
|-----------|------|---------------|------|
| `RequestDataCollector` | request | Method + status | HTTP request / response information |
| `StopwatchDataCollector` | stopwatch | — (icon only) | Timing per WordPress lifecycle phase |
| `MemoryDataCollector` | memory | Peak memory | Memory usage snapshots |
| `DatabaseDataCollector` | database | Total seconds | Query analysis (duplicate / slow detection) |
| `CacheDataCollector` | cache | Hit rate | Object cache statistics |
| `HttpClientDataCollector` | http_client | Number of requests | Outgoing HTTP requests (timing / status) |
| `RouterDataCollector` | router | Template name | Matched rule, template, query variables |
| `PluginDataCollector` | plugin | Number of plugins | Active plugins |
| `ThemeDataCollector` | theme | — (icon only) | Active theme |
| `EventDataCollector` | event | Total seconds of hooks | WordPress hook monitoring |
| `AjaxDataCollector` | ajax | Number of AJAX requests | Registered AJAX actions, and the `admin-ajax.php` requests sent from the page |
| `RestDataCollector` | rest | — (icon only) | REST API endpoints |
| `AssetDataCollector` | asset | Number enqueued | Registered and enqueued scripts / stylesheets |
| `AdminDataCollector` | admin | Screen ID | Admin screen information |
| `LoggerDataCollector` | logger | Number of logs | Log messages, PHP errors, deprecation notices |
| `DumpDataCollector` | dump | Number of dumps | Dumps of the variables passed to `capture()` |
| `MailDataCollector` | mail | Number of emails | Emails sent with wp_mail() |
| `SecurityDataCollector` | security | Username | Current user, roles, capabilities |
| `WpErrorDataCollector` | wp_error | Number of errors | `WP_Error` objects raised during the request |
| `WidgetDataCollector` | widget | Number of widgets | Registered widgets |
| `ContainerDataCollector` | container | Number of services | Services of the DI container |
| `ShortcodeDataCollector` | shortcode | Number of shortcodes | Registered shortcodes |
| `FeedDataCollector` | feed | Number of feeds | RSS / Atom feeds |
| `EnvironmentDataCollector` | environment | PHP version + server | PHP, server and runtime information |
| `SchedulerDataCollector` | scheduler | Number of WP-Cron events | WP-Cron and Action Scheduler information |
| `TranslationDataCollector` | translation | Number untranslated | Text domains, missing translation detection |
| `WordPressDataCollector` | wordpress | WP version | WordPress version, environment type, debug constants |

> See [collectors.md](./collectors.md) for the details of each collector (collected data, indicator color thresholds, WordPress hooks and so on).

### Main collectors

#### RequestDataCollector

Collects HTTP request / response information.

- Collects `$_SERVER`, `$_GET`, `$_POST` and `$_COOKIE`
- Captures the status code with the `status_header` filter
- Captures response headers with the `wp_headers` filter
- Also tracks outgoing HTTP API calls with the `http_api_debug` action
- Masks sensitive data automatically: passwords, tokens, API keys and the like in `$_POST` / `$_COOKIE`, and headers such as `Authorization` / `Cookie`
- Indicator color: green (below 3xx), yellow (3xx), red (4xx/5xx)

#### DatabaseDataCollector

Analyzes the WordPress query log. Works when `SAVEQUERIES` is enabled (the Debug component does not define `SAVEQUERIES`).

- Real-time collection with the `log_query_custom_data` filter
- Falls back to bulk collection from `$wpdb->queries`
- Duplicate query detection (the same combination of SQL and parameters runs more than once)
- Slow query detection (>100ms)
- Automatic optimization suggestions
- Indicator color: green (<0.5s), yellow (<1s), red (>=1s)

#### MemoryDataCollector

Measures memory usage with snapshots.

```php
use WPPack\Component\Debug\DataCollector\MemoryDataCollector;

$collector = new MemoryDataCollector();

// Manual snapshots
$collector->takeSnapshot('before_heavy_operation');
// ... heavy operation ...
$collector->takeSnapshot('after_heavy_operation');

// Automatic snapshots through WordPress hooks:
// wp_loaded, template_redirect, wp_footer, shutdown
```

The `wp_footer` snapshot is taken at priority 9998, just before the toolbar is rendered (priority 9999). The `shutdown` snapshot is taken after that, so the toolbar at the bottom of the page does not show it.

- Indicator color: green (<70% of limit), yellow (<90%), red (>=90%)

#### CacheDataCollector

Collects WordPress object cache statistics.

- Reads `getMetrics()` of `$wp_object_cache` if it exists, otherwise `cache_hits` / `cache_misses`
- Also tracks transient operations with the `set_transient`, `deleted_transient`, `set_site_transient` and `deleted_site_transient` hooks
- Indicator color: green (>=80%), yellow (>=50%), red (<50%)

### Creating a custom collector

```php
use WPPack\Component\Debug\Attribute\AsDataCollector;
use WPPack\Component\Debug\DataCollector\AbstractDataCollector;

#[AsDataCollector(name: 'api_calls', priority: 40)]
final class ApiCallsDataCollector extends AbstractDataCollector
{
    /** @var list<array{url: string, method: string, time: float, status: int}> */
    private array $calls = [];

    public function getName(): string
    {
        return 'api_calls';
    }

    public function trackCall(string $url, string $method, float $time, int $status): void
    {
        $this->calls[] = compact('url', 'method', 'time', 'status');
    }

    public function collect(): void
    {
        $totalTime = array_sum(array_column($this->calls, 'time'));

        $this->data = [
            'calls' => $this->calls,
            'total_count' => count($this->calls),
            'total_time' => $totalTime,
        ];
    }

    public function getIndicatorValue(): string
    {
        return (string) ($this->data['total_count'] ?? 0);
    }

    public function getIndicatorColor(): string
    {
        $count = $this->data['total_count'] ?? 0;

        return match (true) {
            $count < 5 => 'green',
            $count < 15 => 'yellow',
            default => 'red',
        };
    }
}
```

## Panel renderers

Each toolbar panel (indicator + sidebar panel) is drawn by a panel renderer that extends `AbstractPanelRenderer` and implements `RendererInterface`. `AbstractPanelRenderer` provides the collector data, formatters (`getFormatters()`), and `getPhpRenderer()`, which renders partial templates such as tables, performance cards and timelines.

```mermaid
flowchart LR
    n1["DataCollector"]
    n2["Profile"]
    n1 --> n2
    n3["PanelRenderer"]
    n2 --> n3
    n4["ToolbarRenderer"]
    n3 --> n4
    n5["HTML"]
    n4 --> n5
```

There are 30 built-in panel renderers. Some panels combine the data of several collectors, such as `PerformancePanelRenderer`, and `GenericPanelRenderer` is the fallback for collectors without a renderer of their own.

See [toolbar.md](./toolbar.md) for how to create custom panel renderers and for details of the architecture.

## Error handlers

The Debug component provides four error handlers. DI dependencies such as the toolbar and the profile are nullable constructor parameters. `ExceptionHandler` is used both for early registration by the drop-in (lightweight mode without DI) and as the DI version that replaces it in `DebugPlugin::boot()` of [DebugPlugin](../../plugins/debug-plugin.md).

### ExceptionHandler

Intercepts uncaught exceptions with `set_exception_handler()` and shows an HTML error page:

1. Exception class name + code + message
2. Collapsible stack trace (file:line, arguments and a code snippet per frame; the line is highlighted, ±10 lines of context)
3. Previous exception chain
4. A Copy button that copies the exception and traces as plain text
5. The debug toolbar (when `ToolbarRenderer` and `Profile` are passed to the constructor)

Request, environment and performance information is available in the toolbar panels.

```php
use WPPack\Component\Debug\DebugConfig;
use WPPack\Component\Debug\ErrorHandler\ErrorRenderer;
use WPPack\Component\Debug\ErrorHandler\ExceptionHandler;

$config = new DebugConfig(enabled: true);
$renderer = new ErrorRenderer();
$handler = new ExceptionHandler($renderer, $config);

// Register as the PHP exception handler
$handler->register();

// Can also be hooked to the wppack_routing_exception action of the Routing component
add_action('wppack_routing_exception', [$handler, 'onRoutingException']);
```

When `isAccessAllowed()` is `false` (production, an IP or role that is not allowed, and so on), the exception goes to the previously registered exception handler. If there is none, it is rethrown.

### WpDieHandler

Intercepts `wp_die()` with the `wp_die_handler` / `wp_die_ajax_handler` / `wp_die_json_handler` filters, and formats the output with three handler variants depending on the context:

- **HTML handler** — renders the error page (same UI as ExceptionHandler)
- **Ajax handler** — returns a JSON response
- **JSON handler** — returns a JSON response

The JSON keys are `error`, `message`, `status`, `wp_error_codes`, `file` and `line`. The original handler is called when `isAccessAllowed()` is `false`, and for the clean exit of `wp_send_json()`.

The caller of `wp_die()` is found in the backtrace, so the error page shows the exact file and line. If a `WP_Error` was passed, its error codes and data are collected as well, and the place where the `WP_Error` was created is shown as the previous exception.

### RedirectHandler

Intercepts redirects with the `wp_redirect` filter (priority: `PHP_INT_MAX`) and shows an intermediate page with profile data:

- Renders the intermediate page from a shutdown function
- The page has a toolbar if `ToolbarRenderer` and `Profile` are passed to the constructor, and no toolbar otherwise
- When `DebugConfig::shouldShowToolbar()` is `false`, it does not intercept and the redirect happens as usual
- The link on the page (Follow redirect) continues to the target. Schemes other than `http` / `https` are not turned into links
- In CLI (WP-CLI and so on) the intermediate page is not shown
- Useful for profiling the request in a POST → redirect → GET pattern

### FatalErrorHandler

A class with a `handle()` method that is used in place of WordPress's `WP_Fatal_Error_Handler`. It catches fatal PHP errors (`E_ERROR`, `E_PARSE`, `E_CORE_ERROR`, `E_COMPILE_ERROR`, `E_USER_ERROR`) at shutdown and formats them with `ErrorRenderer`. WordPress picks it up because the `fatal-error-handler.php` drop-in returns it.

### Two-stage architecture with the drop-in

The `fatal-error-handler.php` drop-in registers the following early, before the DI container starts (before WordPress loads `mu-plugins`):

1. **ExceptionHandler** (lightweight mode) — registered with `set_exception_handler()`
2. **WpErrorDataCollector** — registered on the `wp_error_added` action. It also records `WP_Error` objects created before the DI container starts
3. **ErrorLogInterceptor** — captures the output of `error_log()` when `wppack/logger` is available
4. **FatalErrorHandler** — returned in place of `WP_Fatal_Error_Handler`

The drop-in runs only when `WP_DEBUG` is `true`, and `define('WPPACK_DEBUG_ENABLED', false)` turns it off. At this stage only the IP (`127.0.0.1` / `::1`) is checked, not the role.

After `DebugPlugin::boot()`, the full handlers from the DI container take over with `register()`. This way, exceptions thrown while plugins load or while the DI container compiles are caught too.

### FlattenException

Converts an exception into a form that can be rendered:

```php
use WPPack\Component\Debug\ErrorHandler\FlattenException;

$flat = FlattenException::createFromThrowable($exception);

$flat->getClass();      // Exception class name
$flat->getMessage();    // Message
$flat->getFile();       // File path
$flat->getLine();       // Line number
$flat->getStatusCode(); // HTTP status code (supports HttpException)
$flat->getTrace();      // Trace with code context
$flat->getChain();      // Previous exception chain, starting with the exception itself
$flat->toPlainText(fn(string $path): string => $path); // Plain text representation (the argument shortens paths)
```

## Toolbar

### ToolbarRenderer

A debug toolbar fixed to the bottom of the page:

- **Indicator bar**: shows the indicator (icon + value) of each collector side by side
- **Sidebar panels**: open when an indicator is clicked
- The first constructor argument, `Profile`, is required
- Inline CSS / JS (no external assets)
- CSS is scoped to `#wppack-debug` to avoid name collisions
- z-index: 99999, always on top
- White background. The colors are CSS custom properties defined in `CssTheme::cssVariables()`

### ToolbarSubscriber

Shows the toolbar automatically through WordPress hooks. It hooks `wp_footer` / `admin_footer` (priority: 9999) and renders the toolbar at the bottom of the page:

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

Redirects are handled by `RedirectHandler` (through the `wp_redirect` filter).

## Adapters (third-party extension integration)

Separately from the UI of the Debug Bar plugin, extension panels made by third parties are imported into the WPPack toolbar through an adapter.

### DebugBarPanelAdapter

Gets the registered panels from the `debug_bar_panels` filter, and shows the output of each panel's `title()` and `render()` (passed through `wp_kses_post()`) together in one panel. Nothing is shown if there are no panels.

Compatible `Debug_Bar` / `Debug_Bar_Panel` classes are bundled so that this works without the Debug Bar plugin (they are not defined if classes with those names already exist):

```php
add_filter('debug_bar_panels', function (array $panels): array {
    $panels[] = new My_Debug_Bar_Panel('My Panel'); // A class that extends Debug_Bar_Panel

    return $panels;
});
```

## DI integration

### DebugServiceProvider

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

// The DebugConfig registered by DebugServiceProvider has the defaults (disabled), so override it
$builder->register(DebugConfig::class)
    ->setArgument('$enabled', true)
    ->setArgument('$showToolbar', true);

$builder->addCompilerPass(new RegisterDataCollectorsPass());
$builder->addCompilerPass(new RegisterPanelRenderersPass());
$builder->addCompilerPass(new InjectContainerSnapshotPass());
$container = $builder->compile();

// Register the hooks and handlers explicitly
$container->get(ToolbarSubscriber::class)->register();
$container->get(ExceptionHandler::class)->register();
```

In WordPress, [DebugPlugin](../../plugins/debug-plugin.md) does all of this setup.

### RegisterDataCollectorsPass

Finds services that have the `#[AsDataCollector]` attribute or the `debug.data_collector` tag, and injects them into `Profile`, `ToolbarSubscriber` and `RedirectHandler` in priority order. The priority is read from the attribute; it is 0 for services that only have the tag.

### RegisterPanelRenderersPass

Finds services that have the `#[AsPanelRenderer]` attribute or the `debug.panel_renderer` tag, and injects them into `ToolbarRenderer` in priority order.

### InjectContainerSnapshotPass

Passes the list of services, tags, compiler passes and parameters at compile time to `ContainerDataCollector`. Without this pass, the Container panel is empty.

## Testing

```php
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use WPPack\Component\Stopwatch\Stopwatch;

final class StopwatchTest extends TestCase
{
    #[Test]
    public function startAndStop(): void
    {
        $stopwatch = new Stopwatch();
        $stopwatch->start('test');

        $event = $stopwatch->stop('test');

        self::assertGreaterThan(0, $event->duration);
        self::assertSame('test', $event->name);
        self::assertSame('default', $event->category);
    }
}
```

## Configuration reference

| Parameter | Type | Default | Description |
|-----------|------|-----------|------|
| `enabled` | `bool` | `false` | Enables debugging |
| `showToolbar` | `bool` | `false` | Shows the toolbar |
| `ipWhitelist` | `list<string>` | `['127.0.0.1', '::1']` | Allowed IPs |
| `roleWhitelist` | `list<string>` | `['administrator']` | Allowed roles |

## When to use this component

**A good fit for:**
- A Symfony-style debugging experience in WordPress
- Development environments that need performance profiling
- Database query optimization
- Collecting your own debug information with custom collectors and panel renderers
- Showing third-party Debug Bar extensions in the same place

**Consider alternatives for:**
- Simple sites where basic `WP_DEBUG` is enough
- Production-only deployments (use in development environments only is recommended)

## Dependencies

### Required
- PHP 8.2+
- WordPress 7.2+
- **Stopwatch component** — timers and lifecycle profiling
- **Templating component** — renders the templates of the toolbar and error page

### Recommended
- **DependencyInjection component** — service container and automatic discovery of `#[AsDataCollector]` / `#[AsPanelRenderer]`
- **HttpFoundation component** — when the status code of an `HttpException` should be the HTTP status of the error page

### Optional
- **psr/log** — logging of internal errors in `ExceptionHandler` / `WpDieHandler`
- **Logger component** — PHP error capture, automatic channel resolution, logging pipeline integration
- **Database component** — database query profiling
- **Cache component** — cache operation monitoring

## Logger component integration

When the `LoggerServiceProvider` of the Logger component (`wppack/logger`) is registered before `DebugServiceProvider`, the following integrations are enabled:

### PHP error capture

The `ErrorHandler` of Logger captures PHP errors (`E_WARNING`, `E_DEPRECATED`, `E_NOTICE` and so on) with `set_error_handler()` and converts them to PSR-3 logs. The logs go to both `ErrorLogHandler` (`error_log()` output) and `DebugHandler` (toolbar).

The handler is registered when the container creates the `ErrorHandler` service. `boot()` of DebugPlugin does not fetch this service, so call `$container->get(\WPPack\Component\Logger\ErrorHandler::class)` to use it. Without that call, PHP errors still reach the toolbar through the `error_log()` capture if PHP's `log_errors` is on.

### Automatic channel resolution

The `WordPressChannelResolver` of Logger resolves the plugin or theme name from the file path of the error and uses it as the channel (see the [Logger documentation](../logger/)):

```
WP_PLUGIN_DIR/akismet/...              → channel "plugin:akismet"
WPMU_PLUGIN_DIR/custom-mu/...          → channel "plugin:custom-mu"
ABSPATH/wp-content/themes/mytheme/...  → channel "theme:mytheme"
ABSPATH/wp-includes/... or wp-admin/... → channel "wordpress"
anything else                           → channel "php"
```

### Capturing WordPress deprecation notices

`LoggerDataCollector` listens directly to the deprecation hooks of WordPress (`deprecated_function_run` and so on) and records them at the `notice` level in the `wordpress` channel. These records do not pass through the Logger pipeline and appear only in the toolbar.

### Capturing error_log()

The `ErrorLogInterceptor` of Logger gathers the output of `error_log()` in a temporary file and shows it in the toolbar under the `error_log` channel. The captured output is also written to the original log (see the [Logger documentation](../logger/)).

### Data flow

```mermaid
flowchart TB
    php["PHP Error<br/>(E_WARNING, E_DEPRECATED, etc.)"] --> eh["ErrorHandler (Logger)"]
    eh --> resolver["WordPressChannelResolver<br/>example: plugin:akismet"]
    resolver --> log["LoggerFactory::create($channel)->log()"]
    raw["error_log('...')"] --> temp["temporary file"]
    temp --> interceptor["ErrorLogInterceptor::collect()"]
    interceptor --> rawlog["LoggerFactory::create('error_log')->log()"]
    app["Application code<br/>$logger->info('...')"]
    log --> elh["ErrorLogHandler"]
    log --> dh["DebugHandler"]
    app --> elh
    app --> dh
    rawlog --> dh
    elh --> errorlog["error_log()"]
    dh --> collector["LoggerDataCollector"]
    dep["WordPress deprecation hook"] -->|"captureDeprecation()"| collector
    collector --> toolbar["toolbar"]
```

### DI configuration

`DebugServiceProvider` does the following when `LoggerFactory` is already registered:

1. Registers `DebugHandler` and adds it with `LoggerFactory::pushHandler()`
2. Registers `LoggerDataCollector` and `LoggerPanelRenderer`
3. Adds a call to `ErrorHandler::register()` for when the `ErrorHandler` service is created
4. Connects `ErrorLogInterceptor` to `LoggerDataCollector`
5. Injects the `logger.debug` service into `ExceptionHandler` / `WpDieHandler`

`DebugServiceProvider` does not register `logger.debug`, so you have to register it if you build the container yourself:

```php
use Psr\Log\LoggerInterface;
use WPPack\Component\Debug\DependencyInjection\DebugServiceProvider;
use WPPack\Component\DependencyInjection\Reference;
use WPPack\Component\Logger\DependencyInjection\LoggerServiceProvider;
use WPPack\Component\Logger\LoggerFactory;

$builder->addServiceProvider(new LoggerServiceProvider());
$builder->addServiceProvider(new DebugServiceProvider());

$builder->register('logger.debug', LoggerInterface::class)
    ->setFactory([new Reference(LoggerFactory::class), 'create'])
    ->setArgument(0, 'debug');
```

## Related documentation

- [Data collectors](./collectors.md) — detailed reference of all 27 collectors
- [Toolbar and panel renderers](./toolbar.md) — ToolbarRenderer architecture and how to create custom panels
