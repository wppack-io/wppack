# Logger reference

English | [日本語](../../ja/components/logger/reference.md)

See [Logger](README.md) for how to use it.

## Custom handlers

Implement `HandlerInterface` to add your own destination.

```php
namespace WPPack\Component\Logger\Handler;

interface HandlerInterface
{
    /**
     * @param array<string, mixed> $context
     */
    public function handle(string $level, string $message, array $context): void;

    public function isHandling(string $level): bool;
}
```

## Custom channel resolution

Implement `ChannelResolverInterface` to change how the [channel of PHP errors](php-errors.md#choosing-the-channel) is chosen.

```php
namespace WPPack\Component\Logger\ChannelResolver;

interface ChannelResolverInterface
{
    public function resolve(string $filePath): string;
}
```

## Integration with the Debug component

If both `LoggerServiceProvider` and the `DebugServiceProvider` of the Debug component are registered, the following logs appear in the debug toolbar. See [Debug: integration with Logger](../debug/logger.md) for the setup.

```mermaid
flowchart LR
    info["$logger->info()"] --> log["Logger::log()"]
    php["PHP Error"] --> eh["ErrorHandler"] --> log
    raw["error_log('...')"] --> temp["temporary file"] --> interceptor["ErrorLogInterceptor::collect()"] --> log
    log --> dh["DebugHandler"] --> collector["LoggerDataCollector"]
    dep["deprecated_function_run ..."] --> collector
```

## Classes

| Class | Description |
|---|---|
| `Logger` | The PSR-3 logger |
| `LoggerFactory` | Creates a `Logger` for each channel |
| `ErrorHandler` | Converts PHP errors to logs |
| `ErrorLogInterceptor` | Collects the output of `error_log()` |
| `Handler\HandlerInterface` | Interface of the handlers |
| `Handler\ErrorLogHandler` | Handler that writes to `error_log()` |
| `Context\LoggerContext` | Context passed to `withContext()` |
| `ChannelResolver\ChannelResolverInterface` | Interface that chooses a channel name from a file path |
| `ChannelResolver\DefaultChannelResolver` | Returns a fixed channel name |
| `ChannelResolver\WordPressChannelResolver` | Returns the name of the plugin or theme |
| `Attribute\LoggerChannel` | Attribute that sets the channel of the injected logger |
| `DependencyInjection\LoggerServiceProvider` | Registers the services of Logger |
| `DependencyInjection\RegisterLoggerPass` | Compiler pass that handles `#[LoggerChannel]` |
| `Exception\InvalidArgumentException` | Exception thrown for an invalid level |
| `Test\TestHandler` | Handler for tests |
