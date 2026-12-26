# Debug: integration with Logger

English | [日本語](../../ja/components/debug/logger.md)

Shows the logs of the [Logger](../logger/README.md) component, PHP errors and the output of `error_log()` in the toolbar of [Debug](README.md).

## Enabling it

Register `LoggerServiceProvider` before `DebugServiceProvider`. Also register the `logger.debug` service that `ExceptionHandler` and `WpDieHandler` use.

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

To record PHP errors with Logger, get the `ErrorHandler` service. This calls `register()`. `boot()` of DebugPlugin does not get this service.

```php
$container->get(\WPPack\Component\Logger\ErrorHandler::class);
```

Without it, PHP errors still appear in the toolbar as output of `error_log()` if `log_errors` of PHP is on.

## Logs that are shown

| Log | Channel |
|---|---|
| Logs that the application writes with Logger | Channel of the logger |
| PHP errors | Name of the plugin or theme ([Choosing the channel](../logger/php-errors.md#choosing-the-channel)) |
| [Output of `error_log()`](../logger/error-log.md) | `error_log` |
| WordPress deprecation notices | `wordpress` |

`LoggerDataCollector` gets the WordPress deprecation notices from the `deprecated_function_run`, `deprecated_argument_run`, `deprecated_hook_run` and `doing_it_wrong_run` actions and records them at the `notice` level. They do not pass through Logger, so they appear only in the toolbar.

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

## What is registered

`DebugServiceProvider` does the following if `LoggerFactory` is registered.

1. Registers `DebugHandler` and adds it with `LoggerFactory::pushHandler()`
2. Registers `LoggerDataCollector` and `LoggerPanelRenderer`
3. Makes the creation of the `ErrorHandler` service call `register()`
4. Passes `ErrorLogInterceptor` to `LoggerDataCollector`
5. Passes the `logger.debug` service to `ExceptionHandler` and `WpDieHandler`
