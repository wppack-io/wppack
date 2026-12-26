# Debug data collectors

English | [日本語](../../ja/components/debug/collectors.md)

Data collectors gather information while a request is handled and pass it to the [toolbar](toolbar.md). This page describes what the built-in collectors collect and how to create your own.

## Creating a custom collector

Extend `AbstractDataCollector` and add the `#[AsDataCollector]` attribute. Only `getName()` and `collect()` have to be implemented.

```php
namespace App\Debug;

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

Register the class as a service in the DI container, and `RegisterDataCollectorsPass` finds it.

```php
$builder->register(ApiCallsDataCollector::class);
```

The collected data is shown in a panel as a table of keys and values. To change how it is shown, create a [panel renderer](toolbar.md#creating-a-custom-panel-renderer).

### AsDataCollector

| Argument | Type | Default | Description |
|---|---|---|---|
| `name` | `string` | (required) | Collector name. Use the same value as `getName()` |
| `priority` | `int` | `0` | Registration order. Collectors with higher values are registered first |

### DataCollectorInterface

The interface that every collector implements. "Default" is the implementation in `AbstractDataCollector`.

| Method | Default | Description |
|---|---|---|
| `getName(): string` | (must be implemented) | Unique name of the collector (for example `request`) |
| `collect(): void` | (must be implemented) | Collects the data. Called right before the toolbar, the error page or the intermediate page for redirects is output |
| `getData(): array` | `$this->data` | Returns the collected data |
| `getLabel(): string` | `ucfirst($this->getName())` | Returns the name shown in the toolbar |
| `getIndicatorValue(): string` | Empty string | Returns the value shown in the indicator. With an empty string, only the icon is shown |
| `getIndicatorColor(): string` | `default` | Returns the color of the indicator (`green`, `yellow`, `red`, `default`) |
| `reset(): void` | Empties `$this->data` | Removes the collected data |

## Built-in collectors

In descending order of priority. Collectors with "—" in the color column always use `default`.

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
| `RestDataCollector` | rest | 125 | — (icon only) | default(not a REST request) / green(REST request) |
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

For `DebugBarPanelAdapter` (name: `debug_bar_panel`, priority: -100), which shows Debug Bar extensions, see [Showing Debug Bar extensions](toolbar.md#showing-debug-bar-extensions).

## Collected data

### Time and memory

#### StopwatchDataCollector

Collects the total time since the start of the request (`$_SERVER['REQUEST_TIME_FLOAT']`), the time for each WordPress hook, and the completed events of the injected [Stopwatch](../stopwatch/README.md). The following hooks are measured.

| Screen | Hooks |
|---|---|
| Both | `muplugins_loaded`, `plugins_loaded`, `setup_theme`, `after_setup_theme`, `init`, `wp_loaded` |
| Front end | `wp`, `template_redirect`, `wp_head`, `wp_footer` |
| Admin | `admin_init`, `admin_menu`, `admin_enqueue_scripts`, `admin_head`, `admin_footer` |

Hooks that ran before the collector was created are not measured. The total time and its color are shown by the indicator of the `performance` panel.

#### MemoryDataCollector

Records the memory usage on `wp_loaded`, `template_redirect`, `wp_footer` and `shutdown`. Call `takeSnapshot()` to record the usage at any other point.

```php
use WPPack\Component\Debug\DataCollector\MemoryDataCollector;

$collector = new MemoryDataCollector();

$collector->takeSnapshot('before_heavy_operation');
// ... code to measure ...
$collector->takeSnapshot('after_heavy_operation');
```

The `wp_footer` record is taken at priority 9998, just before the toolbar is output (priority 9999). The `shutdown` record is taken after the output, so the toolbar at the bottom of the page does not show it. The color of the indicator depends on the ratio to the memory limit.

### Request and routing

#### RequestDataCollector

Collects information about the HTTP request and response.

- `$_SERVER`, `$_GET`, `$_POST` and `$_COOKIE`
- The status code from the `status_header` filter
- The response headers from the `wp_headers` filter
- Outgoing HTTP API calls from the `http_api_debug` action

Values such as passwords, tokens and API keys in `$_POST` and `$_COOKIE`, and request headers such as `Authorization` and `Cookie`, are masked. `$_GET` and response headers are not masked.

#### RouterDataCollector

Collects the rewrite rule, the template and the kind of query. Both classic themes and block themes are supported.

- The matched rewrite rule from the `parse_request` action
- The values of conditional tags such as `is_front_page()`, `is_singular()`, `is_archive()` and `is_404()`
- Classic themes: the template file from the `template_include` filter. The indicator shows the file name (for example `single.php`)
- Block themes: the template from `$_wp_current_template_id` (WordPress 6.4 or later) and `get_block_template()`, and the template parts it uses (slug, area, source). The indicator shows the slug (for example `single`)

#### RestDataCollector

Collects information about the REST API.

- Registered routes (namespace, methods, callbacks)
- For REST requests, the endpoint, parameters and authentication (`bearer`, `basic`, `nonce`, `cookie`, `none`)

The toolbar is not shown for REST requests, so the request information is only visible in the toolbar of an error page.

#### AjaxDataCollector

Collects information about `admin-ajax.php`.

- Actions registered on `wp_ajax_*` and `wp_ajax_nopriv_*`, and their callbacks
- Requests that the displayed page sends with `XMLHttpRequest` or `fetch` (action name, method, status, duration, size). The JavaScript of the toolbar records them and updates the number in the indicator

#### HttpClientDataCollector

Collects the requests sent with the HTTP API of WordPress.

- The start time recorded with the `pre_http_request` filter, and the response from the `http_api_debug` action
- The number of requests that took more than 1000 milliseconds

Sensitive request and response headers are masked. The indicator is `red` if there is a connection error or a 4xx or 5xx response.

### WordPress

#### WordPressDataCollector

Collects the WordPress environment.

- Version, environment type, whether it is a multisite
- The values of `WP_DEBUG`, `SAVEQUERIES`, `SCRIPT_DEBUG`, `WP_DEBUG_LOG`, `WP_DEBUG_DISPLAY` and `WP_CACHE`

#### PluginDataCollector

Collects information about active plugins.

- Name, version, load time, number of hooks and listeners, and number and time of queries per plugin (`SAVEQUERIES` is required to count queries)
- MU plugins, drop-ins, load order

#### ThemeDataCollector

Collects information about the active theme.

- Theme name, version, parent theme, whether it is a block theme
- Template file, template parts, body classes
- Setup time (`setup_theme` to `after_setup_theme`) and render time (`template_redirect` to `wp_footer`)

#### AdminDataCollector

Collects information about the admin screen. It collects nothing outside the admin.

- The current screen (ID, base, post type, taxonomy)
- The structure of the admin menu, and the top-level items of the admin bar

#### SecurityDataCollector

Collects information about the current user.

- The user, roles and capabilities from `wp_get_current_user()`. The email address is not masked
- The authentication method (`cookie`, `application_password`)
- The results of nonce verification from the `wp_verify_nonce` filter. WordPress core does not run this filter, so the count is 0 unless you run it yourself

#### WpErrorDataCollector

Records the `WP_Error` objects created during the request.

- The code, message, data, origin and stack trace from the `wp_error_added` action

Recording starts when `register()` is called. If the [drop-in](error-pages.md#errors-while-plugins-load) is installed, `WpErrorDataCollector::fromGlobal()` takes over its instance. `getOrigin(\WP_Error $error)` returns the file, line and arguments where the `WP_Error` was created.

### Database and cache

#### DatabaseDataCollector

Collects the WordPress query log. `SAVEQUERIES` has to be enabled. The Debug component does not define `SAVEQUERIES`.

- Queries from the `log_query_custom_data` filter, or from `$wpdb->queries` if that is not available
- Duplicate queries, and queries that took more than 100 milliseconds
- Suggestions for duplicate queries, slow queries and more than 50 queries

SQL and parameter values are not masked. What is recorded depends on the class of the database connection.

| Connection | SQL | Parameters |
|---|---|---|
| `WPPackWpdb` of WPPack | SQL with `?` placeholders | Shown below the SQL in the form `#1 string(4) 'post'` |
| Standard `wpdb` | SQL with the values embedded | None |

Duplicates are detected by the combination of SQL and parameters. The same SQL with different parameter values is not a duplicate.

#### CacheDataCollector

Collects information about the object cache and transients.

- The hit rate, from `getMetrics()` of `$wp_object_cache` if it exists, otherwise from `cache_hits` and `cache_misses`
- The name of the object cache drop-in, and the number of keys per group
- Transient operations from `set_transient`, `deleted_transient`, `set_site_transient` and `deleted_site_transient`

### Content

#### AssetDataCollector

Collects information about scripts and stylesheets.

- Assets registered in `$wp_scripts` and `$wp_styles`
- Enqueued handles, dependencies, versions

#### WidgetDataCollector

Collects information about widgets.

- The widgets of each sidebar from `wp_get_sidebars_widgets()`, without inactive widgets
- The render time of the sidebars, from `dynamic_sidebar_before` to `dynamic_sidebar_after`

#### ShortcodeDataCollector

Collects information about shortcodes.

- Shortcodes registered in `$shortcode_tags` and their callbacks
- Shortcodes used in the content of the current post
- The execution time, from `pre_do_shortcode_tag` to `do_shortcode_tag`

#### FeedDataCollector

Collects information about RSS and Atom feeds.

- URL and type of the registered feeds

### Hooks and logs

#### EventDataCollector

Records the actions and filters that run, with the `all` hook.

- Number of runs, unique hooks and listeners
- The top 20 hooks
- Hooks without listeners
- Number of listeners and estimated time per plugin, theme and WordPress core

The time in the indicator is the sum of the time from each hook to the next hook.

#### LoggerDataCollector

Collects logs, PHP errors, the output of `error_log()` and WordPress deprecation notices. See [Integration with Logger](logger.md) for where they come from. You can also add logs directly with the `log()` method.

- The number of logs per level and channel, and the number of deprecations (logs whose context has `deprecation` as `_type`)
- The first 200 logs, with messages of up to 1000 bytes

Values such as passwords, tokens and API keys in the context are masked. In the DI container, the collector is registered only if `LoggerFactory` is registered.

### Email, translation and schedules

#### MailDataCollector

Collects the emails sent with `wp_mail()`.

- The recipients, Cc, Bcc, Reply-To, Content-Type, body (up to 2000 characters), and names and sizes of attachments from the `wp_mail` filter
- The result from `wp_mail_succeeded` and `wp_mail_failed`

The recipient addresses (To) are masked in the form `u***@example.com`.

#### TranslationDataCollector

Collects how translations are used.

- Translation lookups from the `gettext`, `gettext_with_context` and `ngettext` filters
- Loading of text domains from the `load_textdomain` and `unload_textdomain` actions
- Untranslated strings, whose translation equals the original. The `default` domain is excluded

#### SchedulerDataCollector

Collects information about scheduled tasks.

- WP-Cron events (interval, next run, whether overdue, number of callbacks)
- The values of `DISABLE_WP_CRON` and `ALTERNATE_WP_CRON`
- The number of pending, failed and completed actions, if Action Scheduler is available

### Environment and development

#### EnvironmentDataCollector

Collects information about PHP and the server.

- PHP version, SAPI, extensions, state of OPcache, and settings such as `memory_limit` and `max_execution_time`
- Server software and OS
- Runtime (Lambda, ECS, Kubernetes, Docker, EC2)

#### DumpDataCollector

Shows the variables passed to `capture(mixed ...$vars)`. It is not connected to a `dump()` function.

- The variables. Strings are shown up to 500 bytes, arrays and objects up to 10000 bytes
- The file and line that called the function that calls `capture()`. It is meant to be called from a function such as your own `dump()`

#### ContainerDataCollector

Collects information about the DI container.

- Registered services (class, public, autowired, lazy, tags)
- Compiler passes, tagged services, parameters (values are not masked)

It is empty if [`InjectContainerSnapshotPass`](reference.md#compiler-passes) is not added.
