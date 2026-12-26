# Using Logger with the DI container

English | [日本語](../../ja/components/logger/dependency-injection.md)

How to register loggers in the container of `wppack/dependency-injection` and inject them per channel. See [Logger](README.md) for how to write logs.

## Registering loggers

Add `LoggerServiceProvider` and `RegisterLoggerPass`.

```php
use WPPack\Component\DependencyInjection\ContainerBuilder;
use WPPack\Component\Logger\DependencyInjection\LoggerServiceProvider;
use WPPack\Component\Logger\DependencyInjection\RegisterLoggerPass;

$builder = new ContainerBuilder();

$builder->addServiceProvider(new LoggerServiceProvider(
    defaultChannel: 'app',   // Channel of LoggerInterface
    level: 'debug',          // Minimum level of ErrorLogHandler
    captureAllErrors: true,  // Passed to ErrorHandler
));

// Handles #[LoggerChannel]
$builder->addCompilerPass(new RegisterLoggerPass());
```

The values shown are the defaults. The following services are registered.

| Service | Description |
|---|---|
| `Psr\Log\LoggerInterface` | The logger of `defaultChannel` |
| `LoggerFactory` | Creates the logger for each channel |
| `ErrorLogHandler` | The handler of `LoggerFactory` |
| `ErrorHandler` | [Recording PHP errors](php-errors.md) |
| `ChannelResolverInterface` | `WordPressChannelResolver`. Used for [choosing the channel](php-errors.md#choosing-the-channel) |
| `ErrorLogInterceptor` | [Collecting error_log()](error-log.md) |

## Injecting a logger per channel

Put `#[LoggerChannel]` on a `LoggerInterface` parameter of the constructor, and `RegisterLoggerPass` injects the logger of that channel.

```php
use Psr\Log\LoggerInterface;
use WPPack\Component\Logger\Attribute\LoggerChannel;

final class PaymentService
{
    public function __construct(
        #[LoggerChannel('payment')]
        private readonly LoggerInterface $logger, // Logger of the payment channel
    ) {}
}
```

## Registering without the service provider

To register only `LoggerFactory` and `LoggerInterface`, do the following.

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
