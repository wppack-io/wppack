# Collecting error_log()

English | [日本語](../../ja/components/logger/error-log.md)

The output of `error_log()` calls made directly by WordPress core and plugins does not pass through [Logger](README.md). `ErrorLogInterceptor` collects this output and passes it to listeners. The toolbar of the Debug component uses it to show the output of `error_log()`.

## Using it

```php
use WPPack\Component\Logger\ErrorLogInterceptor;

$interceptor = ErrorLogInterceptor::create(); // Returns the existing instance if there is one
$interceptor->register();

$interceptor->addListener(function (string $level, string $message): void {
    // $level: 'debug', 'notice', 'warning', 'critical'
});

$interceptor->collect(); // Reads the output and passes it to the listeners
```

`setLoggerFactory(LoggerFactory $loggerFactory)` adds a listener that passes the collected output to the logger of the `error_log` channel. `LoggerServiceProvider` registers the service with this already set.

Lines written by `ErrorLogHandler` are collected too. Together with `setLoggerFactory()`, the same log is recorded both in its original channel and in the `error_log` channel.

## How the output is collected

```mermaid
%%{init: {"flowchart": {"wrappingWidth": 700}}}%%
flowchart TB
    register["register()<br/>creates a temporary file and points the INI setting error_log to it"]
    register --> write["The output of error_log() goes to the temporary file"]
    write --> collect["collect()<br/>appends the content to the original log and passes it to the listeners"]
    collect --> restore["restore()<br/>restores the INI setting and deletes the temporary file"]
```

- `register()` also registers a shutdown function that runs `collect()` and `restore()` at the end of the request.
- The output reaches the original log (`debug.log` or the error log of the server) when `collect()` runs, not when `error_log()` is called.
- Each request creates its own temporary file, so the output of concurrent requests is not included.

## Detecting the level

The PHP error format (`[timestamp] PHP Warning: ...`) is parsed and converted to the following levels. Output of several lines, such as stack traces, is supported too.

| Output | Level |
|---|---|
| `Fatal error`, `Parse error` | `critical` |
| `Warning` | `warning` |
| `Notice`, `Deprecated`, `Strict Standards` | `notice` |
| Anything else | `debug` |

## When it is registered

The `fatal-error-handler.php` drop-in of the Debug component calls `register()` early in the WordPress boot process. `ErrorLogInterceptor` is a singleton, so that the DI container uses the same instance.

```mermaid
%%{init: {"flowchart": {"wrappingWidth": 700}}}%%
flowchart TB
    dropin["fatal-error-handler.php<br/>register()"]
    dropin --> debug["wp_debug_mode()<br/>overwrites the INI setting error_log if WP_DEBUG_LOG is enabled"]
    debug --> mu["muplugins_loaded<br/>register() is called again"]
    mu --> plugins["network_plugin_loaded, plugins_loaded<br/>register() is called again"]
```

Without the drop-in, `register()` is called when the container creates the service registered by `LoggerServiceProvider`. Using the toolbar of the Debug component creates this service.

## Setting WP_DEBUG_LOG

If `WP_DEBUG_LOG` is `true`, `wp_debug_mode()` overwrites the INI setting, so the output until the second registration on `muplugins_loaded` is not collected and goes to `debug.log`. To collect from the start, set `WP_DEBUG_LOG` to `false`.

```php
// wp-config.php
define('WP_DEBUG', true);
define('WP_DEBUG_LOG', false);
define('WP_DEBUG_DISPLAY', false);
```

In this case, the original log that receives the collected output is the file set in `error_log` of php.ini, or the error log of the server.
