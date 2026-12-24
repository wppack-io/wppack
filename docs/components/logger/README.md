# Logger component

English | [日本語](../../ja/components/logger/README.md)

**Package:** `wppack/logger`
**Namespace:** `WPPack\Component\Logger\`
**Category:** Substrate (Observability)

This component wraps the `error_log()` / debug log of WordPress in a PSR-3 compliant interface. It works together with the `WP_DEBUG_LOG` setting, and provides logging with structured context, channel-based separation of logs, and WordPress integration.

## Installation

```bash
composer require wppack/logger
```

## Basic concepts

### Before (traditional WordPress)

```php
error_log('User login failed for: ' . $username);
error_log('API request failed: ' . print_r($response, true));

if (WP_DEBUG_LOG) {
    error_log('[' . date('Y-m-d H:i:s') . '] Payment processed: $' . $amount);
}
```

### After (WPPack)

```php
use Psr\Log\LoggerInterface;

final class PaymentService
{
    public function __construct(
        private readonly PaymentGateway $gateway,
        private readonly LoggerInterface $logger,
    ) {}

    public function processPayment(array $data): bool
    {
        $this->logger->info('Processing payment', [
            'amount' => $data['amount'],
            'currency' => $data['currency'],
            'customer_id' => $data['customer_id'],
        ]);

        try {
            $result = $this->gateway->charge($data);

            $this->logger->info('Payment successful', [
                'transaction_id' => $result->id,
                'amount' => $data['amount'],
            ]);

            return true;
        } catch (\Exception $e) {
            $this->logger->error('Payment failed', [
                'error' => $e->getMessage(),
                'code' => $e->getCode(),
                'amount' => $data['amount'],
            ]);

            return false;
        }
    }
}
```

## PSR-3 log levels

The levels follow the severity levels of RFC 5424:

```php
use WPPack\Component\Logger\Logger;
use WPPack\Component\Logger\Handler\ErrorLogHandler;

$logger = new Logger('app');
$logger->pushHandler(new ErrorLogHandler());

$logger->emergency('System is unusable');
$logger->alert('Action must be taken immediately');
$logger->critical('Critical conditions');
$logger->error('Runtime errors');
$logger->warning('Exceptional occurrences that are not errors');
$logger->notice('Normal but significant events');
$logger->info('Interesting events');
$logger->debug('Detailed debug information');

// Log with context
$logger->info('User logged in', [
    'user_id' => $user->ID,
    'ip' => $_SERVER['REMOTE_ADDR'],
]);

// Log with placeholders
$logger->info('User {username} logged in from {ip}', [
    'username' => $user->user_login,
    'ip' => $_SERVER['REMOTE_ADDR'],
]);
```

Only strings and `Stringable` values replace placeholders. Convert integers and other values to strings before passing them. The values that were used for replacement also stay in the context.

Passing any other level to `log()` throws `WPPack\Component\Logger\Exception\InvalidArgumentException`.

## Channel-based logging

Logs can be organized into different channels. Every channel writes to the WordPress debug log (`error_log()`), but the channel name is added as a prefix, which makes it easy to sort and filter the logs:

```php
use WPPack\Component\Logger\LoggerFactory;

final class LoggingService
{
    public function __construct(
        private readonly LoggerFactory $factory,
    ) {}

    public function createLoggers(): array
    {
        return [
            'app' => $this->factory->create('app'),
            'security' => $this->factory->create('security'),
            'api' => $this->factory->create('api'),
            'performance' => $this->factory->create('performance'),
        ];
    }
}

// Use different channels
$loggers['security']->warning('Failed login attempt', [
    'username' => $username,
    'ip' => $_SERVER['REMOTE_ADDR'],
]);
// Example output: [security.WARNING] Failed login attempt {"username":"admin","ip":"192.168.1.1"}

$loggers['api']->info('API request', [
    'endpoint' => $endpoint,
    'method' => $_SERVER['REQUEST_METHOD'],
    'duration' => $duration,
]);

$loggers['performance']->debug('Slow query detected', [
    'query' => $sql,
    'duration' => $executionTime,
]);
```

## ErrorLog handler

A handler that writes to `error_log()` / `WP_DEBUG_LOG` of WordPress:

```php
use WPPack\Component\Logger\Handler\ErrorLogHandler;

$handler = new ErrorLogHandler(level: 'warning');
$logger->pushHandler($handler);
```

### Setting the minimum log level

Set a log level to suppress logs you do not need:

```php
use WPPack\Component\Logger\Logger;
use WPPack\Component\Logger\Handler\ErrorLogHandler;

$logger = new Logger('app');

// Only warning and above go to error_log()
$logger->pushHandler(new ErrorLogHandler(level: 'warning'));

$logger->debug('This will not be logged');   // Not written
$logger->info('This will not be logged');    // Not written
$logger->warning('This will be logged');     // Written
$logger->error('This will be logged');       // Written
```

## WordPress integration

### Working with the WP_DEBUG setting

`Logger` does not read `WP_DEBUG` by itself. To change the minimum level depending on the setting, choose it when you create the handler (`Logger` is `final`, so it cannot be extended):

```php
use WPPack\Component\Logger\Handler\ErrorLogHandler;
use WPPack\Component\Logger\LoggerFactory;

// All levels in debug mode, otherwise only warning and above
$level = defined('WP_DEBUG') && WP_DEBUG ? 'debug' : 'warning';

$factory = new LoggerFactory([new ErrorLogHandler(level: $level)]);
$logger = $factory->create('app');
```

`ErrorLogHandler` only calls `error_log()`, so the output goes to `wp-content/debug.log` if `WP_DEBUG` and `WP_DEBUG_LOG` are enabled.

### Configuration per environment

```php
use WPPack\Component\Logger\Handler\ErrorLogHandler;
use WPPack\Component\Logger\LoggerFactory;

$level = match (wp_get_environment_type()) {
    'local', 'development' => 'debug',
    'staging' => 'info',
    default => 'warning', // production
};

$factory = new LoggerFactory([new ErrorLogHandler(level: $level)]);
```

## Logging with context

Adds persistent context to log entries. `withContext()` is a method of `Logger`; it is not part of `LoggerInterface` in PSR-3:

```php
use WPPack\Component\Logger\Context\LoggerContext;
use WPPack\Component\Logger\Logger;

final class OrderService
{
    public function __construct(
        private readonly Logger $logger,
    ) {}

    public function processOrder(Order $order): void
    {
        $context = new LoggerContext([
            'order_id' => $order->id,
            'customer_id' => $order->customerId,
            'order_total' => $order->total,
        ]);

        $this->logger->withContext($context);

        // All logs from here on contain the order context
        $this->logger->info('Starting order processing');
        $this->validateOrder($order);
        $this->chargePayment($order);
        $this->logger->info('Order processing completed');
    }
}
```

`withContext()` does not return a new logger. It adds the context to the logger itself. `LoggerFactory` returns the same instance for the same channel name, so the added context is also included in the logs of other code that uses that channel.

## Conditional logging

```php
// Choose the log level by environment
if (wp_get_environment_type() === 'production') {
    $logger->pushHandler(new ErrorLogHandler(level: 'error'));
} else {
    $logger->pushHandler(new ErrorLogHandler(level: 'debug'));
}
```

## Testing

```php
use PHPUnit\Framework\TestCase;
use WPPack\Component\Logger\Logger;
use WPPack\Component\Logger\Test\TestHandler;

class PaymentServiceTest extends TestCase
{
    private TestHandler $testHandler;
    private PaymentService $service;

    protected function setUp(): void
    {
        $logger = new Logger('test');
        $this->testHandler = new TestHandler();
        $logger->pushHandler($this->testHandler);

        $gateway = $this->createStub(PaymentGateway::class);
        $gateway->method('charge')->willReturnCallback(
            fn (array $data): object => $data['amount'] > 0
                ? (object) ['id' => 'tx_1']
                : throw new \RuntimeException('Invalid amount'),
        );

        $this->service = new PaymentService($gateway, $logger);
    }

    public function testLogsPaymentSuccess(): void
    {
        $this->service->processPayment([
            'amount' => 100,
            'currency' => 'USD',
            'customer_id' => 1,
        ]);

        $this->assertTrue($this->testHandler->hasInfo('Payment successful'));
        $this->assertTrue($this->testHandler->hasInfoThatContains(
            'Payment successful',
            ['amount' => 100],
        ));
    }

    public function testLogsPaymentError(): void
    {
        $this->service->processPayment([
            'amount' => -1,
            'currency' => 'USD',
            'customer_id' => 1,
        ]);

        $this->assertTrue($this->testHandler->hasError('Payment failed'));
    }
}
```

For each level, `TestHandler` has `has{Level}()` (exact match of the message) and `has{Level}ThatContains()` (partial match plus context). `getRecords()` returns all records and `reset()` clears them.

## DI container integration

Together with `wppack/dependency-injection`, channel-based loggers can be injected automatically.

### Basic setup

```php
use WPPack\Component\DependencyInjection\ContainerBuilder;
use WPPack\Component\DependencyInjection\Reference;
use WPPack\Component\Logger\LoggerFactory;
use WPPack\Component\Logger\Handler\ErrorLogHandler;
use WPPack\Component\Logger\DependencyInjection\RegisterLoggerPass;
use Psr\Log\LoggerInterface;

$builder = new ContainerBuilder();

// Register LoggerFactory with a default handler
$builder->register(LoggerFactory::class)
    ->addArgument([new ErrorLogHandler()]);

// Default logger (channel: 'app')
$builder->register(LoggerInterface::class)
    ->setFactory([new Reference(LoggerFactory::class), 'create'])
    ->setArgument(0, 'app');

// Resolve the #[LoggerChannel] attribute automatically
$builder->addCompilerPass(new RegisterLoggerPass());
```

`LoggerServiceProvider` registers `LoggerFactory`, `LoggerInterface`, `ErrorLogHandler`, `WordPressChannelResolver`, `ErrorHandler` and `ErrorLogInterceptor` at once. Add `RegisterLoggerPass` separately:

```php
use WPPack\Component\Logger\DependencyInjection\LoggerServiceProvider;

$builder->addServiceProvider(new LoggerServiceProvider(
    defaultChannel: 'app',   // Channel of LoggerInterface
    level: 'debug',          // Minimum level of ErrorLogHandler
    captureAllErrors: true,  // Passed to ErrorHandler
));
```

### Channel injection

Put the `#[LoggerChannel]` attribute on a `LoggerInterface` parameter of a constructor, and `RegisterLoggerPass` injects the logger for that channel:

```php
use Psr\Log\LoggerInterface;
use WPPack\Component\Logger\Attribute\LoggerChannel;

final class PaymentService
{
    public function __construct(
        #[LoggerChannel('payment')]
        private readonly LoggerInterface $logger,
    ) {}
}

final class SecurityService
{
    public function __construct(
        #[LoggerChannel('security')]
        private readonly LoggerInterface $logger,
    ) {}
}

// PaymentService gets the logger with channel='payment'
// SecurityService gets the logger with channel='security'
```

### Switching to Monolog

Add the `MonologHandler` of the `wppack/monolog-logger` package (an implementation of WPPack's `HandlerInterface`) as a handler of `LoggerFactory` to switch only the backend to Monolog. The `LoggerFactory` / `Logger` of WPPack stay in place, so DI integration such as `#[LoggerChannel]` keeps working:

```bash
composer require wppack/monolog-logger
```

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

#### Integration with the DI container

Use `LoggerServiceProvider` and `MonologLoggerServiceProvider` together. `MonologLoggerServiceProvider` replaces the handlers of `LoggerFactory` with `MonologHandler`:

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

## PHP error capture (ErrorHandler)

`ErrorHandler` uses PHP's `set_error_handler()` to convert warnings, deprecations, notices and so on into PSR-3 logs.

```php
use WPPack\Component\Logger\ErrorHandler;
use WPPack\Component\Logger\LoggerFactory;
use WPPack\Component\Logger\ChannelResolver\DefaultChannelResolver;
use WPPack\Component\Logger\Handler\ErrorLogHandler;

$factory = new LoggerFactory([new ErrorLogHandler()]);
$resolver = new DefaultChannelResolver();

$errorHandler = new ErrorHandler($factory, $resolver, captureAllErrors: true);
$errorHandler->register();
// PHP errors from here on go through Logger (the standard PHP handler is stopped)
// E_WARNING      → warning
// E_NOTICE       → notice
// E_DEPRECATED   → notice + context['_type' => 'deprecation']
// E_RECOVERABLE_ERROR → error
```

`LoggerServiceProvider` only registers `ErrorHandler` as a service and does not call `register()`. To use it, call `$container->get(ErrorHandler::class)->register()`.

### Features

- **`captureAllErrors` mode** — `true` (default) captures all PHP errors. It ignores `error_reporting()` and also sends errors suppressed with `@` to Logger. Equivalent to `handleOnlyReportedErrors: false` in Monolog
- **Stops the standard PHP handler** — `return true` stops PHP's built-in error handling. This prevents duplicate output and makes Logger the only logging pipeline
- **Re-entrancy protection** — errors that occur while a log is written are not sent to Logger but left to the standard PHP handler, so there is no infinite loop
- **Previous handler chain** — also calls the handler that was set before `register()`
- **Idempotent** — `register()` / `restore()` can safely be called more than once

### errno → PSR-3 mapping

| PHP error constant | PSR-3 level | `_type` context |
|---------------|-------------|---------------------|
| `E_DEPRECATED`, `E_USER_DEPRECATED` | `notice` | `deprecation` |
| `E_NOTICE`, `E_USER_NOTICE` | `notice` | — |
| `E_WARNING`, `E_USER_WARNING` | `warning` | — |
| `E_RECOVERABLE_ERROR` | `error` | — |
| Others (`E_USER_ERROR` and so on) | `warning` | — |

The standard PHP handler is stopped for `E_USER_ERROR` too, so after `register()`, `trigger_error('...', E_USER_ERROR)` does not end the script. Fatal errors such as `E_ERROR` and `E_PARSE` are not covered by `set_error_handler()` and are not captured.

### Context

The log entries created by ErrorHandler contain the following context:

| Key | Description |
|------|------|
| `_file` | Path of the file where the error occurred |
| `_line` | Line number where the error occurred |
| `_error_type` | Name of the PHP error constant (`E_WARNING` and so on; `E_UNKNOWN` for "Others" in the table above) |
| `_type` | `deprecation` (deprecation errors only) |

## Collecting logs in WordPress

### How the PHP error settings of WordPress work

WordPress core (`wp_debug_mode()` in `wp-includes/load.php`) changes the error-related settings of PHP depending on the value of `WP_DEBUG` (excerpt of the main points):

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

#### Dependencies between the settings

| Constant | Default | With WP_DEBUG=false | With WP_DEBUG=true |
|------|----------|------------------|-----------------|
| `error_reporting` | — | Errors and warnings only (without `E_NOTICE` and `E_DEPRECATED`) | `E_ALL` |
| `WP_DEBUG_LOG` | `false` | **No effect** (outside the if block) | `true`: `debug.log`, string: the given path |
| `WP_DEBUG_DISPLAY` | `true` | **No effect** (outside the if block) | Controls `display_errors` |

Key points:

- `WP_DEBUG_LOG` and `WP_DEBUG_DISPLAY` are handled only **inside the if block** for `WP_DEBUG=true`
- With `WP_DEBUG=false`, setting these constants does not change the behavior of PHP
- WordPress sets `display_errors` only with `WP_DEBUG=true`. With `WP_DEBUG=false`, the default of php.ini applies

#### Where `error_log()` writes

| Priority | Condition | Destination |
|---------|------|--------|
| 1 | `WP_DEBUG=true` + a string path in `WP_DEBUG_LOG` | The given path |
| 2 | `WP_DEBUG=true` + `WP_DEBUG_LOG=true` | `wp-content/debug.log` |
| 3 | `error_log` directive in php.ini | The given path |
| 4 | None of the above | SAPI default (Apache error log, syslog and so on) |

### Modern approach: send all errors to Logger, let handlers decide what to record

The WordPress settings (`WP_DEBUG` / `error_reporting`) control the built-in display and logging of errors in PHP. The `ErrorHandler` of Logger stops the standard PHP handler with `return true`, and Logger becomes the only logging pipeline:

```
PHP Error
  └─→ ErrorHandler (return true → standard PHP handler stopped)
       └─→ Logger → Handler chain
            ├── ErrorLogHandler(level: 'warning')  → error_log()
            ├── MonologHandler(level: 'debug')     → file/Slack/CloudWatch
            └── DebugHandler                       → toolbar
```

Comparison with the traditional WordPress mechanism (the standard PHP handler):

```
PHP Error
  ├── Standard PHP: filtered by error_reporting() → error_log() / display_errors
  │   └── WP_DEBUG=false → E_NOTICE / E_DEPRECATED are not recorded
  │   └── filtering by error_reporting only (no control of the destination per environment)
  │
  └── Logger ErrorHandler: captures all errors → Handler chain
      └── each handler decides on its own with isHandling(level)
      └── production: only warning+ to error_log, development: all levels
      └── several destinations, controlled independently by handlers
```

### The `captureAllErrors` parameter of ErrorHandler

| Parameter | Default | Description |
|-----------|----------|------|
| `captureAllErrors` | `true` | Captures all PHP errors (ignores `error_reporting()`) |

**`captureAllErrors: true` (default, recommended):**

- All PHP errors reach Logger (regardless of the `WP_DEBUG` setting)
- The `@` suppression operator is ignored too (in PHP 8.0+, a handler cannot tell `@` from the global `error_reporting()`. Same design as `handleOnlyReportedErrors: false` in Monolog)
- The `level` parameter of the handlers controls what is recorded

**`captureAllErrors: false`:**

- Respects the `error_reporting()` mask
- Errors excluded by `error_reporting()` and errors suppressed with `@` are not sent to Logger but passed to the standard PHP handler. PHP excludes them with the same mask, so note that they are not recorded anywhere

### `error_log` — the function and the INI setting

`error_log` is both a PHP function and an INI setting, which are easy to confuse:

| | `error_log()` function | `error_log` INI setting |
|---|---|---|
| Role | Writes a message to the log | Sets the destination of the `error_log()` function |
| Where it is set | — | php.ini / `ini_set()` |
| Default | — | SAPI default (Apache error log, syslog and so on) |

```mermaid
flowchart TB
    n1["error_log('Something happened')<br/>(function call)"]
    n2["Reads the error_log INI setting<br/>(where to write)"]
    n1 --> n2
    n3["Writes to /var/log/php-errors.log<br/>(the actual destination)"]
    n2 --> n3
```

With `WP_DEBUG_LOG=true`, WordPress runs `ini_set('error_log', WP_CONTENT_DIR . '/debug.log')` to change the INI setting. This makes `debug.log` the destination of the `error_log()` function.

ErrorLogHandler calls the `error_log()` **function**. The destination follows the `error_log` **INI setting**:

```php
// ErrorLogHandler::handle()
error_log(sprintf('[%s.%s] %s', $channel, strtoupper($level), $message));
// → written to the file given by the error_log INI setting
```

### `wp_trigger_error()` — the error function of WordPress 6.4+

```php
wp_trigger_error(
    string $function_name,
    string $message,
    int $error_level = E_USER_NOTICE
): void
```

This is the WordPress wrapper of `trigger_error()`. It calls `trigger_error()` only with `WP_DEBUG=true`:

| | `trigger_error()` | `wp_trigger_error()` |
|---|---|---|
| With `WP_DEBUG=false` | Raises the error | **Does not raise the error** (the `wp_trigger_error_always_run` action still fires) |
| With `WP_DEBUG=true` | Raises the error | Calls `trigger_error()` (throws `WP_Exception` for `E_USER_ERROR`) |
| Error level | Any | `E_USER_*` only |

**Important**: with `WP_DEBUG=false`, `wp_trigger_error()` does not call `trigger_error()` at all, so not even `captureAllErrors: true` of ErrorHandler can capture it. This is a different matter from filtering by `error_reporting()`:

| Kind of error | WP_DEBUG=false + captureAllErrors: true |
|-----------|---------------------------------------|
| Native PHP `E_DEPRECATED` | **Captured** (PHP raises it → ErrorHandler catches it) |
| `trigger_error('...', E_USER_DEPRECATED)` | **Captured** (PHP raises it → ErrorHandler catches it) |
| `wp_trigger_error('...', '...', E_USER_DEPRECATED)` | **Not captured** (`trigger_error()` itself is not called) |
| WordPress `_deprecated_function()` and so on | Goes through `wp_trigger_error()` → **not captured** |

The deprecation notices of WordPress (`_deprecated_function()` and so on) are raised through `wp_trigger_error()`, so ErrorHandler cannot capture them in a production environment with `WP_DEBUG=false`. The deprecation hooks (`deprecated_function_run` and so on) fire regardless of `WP_DEBUG`, so hook these actions and write to Logger if you want to record them in production too. In development environments, the `LoggerDataCollector` of the Debug component listens to these hooks directly and shows them in the toolbar (DebugPlugin is not loaded with `WP_DEBUG=false`).

### Automatic capture vs manual logging

| Method | Target | With WP_DEBUG=false | Channel |
|------|------|------------------|----------|
| ErrorHandler (automatic) | Native PHP errors: `E_WARNING`, `E_DEPRECATED` and so on | Captured with `captureAllErrors: true` | Resolved by `WordPressChannelResolver` |
| ErrorHandler (automatic) | User errors from `trigger_error()` | Captured with `captureAllErrors: true` | Same as above |
| ErrorHandler (automatic) | Errors from `wp_trigger_error()` | **Not captured** (the function does not raise them) | — |
| LoggerDataCollector (automatic, toolbar only) | WordPress deprecation hooks (`deprecated_function_run` and so on) | **Not captured** (DebugPlugin is not loaded) | `wordpress` |
| Manual logging | Application events | Always possible | Any, with `$logger->info(...)` |

### Recommended settings per environment

```php
use WPPack\Component\Logger\DependencyInjection\LoggerServiceProvider;

// === Development ===
new LoggerServiceProvider(
    level: 'debug',              // ErrorLogHandler: all levels to error_log()
    captureAllErrors: true,      // Capture all PHP errors
);
// wp-config.php: WP_DEBUG=true, WP_DEBUG_LOG=true, WP_DEBUG_DISPLAY=false
// With the Debug component, use WP_DEBUG_LOG=false (see "Relation to WP_DEBUG_LOG" below)

// === Staging ===
new LoggerServiceProvider(
    level: 'info',               // ErrorLogHandler: info and above to error_log()
    captureAllErrors: true,      // Capture all PHP errors
);

// === Production ===
new LoggerServiceProvider(
    level: 'warning',            // ErrorLogHandler: only warning and above to error_log()
    captureAllErrors: true,      // Capture all PHP errors (the handler excludes notice and below)
);
// E_DEPRECATED reaches Logger at the notice level, but
// ErrorLogHandler(level: 'warning') filters it → not written to error_log
// With Monolog, StreamHandler(level: 'debug') can record all levels to a file
```

### WordPress settings vs Logger settings

| Purpose | WordPress setting | WPPack Logger |
|------|---------------|---------------|
| Showing errors on screen | `WP_DEBUG_DISPLAY` (only with `WP_DEBUG=true`) | — (Logger does not display) |
| Built-in PHP file log | `WP_DEBUG_LOG` (only with `WP_DEBUG=true`) | — |
| File log of Logger | — | `ErrorLogHandler` / `MonologHandler` |
| Controlling the recorded level | `error_reporting()` (by kind of error) | `level` parameter of the handlers |
| Recording E_DEPRECATED | `WP_DEBUG=true` required | `captureAllErrors: true`, regardless of WP_DEBUG |
| Production logs | `WP_DEBUG=false` → built-in PHP logs warning+ only | Explicit control with `ErrorLogHandler(level: 'warning')` |

### WordPress without Logger and with Logger

**Without Logger (`WP_DEBUG` only):**

- `WP_DEBUG=false` → `E_NOTICE` and `E_DEPRECATED` are not recorded, errors / warnings depend on php.ini
- `WP_DEBUG=true` + `WP_DEBUG_LOG=true` → all levels go to `debug.log` (no filtering)
- Unstructured text output

**With Logger:**

- `ErrorHandler` (`captureAllErrors: true`) → PHP errors other than fatal errors reach Logger, regardless of `WP_DEBUG`
- The `level` of the handlers controls the recorded level per environment
- Classification by channel (`plugin:akismet`, `theme:mytheme` and so on)
- Structured context (JSON)
- Several destinations, controlled independently by handlers (error_log, file, Slack, CloudWatch and so on)
- Integration with the Debug toolbar

## Automatic channel resolution (ChannelResolver)

`ChannelResolverInterface` is the interface that resolves a log channel name from a file path.

```php
namespace WPPack\Component\Logger\ChannelResolver;

interface ChannelResolverInterface
{
    public function resolve(string $filePath): string;
}
```

### DefaultChannelResolver

The default implementation in the Logger component. It always returns a fixed channel name (default: `php`).

```php
use WPPack\Component\Logger\ChannelResolver\DefaultChannelResolver;

$resolver = new DefaultChannelResolver();
$resolver->resolve('/any/path');  // 'php'

$resolver = new DefaultChannelResolver('custom');
$resolver->resolve('/any/path');  // 'custom'
```

### WordPressChannelResolver

The implementation for WordPress. It resolves the plugin or theme name from the path of the file where the error occurred. It reads the WordPress constants (`WP_PLUGIN_DIR`, `WPMU_PLUGIN_DIR`, `ABSPATH`), so use `DefaultChannelResolver` outside WordPress.

```php
use WPPack\Component\Logger\ChannelResolver\WordPressChannelResolver;

$resolver = new WordPressChannelResolver();
$resolver->resolve(WP_PLUGIN_DIR . '/akismet/akismet.php');  // 'plugin:akismet'
```

| Path | Result |
|------|---------|
| `WP_PLUGIN_DIR/akismet/...` | `plugin:akismet` |
| `WPMU_PLUGIN_DIR/foo/...` | `plugin:foo` |
| `ABSPATH/wp-content/themes/twentytwentyfour/...` | `theme:twentytwentyfour` |
| `ABSPATH/wp-includes/...` or `wp-admin/...` | `wordpress` |
| Anything else | `php` |

`LoggerServiceProvider` registers `WordPressChannelResolver` as `ChannelResolverInterface` by default.

## Capturing error_log() (ErrorLogInterceptor)

When WordPress core or third-party plugins call `error_log()` directly, the output does not pass through the Logger pipeline and normally does not appear in the Debug toolbar. `ErrorLogInterceptor` solves this.

### How it works

1. `register()` — creates a temporary file at the start of the request, and redirects the output of PHP with `ini_set('error_log', $tempFile)`
2. During the request — every `error_log()` call writes to the temporary file
3. `collect()` — reads the temporary file, appends its content to the original log (`debug.log`, or the error log of the server), parses the entries and notifies the listeners
4. `restore()` — restores the original `error_log` setting and deletes the temporary file

`register()` also registers a shutdown function that calls `collect()` and `restore()` at the end of the request.

Each request uses its own temporary file, so logs of concurrent requests do not mix.

The captured output, including that of `ErrorLogHandler`, reaches the original log when `collect()` runs, not at the moment `error_log()` is called.

### Singleton pattern

`ErrorLogInterceptor` is designed as a singleton, so that both the drop-in (early boot) and DI (late boot) access the same instance:

```php
use WPPack\Component\Logger\ErrorLogInterceptor;

$interceptor = ErrorLogInterceptor::create(); // Get or create the singleton
$interceptor->register();

// Add a listener
$interceptor->addListener(function (string $level, string $message): void {
    // $level: 'debug', 'notice', 'warning', 'critical'
});

$interceptor->collect(); // Read the entries and notify the listeners
```

`setLoggerFactory(LoggerFactory $loggerFactory)` adds a listener that sends the captured entries to the Logger of the `error_log` channel. If you use `ErrorLogHandler` at the same time, the lines it writes are captured again, so the same log appears both in its original channel and in the `error_log` channel.

### Automatic detection of the log level

The PHP error format (`[timestamp] PHP Warning: ...`) is parsed and converted to a log level:

| Kind of PHP error | Log level |
|---------------|----------|
| `Fatal error`, `Parse error` | `critical` |
| `Warning` | `warning` |
| `Notice`, `Deprecated`, `Strict Standards` | `notice` |
| Others (messages with a timestamp) | `debug` |
| No timestamp | `debug` |

Multi-line entries (including stack traces) are parsed correctly as well.

### Relation to WP_DEBUG_LOG

With `WP_DEBUG_LOG = true`, WordPress runs `ini_set('error_log', 'wp-content/debug.log')` in `wp_debug_mode()`. This overwrites the `ini_set` of an `ErrorLogInterceptor` that the drop-in registered earlier, and the output goes to `debug.log` until it is registered again on `muplugins_loaded`. To capture from the start, **`WP_DEBUG_LOG = false` is recommended**:

```php
// wp-config.php (recommended)
define('WP_DEBUG', true);
define('WP_DEBUG_LOG', false);    // ErrorLogInterceptor manages error_log
define('WP_DEBUG_DISPLAY', false);
```

The captured output also goes to the original log: `debug.log` with `WP_DEBUG_LOG = true`, and the `error_log` of `php.ini` or the error log of the server with `false`.

### Working with the drop-in

The `fatal-error-handler.php` drop-in of the Debug component registers `ErrorLogInterceptor` at the very beginning of the WordPress boot process. It registers it again on the `muplugins_loaded`, `network_plugin_loaded` and `plugins_loaded` hooks, to handle the `ini_set` in `wp_debug_mode()`:

```mermaid
flowchart TB
    n1["fatal-error-handler.php<br/>ErrorLogInterceptor::register()"]
    n2["wp_debug_mode() overwrites ini_set('error_log')<br/>(with WP_DEBUG_LOG=true)"]
    n1 --> n2
    n3["muplugins_loaded<br/>ErrorLogInterceptor::register() (applied again)"]
    n2 --> n3
    n4["Regular plugins load<br/>error_log() writes to the temporary file"]
    n3 --> n4
```

If the drop-in is not installed, `register()` is called when the container creates the `ErrorLogInterceptor` service registered by `LoggerServiceProvider`. Using the toolbar of the Debug component creates this service.

## LoggerFactory::pushHandler()

Handlers can be added to `LoggerFactory` later. They are also pushed to the logger instances that `create()` has already returned:

```php
$factory->pushHandler(new CustomHandler());
// CustomHandler is added to all existing loggers and to loggers created later
```

The Debug component uses this method to inject `DebugHandler` through DI.

## Debug component integration

When the service providers of both Logger and Debug are registered, logs from the following four sources come together in the toolbar:

1. **Application code** (`$logger->info(...)`) → `DebugHandler` → `LoggerDataCollector` → toolbar
2. **PHP errors** (`E_WARNING` and so on) → `ErrorHandler` (if registered) → Logger → `DebugHandler` → toolbar
3. **`error_log()` calls** → temporary file → `ErrorLogInterceptor::collect()` → Logger (`error_log` channel) → `DebugHandler` → toolbar
4. **WordPress deprecation** hooks → captured directly by `LoggerDataCollector` → toolbar

```mermaid
flowchart LR
    info["$logger->info()"] --> log["Logger::log()"]
    php["PHP Error"] --> eh["ErrorHandler"] --> log
    raw["error_log('...')"] --> temp["temp file"] --> interceptor["ErrorLogInterceptor::collect()"] --> log
    log --> dh["DebugHandler"] --> collector["LoggerDataCollector"]
    dep["WP deprecation hook"] --> collector
```

## Main classes

| Class | Description |
|-------|------|
| `Logger` | PSR-3 compliant logger |
| `LoggerFactory` | Creates named logger instances |
| `ErrorHandler` | Converts PHP errors to PSR-3 logs |
| `ChannelResolver\ChannelResolverInterface` | Resolves a file path to a channel name |
| `ChannelResolver\DefaultChannelResolver` | Resolver with a fixed channel |
| `ChannelResolver\WordPressChannelResolver` | Resolver for WordPress paths |
| `Handler\HandlerInterface` | Interface for custom handlers |
| `Handler\ErrorLogHandler` | PHP `error_log()` handler |
| `Context\LoggerContext` | Persistent logging context |
| `ErrorLogInterceptor` | Captures `error_log()` output (temporary file, singleton) |
| `Test\TestHandler` | Handler for tests |
| `Attribute\LoggerChannel` | Attribute that selects the DI channel |
| `DependencyInjection\LoggerServiceProvider` | Registers the Logger services at once |
| `DependencyInjection\RegisterLoggerPass` | Compiler pass that registers channel loggers automatically |
| `Exception\InvalidArgumentException` | Exception for an invalid log level |
