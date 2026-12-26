# Debug error pages

English | [日本語](../../ja/components/debug/error-pages.md)

What is shown for exceptions, `wp_die()`, fatal errors and redirects. See [Debug](README.md) for the setup.

| Class | Handles | Shows |
|---|---|---|
| `ExceptionHandler` | Uncaught exceptions | Error page |
| `WpDieHandler` | `wp_die()` | Error page or JSON |
| `FatalErrorHandler` | Fatal PHP errors | Error page |
| `RedirectHandler` | `wp_redirect()` | Intermediate page |

## Exceptions

`ExceptionHandler` receives uncaught exceptions through `set_exception_handler()` and shows an error page. The page contains the following.

- Class name, code and message of the exception
- Stack trace. Each frame shows the file, line, arguments and the code within 10 lines of the line
- Previous exceptions
- A button that copies the exception and stack trace as text
- The debug toolbar, if `ToolbarRenderer` and `Profile` are passed to the constructor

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

If `DebugConfig::isAccessAllowed()` is `false`, the exception goes to the previously registered exception handler. If there is none, the exception is rethrown.

## wp_die()

`WpDieHandler` replaces the handling through the following filters, depending on the kind of `wp_die()`.

| Filter | Response |
|---|---|
| `wp_die_handler` | Error page in the same form as for exceptions |
| `wp_die_ajax_handler` | JSON |
| `wp_die_json_handler` | JSON |

The JSON keys are `error`, `message`, `status`, `wp_error_codes`, `file` and `line`.

The error page shows the file and line that called `wp_die()`. If a `WP_Error` was passed, the page shows its error codes and data, and the place where the `WP_Error` was created as the previous exception.

The original handler is called if `DebugConfig::isAccessAllowed()` is `false`, and when `wp_send_json()` ends the request.

## Fatal errors

`FatalErrorHandler` detects `E_ERROR`, `E_PARSE`, `E_CORE_ERROR`, `E_COMPILE_ERROR` and `E_USER_ERROR` at shutdown and shows an error page. It is used in place of the `WP_Fatal_Error_Handler` of WordPress, which receives it as the return value of the `fatal-error-handler.php` drop-in.

## Redirects

`RedirectHandler` stops redirects with the `wp_redirect` filter (priority `PHP_INT_MAX`) and shows an intermediate page. You can inspect requests that are normally not visible, such as a form submission that ends in a redirect.

- The "Follow redirect" link goes to the target. Schemes other than `http` and `https` are not shown as links.
- If `ToolbarRenderer` and `Profile` are passed to the constructor, the intermediate page shows the toolbar.
- The intermediate page is not shown if `DebugConfig::shouldShowToolbar()` is `false`, or in a CLI such as WP-CLI.

## Errors while plugins load

The `fatal-error-handler.php` drop-in runs before `mu-plugins` are loaded. Exceptions thrown while plugins load or while the DI container is compiled are shown on the error page too.

```mermaid
%%{init: {"flowchart": {"wrappingWidth": 700}}}%%
flowchart TB
    dropin["fatal-error-handler.php<br/>registers ExceptionHandler and others without a DI container"]
    dropin --> load["mu-plugins and plugins are loaded, the DI container is compiled"]
    load --> boot["DebugPlugin::boot()<br/>replaces them with the handlers of the DI container"]
```

The drop-in registers the following.

| Class | How it is registered |
|---|---|
| `ExceptionHandler` | `set_exception_handler()`. Shows no toolbar |
| `WpErrorDataCollector` | `wp_error_added` action. It also records `WP_Error` objects created before the DI container starts |
| `ErrorLogInterceptor` | [Collects the output of `error_log()`](../logger/error-log.md) if `wppack/logger` is available |
| `FatalErrorHandler` | Return value of the drop-in |

The drop-in runs only if `WP_DEBUG` is `true`. At this stage, only the IP address (`127.0.0.1` and `::1`) is checked, not the role.

## Getting information from an exception

The `FlattenException` used by the error page converts an exception into information for display.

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
