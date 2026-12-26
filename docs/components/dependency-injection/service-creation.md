# Creating services

English | [日本語](../../ja/components/dependency-injection/service-creation.md)

## Creating with a factory

When creating a service takes several steps, create it in the method of a factory.

```php
use Psr\Log\LoggerInterface;
use WPPack\Component\Logger\Handler\ErrorLogHandler;
use WPPack\Component\Logger\Logger;

final class AppLoggerFactory
{
    public function __construct(
        private readonly ConfigInterface $config,
    ) {}

    public function createLogger(string $channel): LoggerInterface
    {
        $logger = new Logger($channel);
        $logger->pushHandler(new ErrorLogHandler(
            level: $this->config->get('app.debug') ? 'debug' : 'error',
        ));

        return $logger;
    }
}
```

Give the factory service and its method to `setFactory()`.

```php
use WPPack\Component\DependencyInjection\Reference;

$builder->register(AppLoggerFactory::class)->autowire();

$builder->register('logger.app', LoggerInterface::class)
    ->setFactory([new Reference(AppLoggerFactory::class), 'createLogger'])
    ->addArgument('app');
```

For a static method, give the class name instead of a `Reference`.

## Decorating a service

Add behavior to an existing service without changing it.

```php
final class CacheLogger implements CacheInterface
{
    public function __construct(
        private readonly CacheInterface $inner,
        private readonly LoggerInterface $logger,
    ) {}

    public function get(string $key): mixed
    {
        $this->logger->debug("Cache get: {$key}");

        return $this->inner->get($key);
    }

    public function set(string $key, mixed $value, int $ttl = 0): bool
    {
        $this->logger->debug("Cache set: {$key}");

        return $this->inner->set($key, $value, $ttl);
    }
}
```

Give the ID of the service to replace to `setDecoratedService()`. With autowiring, the original service is injected into `$inner`.

```php
$builder->register(CacheLogger::class)
    ->autowire()
    ->setDecoratedService(CacheInterface::class);
```

## Using lazy services

For a service that is slow to create, the constructor can be delayed until the service is first used.

```php
class HeavyService
{
    public function __construct(
        private readonly LargeDatasetLoader $loader,
    ) {}

    public function process(): void
    {
        // The constructor runs on the first use of $this->loader
        $this->loader->load();
    }
}
```

```php
// config/services.php
use WPPack\Component\DependencyInjection\Configurator\ContainerConfigurator;

return static function (ContainerConfigurator $services): void {
    $services->defaults()->autowire()->public();

    $services->set(HeavyService::class)->lazy();
};
```

The container returns a lazy object that extends `HeavyService`. The class of a lazy service therefore cannot be `final`. If it is, an exception is thrown when you get the service.
