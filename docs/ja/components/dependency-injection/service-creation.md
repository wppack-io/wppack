# サービスの生成

[English](../../../components/dependency-injection/service-creation.md) | 日本語

## ファクトリで生成する

生成の手順が複雑なサービスは、ファクトリのメソッドで生成します。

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

`setFactory()` に、ファクトリのサービスとメソッドを指定します。

```php
use WPPack\Component\DependencyInjection\Reference;

$builder->register(AppLoggerFactory::class)->autowire();

$builder->register('logger.app', LoggerInterface::class)
    ->setFactory([new Reference(AppLoggerFactory::class), 'createLogger'])
    ->addArgument('app');
```

静的メソッドの場合は、`Reference` の代わりにクラス名を指定します。

## サービスをデコレートする

既存のサービスを変更せずに、処理を追加します。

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

`setDecoratedService()` に、置き換えるサービスの ID を指定します。オートワイヤリングが有効な場合は、元のサービスが `$inner` に注入されます。

```php
$builder->register(CacheLogger::class)
    ->autowire()
    ->setDecoratedService(CacheInterface::class);
```

## 遅延サービスを使用する

生成に時間のかかるサービスは、最初に使用するときまでコンストラクターの実行を遅らせることができます。

```php
class HeavyService
{
    public function __construct(
        private readonly LargeDatasetLoader $loader,
    ) {}

    public function process(): void
    {
        // $this->loader を最初に使用するときに、コンストラクターが実行される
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

コンテナは、`HeavyService` を継承した遅延オブジェクトを返します。そのため、遅延サービスのクラスは `final` にできません。`final` の場合は、サービスの取得時に例外がスローされます。
