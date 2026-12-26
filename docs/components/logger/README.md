# Logger

English | [日本語](../../ja/components/logger/README.md)

A PSR-3 compliant logger. It classifies logs by channel and level, and writes them with context to `error_log()` or Monolog. It can also collect PHP errors and the output of `error_log()`.

## Where to start

| Goal | Page |
|---|---|
| Write logs | [Writing logs](#writing-logs) on this page |
| Separate logs into channels | [Separating logs into channels](#separating-logs-into-channels) on this page |
| Change the recorded level per environment | [Setting the level](#setting-the-level) on this page |
| Test logging | [Testing](#testing) on this page |
| Inject loggers with the DI container | [Using the DI container](dependency-injection.md) |
| Write to files, Slack and so on with Monolog | [Monolog](monolog-logger.md) |
| Record PHP warnings and deprecations | [Recording PHP errors](php-errors.md) |
| Collect the output of `error_log()` | [Collecting error_log()](error-log.md) |
| Look up a class | [Reference](reference.md) |

## Installation

```bash
composer require wppack/logger
```

## Writing logs

Add a handler to `Logger` and call the method for the level. The levels correspond to the severities of RFC 5424.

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
```

`ErrorLogHandler` writes with `error_log()`. If `WP_DEBUG` and `WP_DEBUG_LOG` are enabled in WordPress, the output goes to `wp-content/debug.log`. For the destination with other settings, see [Where `error_log()` writes](php-errors.md#where-error_log-writes).

Passing any other level to `log()` throws `WPPack\Component\Logger\Exception\InvalidArgumentException`.

### Adding values

Pass the values to attach to the log (the context) as the second argument. `{key}` in the message is replaced with the value from the context.

```php
$logger->info('User logged in', [
    'user_id' => $user->ID,
    'ip' => $_SERVER['REMOTE_ADDR'],
]);

$logger->info('User {username} logged in from {ip}', [
    'username' => $user->user_login,
    'ip' => $_SERVER['REMOTE_ADDR'],
]);
```

Only strings and `Stringable` values are replaced. Convert integers and other values to strings before passing them. The values used for replacement also stay in the context.

### Using a logger in a class

In a class, accept the `LoggerInterface` of PSR-3 in the constructor.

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

## Separating logs into channels

`LoggerFactory` creates a logger for a channel name. It returns the same instance for the same name. `ErrorLogHandler` puts the channel name and level at the start of the output.

```php
use WPPack\Component\Logger\Handler\ErrorLogHandler;
use WPPack\Component\Logger\LoggerFactory;

$factory = new LoggerFactory([new ErrorLogHandler()]);

$factory->create('security')->warning('Failed login attempt', [
    'username' => $username,
    'ip' => $_SERVER['REMOTE_ADDR'],
]);
// Example output: [security.WARNING] Failed login attempt {"username":"admin","ip":"192.168.1.1"}

$factory->create('api')->info('API request', [
    'endpoint' => $endpoint,
    'duration' => $duration,
]);
```

Handlers can be added later with `pushHandler()`. They are added both to the loggers already created and to the loggers created afterwards.

```php
$factory->pushHandler(new CustomHandler());
```

## Setting the level

Set the minimum level in `level` of the handler. Logs below that level are not written.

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

`Logger` does not read `WP_DEBUG`. To change the level depending on the environment, choose it when you create the handler.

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

To change it depending on `WP_DEBUG`, do the following.

```php
$level = defined('WP_DEBUG') && WP_DEBUG ? 'debug' : 'warning';
```

## Adding common values

After a call to `withContext()`, every following log has the same context. It is a method of `Logger` and is not part of `LoggerInterface` in PSR-3.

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

`withContext()` does not return a new logger. It adds the context to the logger it is called on. `LoggerFactory` returns the same instance for the same channel name, so the added context is also included in the logs of other code that uses that channel.

## Testing

`TestHandler` records logs without writing them.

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

| Method | Description |
|---|---|
| `has{Level}()` | Returns whether there is a log whose message matches exactly (for example `hasInfo()`) |
| `has{Level}ThatContains()` | Returns whether there is a log whose message matches partially and whose context matches |
| `getRecords()` | Returns all logs |
| `reset()` | Removes the recorded logs |
