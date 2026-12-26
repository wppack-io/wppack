# Recording PHP errors

English | [日本語](../../ja/components/logger/php-errors.md)

`ErrorHandler` receives PHP warnings, notices, deprecations and so on through `set_error_handler()`, and records them as logs of [Logger](README.md).

```mermaid
flowchart LR
    error["PHP Error"] --> handler["ErrorHandler"] --> logger["Logger"]
    logger --> errorlog["ErrorLogHandler<br/>(level: 'warning')"] --> function["error_log()"]
    logger --> monolog["MonologHandler<br/>(level: 'debug')"] --> external["File / Slack / CloudWatch"]
```

The `level` of each handler decides what is recorded.

## Registering ErrorHandler

```php
use WPPack\Component\Logger\ErrorHandler;
use WPPack\Component\Logger\LoggerFactory;
use WPPack\Component\Logger\ChannelResolver\DefaultChannelResolver;
use WPPack\Component\Logger\Handler\ErrorLogHandler;

$factory = new LoggerFactory([new ErrorLogHandler()]);
$resolver = new DefaultChannelResolver();

$errorHandler = new ErrorHandler($factory, $resolver, captureAllErrors: true);
$errorHandler->register();
```

The `LoggerServiceProvider` of the DI container registers `ErrorHandler` as a service but does not call `register()`. To use it, call `$container->get(ErrorHandler::class)->register()`.

After registration, it works as follows.

- The standard error handling of PHP does not run. This includes `E_USER_ERROR`, so `trigger_error('...', E_USER_ERROR)` does not end the script.
- The error handler that was registered before is called too.
- Errors that occur while a log is written are not recorded but passed to the standard error handling of PHP.
- Fatal errors such as `E_ERROR` and `E_PARSE` are not covered by `set_error_handler()` and are not recorded.
- `register()` and `restore()` can be called more than once.

## Choosing which errors to record

Set `captureAllErrors` of `ErrorHandler`.

| Value | Behavior |
|---|---|
| `true` (default, recommended) | Passes all errors to Logger, regardless of `error_reporting()`. This includes errors suppressed with `@` |
| `false` | Errors excluded by `error_reporting()` and errors suppressed with `@` are not passed to Logger but to the standard error handling of PHP. PHP excludes them with the same setting, so they are not recorded anywhere |

`true` is the same behavior as `handleOnlyReportedErrors: false` in Monolog. A handler in PHP 8.0 or later cannot tell suppression with `@` from the `error_reporting()` setting, so both are included.

## Levels and context

PHP errors are recorded at the following levels.

| PHP error constant | PSR-3 level | `_type` context |
|---------------|-------------|---------------------|
| `E_DEPRECATED`, `E_USER_DEPRECATED` | `notice` | `deprecation` |
| `E_NOTICE`, `E_USER_NOTICE` | `notice` | — |
| `E_WARNING`, `E_USER_WARNING` | `warning` | — |
| `E_RECOVERABLE_ERROR` | `error` | — |
| Others (`E_USER_ERROR` and so on) | `warning` | — |

The logs have the following context.

| Key | Description |
|------|------|
| `_file` | Path of the file where the error occurred |
| `_line` | Line number where the error occurred |
| `_error_type` | Name of the PHP error constant (`E_WARNING` and so on; `E_UNKNOWN` for "Others" in the table above) |
| `_type` | `deprecation` (deprecation errors only) |

## Choosing the channel

`ChannelResolverInterface` chooses the channel name from the path of the file where the error occurred.

| Class | Channel name |
|---|---|
| `WordPressChannelResolver` | The name of the plugin or theme. Registered by `LoggerServiceProvider` |
| `DefaultChannelResolver` | A fixed name (default: `php`). It does not read the WordPress constants, so it can be used outside WordPress |

`WordPressChannelResolver` converts paths as follows.

| Path | Result |
|------|---------|
| `WP_PLUGIN_DIR/akismet/...` | `plugin:akismet` |
| `WPMU_PLUGIN_DIR/foo/...` | `plugin:foo` |
| `ABSPATH/wp-content/themes/twentytwentyfour/...` | `theme:twentytwentyfour` |
| `ABSPATH/wp-includes/...` or `ABSPATH/wp-admin/...` | `wordpress` |
| Anything else | `php` |

```php
use WPPack\Component\Logger\ChannelResolver\DefaultChannelResolver;
use WPPack\Component\Logger\ChannelResolver\WordPressChannelResolver;

$resolver = new WordPressChannelResolver();
$resolver->resolve(WP_PLUGIN_DIR . '/akismet/akismet.php'); // 'plugin:akismet'

$resolver = new DefaultChannelResolver('custom');
$resolver->resolve('/any/path'); // 'custom'
```

## Relation to the WordPress settings

With `captureAllErrors: true`, the errors that `ErrorHandler` receives do not depend on the value of `WP_DEBUG`. The WordPress settings correspond to those of Logger as follows.

| Purpose | WordPress setting | Logger setting |
|---|---|---|
| Show errors on screen | `WP_DEBUG_DISPLAY` (only if `WP_DEBUG` is `true`) | None (Logger does not display errors) |
| Record to a file | `WP_DEBUG_LOG` (only if `WP_DEBUG` is `true`) | `ErrorLogHandler` or `MonologHandler` |
| Change the recorded level | `error_reporting()` (by kind of error) | `level` of the handler |
| Record `E_DEPRECATED` | Set `WP_DEBUG` to `true` | `captureAllErrors: true` (does not depend on `WP_DEBUG`) |

### PHP settings changed by WordPress

`wp_debug_mode()` of WordPress (`wp-includes/load.php`) changes the PHP settings depending on `WP_DEBUG`. The following code is an excerpt of the main points.

```php
if ( WP_DEBUG ) {
    error_reporting( E_ALL );
    if ( WP_DEBUG_DISPLAY )
        ini_set( 'display_errors', 1 );
    elseif ( null !== WP_DEBUG_DISPLAY )
        ini_set( 'display_errors', 0 );
    if ( WP_DEBUG_LOG ) {
        ini_set( 'log_errors', 1 );
        ini_set( 'error_log', is_string( WP_DEBUG_LOG )
            ? WP_DEBUG_LOG : WP_CONTENT_DIR . '/debug.log' );
    }
} else {
    // Without notices (E_NOTICE) and deprecations (E_DEPRECATED)
    error_reporting( E_CORE_ERROR | E_CORE_WARNING | E_COMPILE_ERROR | E_ERROR | E_WARNING
        | E_PARSE | E_USER_ERROR | E_USER_WARNING | E_RECOVERABLE_ERROR );
}
```

| Setting | Default | If `WP_DEBUG` is `false` | If `WP_DEBUG` is `true` |
|---|---|---|---|
| `error_reporting()` | — | Errors and warnings only (without `E_NOTICE` and `E_DEPRECATED`) | `E_ALL` |
| `WP_DEBUG_LOG` | `false` | No effect | Records to `debug.log` if `true`, or to the given path if it is a string |
| `WP_DEBUG_DISPLAY` | `true` | No effect. `display_errors` keeps the value of php.ini | Changes `display_errors` |

### Where error_log() writes

`ErrorLogHandler` calls the `error_log()` function, and the PHP INI setting `error_log` decides where it writes. WordPress changes this setting with `ini_set()` depending on `WP_DEBUG_LOG`.

| Priority | Condition | Destination |
|---|---|---|
| 1 | `WP_DEBUG` is `true` and `WP_DEBUG_LOG` is a string | The given path |
| 2 | `WP_DEBUG` is `true` and `WP_DEBUG_LOG` is `true` | `wp-content/debug.log` |
| 3 | php.ini sets `error_log` | The path that is set |
| 4 | None of the above | The default of the SAPI (Apache error log, syslog and so on) |

### Errors that are not recorded

`wp_trigger_error()` of WordPress (6.4 or later) calls `trigger_error()` only if `WP_DEBUG` is `true`. If it is `false`, no PHP error occurs, so nothing is recorded even with `captureAllErrors: true`.

| Origin | If `WP_DEBUG` is `false` |
|---|---|
| `E_WARNING`, `E_DEPRECATED` and so on raised by PHP | Recorded |
| `trigger_error()` | Recorded |
| `wp_trigger_error()` | Not recorded (the `wp_trigger_error_always_run` action still fires) |
| WordPress deprecation notices such as `_deprecated_function()` | Not recorded (they use `wp_trigger_error()`) |

`wp_trigger_error()` accepts only `E_USER_*` levels. With `E_USER_ERROR` while `WP_DEBUG` is `true`, it throws a `WP_Exception` instead of calling `trigger_error()`.

The actions for WordPress deprecations (`deprecated_function_run` and so on) fire regardless of `WP_DEBUG`. To record them in production too, write to Logger from these actions. In development, the `LoggerDataCollector` of the Debug component listens to them and shows them in the toolbar. DebugPlugin is not loaded if `WP_DEBUG` is `false`.

## Configuring per environment

```php
use WPPack\Component\Logger\DependencyInjection\LoggerServiceProvider;

// Development: writes all levels to error_log()
// wp-config.php: WP_DEBUG=true, WP_DEBUG_LOG=true, WP_DEBUG_DISPLAY=false
new LoggerServiceProvider(level: 'debug');

// Staging: writes info and above
new LoggerServiceProvider(level: 'info');

// Production: writes warning and above (E_DEPRECATED, recorded as notice, is not written)
new LoggerServiceProvider(level: 'warning');
```

If you use the Debug component, set `WP_DEBUG_LOG` to `false`. See [Setting `WP_DEBUG_LOG`](error-log.md#setting-wp_debug_log) for the reason. With [Monolog](monolog-logger.md), you can record all levels to a file and write only `warning` and above to `error_log()`.
