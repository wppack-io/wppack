# MonologLogger component

English | [日本語](../../ja/components/logger/monolog-logger.md)

**Package:** `wppack/monolog-logger`
**Namespace:** `WPPack\Component\Logger\Bridge\Monolog\`
**Category:** Substrate (Observability)

The Monolog bridge of the Logger component. The front end of WPPack Logger (`LoggerFactory` + `Logger`) stays as it is, and only the backend is switched to Monolog through `MonologHandler` (an implementation of WPPack's `HandlerInterface`).

```
Application code → LoggerFactory::create('payment') → WPPack Logger
  → WPPack HandlerInterface chain:
      ├── MonologHandler → Monolog\Logger('payment') → StreamHandler, SlackHandler...
      └── DebugHandler → LoggerDataCollector → Toolbar (unchanged)
```

## Installation

```bash
composer require wppack/monolog-logger
```

## Architecture

### Handler approach

`MonologHandler` implements WPPack's `HandlerInterface` and delegates to `MonologLoggerFactory` internally. As a result:

- WPPack's `LoggerFactory` / `Logger` work as they are (DI resolution with the `#[LoggerChannel]` attribute keeps working too)
- It runs alongside other WPPack handlers such as `DebugHandler`
- The channel resolution pipeline of `ErrorHandler` works correctly

### MonologHandler

Implements WPPack's `HandlerInterface` and forwards log records to Monolog.

```php
use WPPack\Component\Logger\Bridge\Monolog\MonologHandler;
use WPPack\Component\Logger\Bridge\Monolog\MonologLoggerFactory;
use Monolog\Handler\StreamHandler;

$factory = new MonologLoggerFactory(
    defaultHandlers: [new StreamHandler('/path/to/app.log')],
);

$handler = new MonologHandler($factory, level: 'warning');
```

| Parameter | Type | Default | Description |
|-----------|---|----------|------|
| `$factory` | `MonologLoggerFactory` | — | Monolog logger factory |
| `$level` | `string` | `'debug'` | Minimum log level |

Behavior:
- Reads the channel from `_channel` in the context and gets the matching `Monolog\Logger`
- Removes the internal context keys of WPPack (`_channel`, `_file`, `_line`, `_type`, `_error_type`) before passing the context to Monolog
- Filters by level, so only logs at the given level or above are handled

## MonologLoggerFactory

`MonologLoggerFactory` is a factory that creates and caches Monolog logger instances. `MonologHandler` uses it internally.

### Constructor

```php
public function __construct(
    array $defaultHandlers = [],
    array $defaultProcessors = [],
)
```

| Parameter | Type | Description |
|-----------|---|------|
| `$defaultHandlers` | `HandlerInterface[]` | Monolog handlers added to the created loggers |
| `$defaultProcessors` | `ProcessorInterface[]` | Monolog processors added to the created loggers |

### Channel-based logging

```php
use Monolog\Handler\ErrorLogHandler as MonologErrorLogHandler;
use WPPack\Component\Logger\Bridge\Monolog\MonologLoggerFactory;

$factory = new MonologLoggerFactory(
    defaultHandlers: [new MonologErrorLogHandler()],
);

// Creates a Monolog\Logger per channel name (the same name returns the same instance)
$appLogger = $factory->create('app');
$securityLogger = $factory->create('security');
```

With `MonologHandler`, the channel name given to WPPack's `LoggerFactory` becomes the Monolog channel name.

## DI container integration

Use `MonologLoggerServiceProvider` together with `LoggerServiceProvider`. It replaces the handlers of `LoggerFactory` with `MonologHandler`:

```php
use WPPack\Component\DependencyInjection\ContainerBuilder;
use WPPack\Component\Logger\DependencyInjection\LoggerServiceProvider;
use WPPack\Component\Logger\Bridge\Monolog\DependencyInjection\MonologLoggerServiceProvider;
use Monolog\Handler\StreamHandler;
use Monolog\Handler\ErrorLogHandler as MonologErrorLogHandler;
use Monolog\Level;

$builder = new ContainerBuilder();

// Register WPPack Logger first
$builder->addServiceProvider(new LoggerServiceProvider());

// Add the Monolog bridge (replaces the handlers of LoggerFactory)
$builder->addServiceProvider(new MonologLoggerServiceProvider(
    handlers: [
        new MonologErrorLogHandler(level: Level::Warning),
        new StreamHandler('/path/to/app.log', Level::Debug),
    ],
    level: 'debug',
));

$container = $builder->compile();

// Returns the WPPack Logger (delegates to MonologHandler → Monolog)
$logger = $container->get(\Psr\Log\LoggerInterface::class);
$logger->info('Hello World');
```

Registering `MonologLoggerServiceProvider` while `LoggerFactory` is not registered throws `\LogicException`.

### ServiceProvider constructor

```php
public function __construct(
    array $handlers = [],
    array $processors = [],
    string $level = 'debug',
)
```

| Parameter | Type | Default | Description |
|-----------|---|----------|------|
| `$handlers` | `HandlerInterface[]` | `[]` | Monolog handlers |
| `$processors` | `ProcessorInterface[]` | `[]` | Monolog processors |
| `$level` | `string` | `'debug'` | Minimum log level of MonologHandler |

## Examples of Monolog handlers

You can use the many handlers that Monolog provides:

```php
use Monolog\Handler\ErrorLogHandler as MonologErrorLogHandler;
use Monolog\Handler\StreamHandler;
use Monolog\Handler\RotatingFileHandler;
use Monolog\Level;
use WPPack\Component\Logger\Bridge\Monolog\DependencyInjection\MonologLoggerServiceProvider;

// Write to PHP error_log()
$provider = new MonologLoggerServiceProvider(
    handlers: [new MonologErrorLogHandler()],
);

// Write to a file
$provider = new MonologLoggerServiceProvider(
    handlers: [new StreamHandler('/path/to/app.log')],
);

// Daily rotation
$provider = new MonologLoggerServiceProvider(
    handlers: [new RotatingFileHandler('/path/to/app.log', 14)],
);

// Combine several handlers
$provider = new MonologLoggerServiceProvider(
    handlers: [
        new MonologErrorLogHandler(level: Level::Warning),
        new StreamHandler('/path/to/app.log', Level::Debug),
    ],
);
```

## Main classes

| Class | Description |
|-------|------|
| `MonologHandler` | Implementation of WPPack's `HandlerInterface`. The bridge to Monolog |
| `MonologLoggerFactory` | Factory that creates Monolog logger instances |
| `DependencyInjection\MonologLoggerServiceProvider` | Service provider for the DI container |
