# Data collectors

English | [日本語](../../ja/components/debug/collectors.md)

Data collectors gather profiling data while a request is handled, and the toolbar displays it.

## DataCollectorInterface

The interface that every collector implements:

```php
interface DataCollectorInterface
{
    public function getName(): string;
    public function collect(): void;
    /** @return array<string, mixed> */
    public function getData(): array;
    public function getLabel(): string;
    public function getIndicatorValue(): string;
    public function getIndicatorColor(): string;
    public function reset(): void;
}
```

| Method | Description |
|---------|------|
| `getName()` | Returns the unique name of the collector (for example `'request'`, `'database'`) |
| `collect()` | Collects the data (called right before the toolbar, the error page or the intermediate redirect page is rendered) |
| `getData()` | Returns the collected data as an associative array |
| `getLabel()` | Label shown in the toolbar (default: `ucfirst(getName())`) |
| `getIndicatorValue()` | Value shown in the indicator (for example seconds or amount of memory). Only the icon is shown if it is an empty string |
| `getIndicatorColor()` | Color of the indicator (`'green'`, `'yellow'`, `'red'`, `'default'`) |
| `reset()` | Resets the collected data |

## AbstractDataCollector

An abstract base class with default implementations:

- `getData()` — returns the `$this->data` array
- `getLabel()` — returns `ucfirst($this->getName())`
- `getIndicatorValue()` — returns an empty string
- `getIndicatorColor()` — returns `'default'`
- `reset()` — resets `$this->data` to an empty array

A custom collector extends this class and only has to implement `getName()` and `collect()`.

## `#[AsDataCollector]` attribute

```php
#[\Attribute(\Attribute::TARGET_CLASS)]
final class AsDataCollector
{
    public function __construct(
        public readonly string $name,
        public readonly int $priority = 0,
    ) {}
}
```

- `name` — name of the collector (use the same value as `getName()`)
- `priority` — registration order (higher values are registered first). `RegisterDataCollectorsPass` sorts in descending order and injects the collectors into `Profile`, `ToolbarSubscriber` and `RedirectHandler`

## All collectors

In descending order of priority:

| Collector | Name | Priority | Indicator | Indicator color |
|-----------|------|----------|---------------|-------------------|
| `RequestDataCollector` | request | 255 | Method + status | green(<300) / yellow(3xx) / red(4xx+) |
| `StopwatchDataCollector` | stopwatch | 250 | — (icon only) | — |
| `MemoryDataCollector` | memory | 245 | Peak memory | green(<70%) / yellow(<90%) / red(>=90%) |
| `DatabaseDataCollector` | database | 200 | Total seconds | green(<0.5s) / yellow(<1s) / red(>=1s) |
| `CacheDataCollector` | cache | 195 | Hit rate | green(>=80%) / yellow(>=50%) / red(<50%) |
| `HttpClientDataCollector` | http_client | 190 | Number of requests | red(any error) / default |
| `RouterDataCollector` | router | 150 | Template name | red(404) / green(match) / default |
| `PluginDataCollector` | plugin | 145 | Number of plugins | green(<20) / yellow(<40) / red(>=40) |
| `ThemeDataCollector` | theme | 140 | — (icon only) | — |
| `EventDataCollector` | event | 135 | Total seconds of hooks | green(<1s) / yellow(<2s) / red(>=2s) |
| `AjaxDataCollector` | ajax | 130 | Number of AJAX requests | — |
| `RestDataCollector` | rest | 125 | — (icon only) | default(not a REST request) / green(2xx) / yellow / red(4xx+) |
| `AssetDataCollector` | asset | 120 | Number enqueued | — |
| `AdminDataCollector` | admin | 115 | Screen ID | — |
| `LoggerDataCollector` | logger | 100 | Number of logs | red(error+) / yellow(deprecation) / green |
| `DumpDataCollector` | dump | 95 | Number of dumps | yellow(any dump) / default(0) |
| `MailDataCollector` | mail | 90 | Number of emails | green(sent) / yellow(pending) / red(failed) / default(0) |
| `SecurityDataCollector` | security | 85 | Username (`anon.` when anonymous) | red(any failed nonce verification) / default |
| `WpErrorDataCollector` | wp_error | 85 | Number of errors | yellow(any error) / default(0) |
| `WidgetDataCollector` | widget | 80 | Number of widgets | — |
| `ContainerDataCollector` | container | 75 | Number of services | — |
| `ShortcodeDataCollector` | shortcode | 70 | Number of shortcodes | — |
| `FeedDataCollector` | feed | 65 | Number of feeds | — |
| `EnvironmentDataCollector` | environment | 50 | PHP version + server | — |
| `SchedulerDataCollector` | scheduler | 50 | Number of WP-Cron events | red(any overdue) / yellow(>=50) / green |
| `TranslationDataCollector` | translation | 45 | Number untranslated | red(>20) / yellow(>0) / green(0) |
| `WordPressDataCollector` | wordpress | 40 | WP version | — |

### Adapters

| Adapter | Name | Priority | Description |
|-----------|------|----------|------|
| `DebugBarPanelAdapter` | debug_bar_panel | -100 | Imports Debug Bar panel extensions |

## Details by category

### Infrastructure

#### StopwatchDataCollector (priority: 250)

Measures the timing of each WordPress lifecycle phase automatically.

Measured phases (front end):
`muplugins_loaded` → `plugins_loaded` → `setup_theme` → `after_setup_theme` → `init` → `wp_loaded` → `wp` → `template_redirect` → `wp_head` → `wp_footer`

Measured phases (admin):
`muplugins_loaded` → `plugins_loaded` → `setup_theme` → `after_setup_theme` → `init` → `wp_loaded` → `admin_init` → `admin_menu` → `admin_enqueue_scripts` → `admin_head` → `admin_footer`

Hooks that fired before the collector was created are not measured.

- Uses an injected [Stopwatch component](../stopwatch/)
- Total time since `$_SERVER['REQUEST_TIME_FLOAT']`
- Also collects every completed event of the injected `Stopwatch`
- The indicator is an icon only. The indicator of the `performance` panel shows the total time and its color

#### MemoryDataCollector (priority: 245)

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

### Request & Routing

#### RequestDataCollector (priority: 255)

Collects HTTP request / response information.

- Collects `$_SERVER`, `$_GET`, `$_POST` and `$_COOKIE`
- Captures the status code with the `status_header` filter
- Captures response headers with the `wp_headers` filter
- Also tracks outgoing HTTP API calls with the `http_api_debug` action
- Masks sensitive data automatically: passwords, tokens, API keys and the like in `$_POST` / `$_COOKIE`, and headers such as `Authorization` / `Cookie`
- Unlike `$_POST`, `$_COOKIE` and request headers, `$_GET` and response headers are not masked
- Indicator color: green (below 3xx), yellow (3xx), red (4xx/5xx)

#### RouterDataCollector (priority: 150)

Collects WordPress routing information. Supports both FSE (block themes) and classic themes.

- Captures the matched rewrite rule with the `parse_request` action
- Captures the template file with the `template_include` filter (classic themes)
- Detects block themes with `wp_is_block_theme()`, and collects block template information with `$_wp_current_template_id` (WP 6.4+) + `get_block_template()` (FSE)
- Extracts `wp:template-part` from the template content with a regular expression, and shows the slug / area / source of each part
- Conditional tags such as `is_front_page()`, `is_singular()`, `is_archive()` and `is_404()`
- Indicator: PHP file name for classic themes (for example `single.php`), template slug for FSE (for example `single`)
- Indicator color: red (404), green (a rule matched), default (otherwise)

#### RestDataCollector (priority: 125)

Collects information about WordPress REST API endpoints.

- List of registered REST routes (by namespace, with methods and callbacks)
- During a REST request: endpoint, parameters and authentication (`bearer` / `basic` / `nonce` / `cookie` / `none`)

The toolbar is not shown for REST requests, so the request information is only visible in the toolbar of an error page.

#### AjaxDataCollector (priority: 130)

Tracks WordPress AJAX requests.

- List of the actions registered on `wp_ajax_*` / `wp_ajax_nopriv_*` and their callbacks
- The JavaScript of the toolbar records the requests that the page sends to `admin-ajax.php` (`XMLHttpRequest` / `fetch`), and shows action name, method, status, duration and size. The number in the indicator goes up at the same time

#### HttpClientDataCollector (priority: 190)

Tracks outgoing HTTP requests (WP_Http).

- Records the start time of a request with the `pre_http_request` filter
- Captures the response with the `http_api_debug` action
- Masks sensitive request / response headers
- Counts requests that take more than 1000ms as slow
- Indicator color: red (any connection error or 4xx/5xx), default (otherwise)

### WordPress Core

#### WordPressDataCollector (priority: 40)

Collects information about the WordPress environment.

- WordPress version, environment type, whether it is a multisite
- Debug constants (`WP_DEBUG`, `SAVEQUERIES`, `SCRIPT_DEBUG`, `WP_DEBUG_LOG`, `WP_DEBUG_DISPLAY`, `WP_CACHE`)

#### PluginDataCollector (priority: 145)

Collects information about active plugins.

- List of plugins (name, version, load time, number of hooks, number of listeners, number and time of queries)
- MU plugins, drop-ins, load order
- `SAVEQUERIES` is required to count queries

#### ThemeDataCollector (priority: 140)

Collects information about the active theme.

- Theme name, version, template file, template parts, body classes
- Parent theme (for child themes)
- Whether it is a block theme or a classic theme
- Setup time (`setup_theme` to `after_setup_theme`) and render time (`template_redirect` to `wp_footer`)

#### AdminDataCollector (priority: 115)

Collects information about the admin screen.

- Current screen (ID, base, post type, taxonomy)
- Admin menu structure, top-level items of the admin bar
- Collects nothing outside the admin

#### SecurityDataCollector (priority: 85)

Collects information about the current user.

- Gets the user with `wp_get_current_user()`
- Roles, capabilities, authentication method (cookie / application_password)
- The email address is shown without masking
- Results of nonce verification are recorded from the `wp_verify_nonce` filter. WordPress core does not fire this filter, so the count stays 0 unless you fire it yourself
- Indicator color: red (any failed nonce verification), default (otherwise)

#### WpErrorDataCollector (priority: 85)

Records the `WP_Error` objects created during the request.

- Captures code, message, data, origin and trace with the `wp_error_added` action
- Recording starts when `register()` is called. If the drop-in is installed, `WpErrorDataCollector::fromGlobal()` takes over its instance
- `getOrigin(\WP_Error $error)` returns the file, line and arguments where the `WP_Error` was created (used by `WpDieHandler`)
- Indicator color: yellow (any error), default (0)

### Data & Cache

#### DatabaseDataCollector (priority: 200)

Analyzes the WordPress query log. Works when `SAVEQUERIES` is enabled (the Debug component does not define `SAVEQUERIES`). **Supports both WPPackWpdb and the standard `wpdb`**.

- Real-time collection with the `log_query_custom_data` filter
- Falls back to bulk collection from `$wpdb->queries`
- **Keeps params separate from the SQL** (Symfony / Doctrine style):
  - With WPPackWpdb, `$q[0]` holds the SQL with `?` placeholders, and `$q[4]` holds `['params' => [...], 'interpolated_sql' => '...']`
  - With the standard `wpdb`, `$q[0]` holds the interpolated SQL and `$q[4]` is empty (treated as `params: []`)
  - The normalized entry gets a top-level `params` field (the same for both)
- **Param-aware duplicate detection**: `DatabaseDataCollector::dupKey(sql, params)` compares the composite key `(SQL, params)`. The same prepared SQL executed several times with different values is not a duplicate
- Slow query detection (>100ms)
- Automatic optimization suggestions (duplicates, slow queries, more than 50 queries)
- SQL formatting: strips leading / trailing whitespace of each line, which flattens the `\t\t\t` indentation of wpdb. **SQL and parameter values are not masked**
- Indicator color: green (<0.5s), yellow (<1s), red (>=1s)

On the display side (`DatabasePanelRenderer` + the `database.php` template), a block of pills labeled `PARAMS` is inserted below the SQL, in the form `#1 string(4) 'post'`. If params is empty (standard wpdb), no pills are shown.

#### CacheDataCollector (priority: 195)

Collects WordPress object cache statistics.

- Reads `getMetrics()` of `$wp_object_cache` if it exists, otherwise `cache_hits` / `cache_misses`
- Name of the object cache drop-in, and number of keys per group
- Also tracks transient operations with the `set_transient`, `deleted_transient`, `set_site_transient` and `deleted_site_transient` hooks
- Indicator color: green (>=80%), yellow (>=50%), red (<50%)

### Assets & UI

#### AssetDataCollector (priority: 120)

Collects information about registered and enqueued scripts / stylesheets.

- Gets registered assets from the `$wp_scripts` / `$wp_styles` globals
- Enqueued handles, dependencies, versions

#### WidgetDataCollector (priority: 80)

Collects information about registered widgets.

- Gets the widgets of each sidebar from `wp_get_sidebars_widgets()` (inactive widgets are excluded)
- Measures the render time of sidebars with `dynamic_sidebar_before` / `dynamic_sidebar_after`

#### ShortcodeDataCollector (priority: 70)

Collects information about registered shortcodes.

- Gets the list from the `$shortcode_tags` global
- Callbacks of the shortcodes
- Shortcodes used in the content of the current post
- Measures execution time with the `pre_do_shortcode_tag` / `do_shortcode_tag` filters

### Events & Logging

#### EventDataCollector (priority: 135)

Monitors the firing of WordPress hooks (actions / filters).

- Real-time monitoring with the `all` hook
- Number of firings, unique hooks, listeners
- List of the top 20 hooks
- Detection of orphan hooks (fired without listeners)
- Number of listeners and estimated time per plugin, theme and core
- The indicator is the total hook time (the sum of the time until the next hook fires). Color: green (<1s), yellow (<2s), red (>=2s)

#### LoggerDataCollector (priority: 100)

Collects log messages, PHP errors, `error_log()` output and WordPress deprecation notices.

- Logs can be injected from outside with the `log()` method
- Receives application logs through the `DebugHandler` of the Logger component
- Receives PHP errors (`E_WARNING`, `E_DEPRECATED` and so on) through the `ErrorHandler` of the Logger component
- Captures `error_log()` output through `ErrorLogInterceptor` (read from a temporary file on `collect()`, received as the `error_log` channel of Logger)
- Captures WordPress deprecation notices directly with the `deprecated_function_run`, `deprecated_argument_run`, `deprecated_hook_run` and `doing_it_wrong_run` actions
- Deprecations are counted by the `context['_type'] === 'deprecation'` context
- Counts per log level and per channel. The first 200 entries are shown, with messages of up to 1000 bytes
- Keys in the context such as passwords, tokens and API keys are masked automatically
- Indicator color: red (any error or above), yellow (any deprecation), green (otherwise)
- `DebugServiceProvider` registers it only when `LoggerFactory` is already registered

### Communication

#### MailDataCollector (priority: 90)

Tracks emails sent with `wp_mail()`.

- Captures sending with the `wp_mail` filter
- Records the result with the `wp_mail_succeeded` / `wp_mail_failed` actions
- Masks the recipient addresses (To) (`u***@example.com`), and truncates the message body to 2000 characters
- Cc / Bcc / Reply-To, Content-Type, names and sizes of attachments
- Indicator color: green (all sent), yellow (any pending), red (any failed), default (no emails)

#### TranslationDataCollector (priority: 45)

Monitors the use of translations (i18n).

- Tracks translation lookups with the `gettext`, `gettext_with_context` and `ngettext` filters
- Monitors domain loading with the `load_textdomain` and `unload_textdomain` actions
- Detects untranslated strings (original === translation). The `default` domain is excluded
- Indicator color: red (>20 untranslated), yellow (>0 untranslated), green (0)

### Scheduling

#### SchedulerDataCollector (priority: 50)

Collects information about scheduled tasks.

- List of WP-Cron events
- Schedule interval, next run, overdue state, number of callbacks
- State of `DISABLE_WP_CRON` / `ALTERNATE_WP_CRON`
- Number of pending, failed and completed actions if Action Scheduler is available
- Indicator color: red (any overdue), yellow (50 or more), green (otherwise)

### Environment

#### EnvironmentDataCollector (priority: 50)

Collects details of the PHP / server environment.

- PHP version, SAPI, extensions
- Server software, OS
- PHP settings (`memory_limit`, `max_execution_time` and so on), state of OPcache
- Detection of the runtime (Lambda / ECS / Kubernetes / Docker / EC2)

### Development

#### DumpDataCollector (priority: 95)

Dumps the variables passed to `capture()` and shows them in the toolbar.

- Records a dump with the `capture(mixed ...$vars)` method. It is not connected to a `dump()` function automatically
- Records the file and line of the caller of the function that called `capture()`. It is meant to be called from a wrapper, such as your own `dump()` function
- Long output is truncated automatically (500 bytes for strings, 10000 bytes for arrays and objects)
- Indicator color: yellow (any dump — remove before production), default (0)

#### ContainerDataCollector (priority: 75)

Collects information about the services of the DI container.

- List of registered services (class, public / autowired / lazy, tags)
- Compiler passes, tagged services, container parameters (values are not masked)
- Uses the compile-time snapshot passed by `InjectContainerSnapshotPass`. It is empty if this pass is not registered

#### FeedDataCollector (priority: 65)

Collects information about RSS / Atom feeds.

- List of registered feeds
- URL and type of each feed

### Adapter

#### DebugBarPanelAdapter (priority: -100)

Converts third-party extension panels of the Debug Bar plugin to `DataCollectorInterface`.

- Gets the registered panels from the `debug_bar_panels` filter
- Collects the `title()` of each panel and the output of `render()`, passed through `wp_kses_post()`
- Without the Debug Bar plugin, panels that extend the bundled compatible class `Debug_Bar_Panel` can still be shown
- Not shown in the toolbar if there are no panels

## Creating a custom collector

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

With the DI container, register the class as a service. `RegisterDataCollectorsPass` finds `#[AsDataCollector]` and adds the collector to `Profile` in priority order. Without a dedicated panel renderer, the data is shown as a key / value table.
