# Monolog

English | [日本語](../../ja/components/logger/monolog-logger.md)

A package that writes the logs of [Logger](README.md) with Monolog. You keep using `Logger` and `LoggerFactory`, and add `MonologHandler` as a handler. Injection with `#[LoggerChannel]` and other handlers work alongside it.

```mermaid
flowchart LR
    factory["LoggerFactory::create('payment')"] --> logger["Logger"]
    logger --> handler["MonologHandler"] --> monolog["Monolog\Logger('payment')"] --> output["StreamHandler, SlackHandler ..."]
    logger --> debug["DebugHandler"] --> toolbar["Debug Toolbar"]
```

## Installation

```bash
composer require wppack/monolog-logger
```

## Writing with Monolog

```php
use WPPack\Component\Logger\Bridge\Monolog\MonologHandler;
use WPPack\Component\Logger\Bridge\Monolog\MonologLoggerFactory;
use WPPack\Component\Logger\LoggerFactory;
use Monolog\Handler\StreamHandler;

$monologFactory = new MonologLoggerFactory(
    defaultHandlers: [new StreamHandler('/path/to/app.log')],
);

$handler = new MonologHandler($monologFactory);
$loggerFactory = new LoggerFactory(defaultHandlers: [$handler]);

$logger = $loggerFactory->create('app');
$logger->info('Monolog is working');
```

The channel name given to `LoggerFactory` becomes the channel name in Monolog.

## Using the DI container

Add `MonologLoggerServiceProvider` after `LoggerServiceProvider`. The handler of `LoggerFactory` is replaced with `MonologHandler`.

```php
use Monolog\Handler\ErrorLogHandler as MonologErrorLogHandler;
use Monolog\Handler\StreamHandler;
use Monolog\Level;
use Psr\Log\LoggerInterface;
use WPPack\Component\DependencyInjection\ContainerBuilder;
use WPPack\Component\Logger\Bridge\Monolog\DependencyInjection\MonologLoggerServiceProvider;
use WPPack\Component\Logger\DependencyInjection\LoggerServiceProvider;

$builder = new ContainerBuilder();
$builder->addServiceProvider(new LoggerServiceProvider());
$builder->addServiceProvider(new MonologLoggerServiceProvider(
    handlers: [
        new MonologErrorLogHandler(level: Level::Warning),
        new StreamHandler('/path/to/app.log', Level::Debug),
    ],
));

$container = $builder->compile();

$logger = $container->get(LoggerInterface::class);
$logger->info('Hello World');
```

| Parameter | Type | Default | Description |
|-----------|---|----------|------|
| `$handlers` | `HandlerInterface[]` | `[]` | Monolog handlers |
| `$processors` | `ProcessorInterface[]` | `[]` | Monolog processors |
| `$level` | `string` | `'debug'` | Minimum log level of MonologHandler |

If `LoggerFactory` is not registered, a `\LogicException` is thrown.

## Examples of destinations

```php
use Monolog\Handler\ErrorLogHandler as MonologErrorLogHandler;
use Monolog\Handler\RotatingFileHandler;
use Monolog\Handler\StreamHandler;

new MonologErrorLogHandler();                    // error_log() of PHP
new StreamHandler('/path/to/app.log');           // A file
new RotatingFileHandler('/path/to/app.log', 14); // One file per day (keeps up to 14)
```

## Reference

### MonologHandler

| Argument | Type | Default | Description |
|---|---|---|---|
| `$factory` | `MonologLoggerFactory` | (required) | The factory that creates the Monolog loggers |
| `$level` | `string` | `'debug'` | Minimum level to write |

The context keys that WPPack uses internally (`_channel`, `_file`, `_line`, `_type`, `_error_type`) are removed before the context is passed to Monolog.

### MonologLoggerFactory

Creates a `Monolog\Logger` for each channel name. It returns the same instance for the same name.

| Argument | Type | Default | Description |
|---|---|---|---|
| `$defaultHandlers` | `HandlerInterface[]` | `[]` | Monolog handlers added to the created loggers |
| `$defaultProcessors` | `ProcessorInterface[]` | `[]` | Monolog processors added to the created loggers |
