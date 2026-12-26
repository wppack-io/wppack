# サービスの登録

[English](../../../components/dependency-injection/services.md) | 日本語

サービスは、設定ファイル、ディレクトリのスキャン、または `ContainerBuilder` のメソッドで登録します。

## 設定ファイルで登録する

Symfony と同様の形式の `services.php` に、サービス、デフォルト設定、パラメータをまとめます。

```php
// config/services.php
use WPPack\Component\DependencyInjection\Configurator\ContainerConfigurator;

return static function (ContainerConfigurator $services): void {
    // すべてのサービスのデフォルト設定
    $services->defaults()->autowire()->public();

    // ディレクトリ内のクラスを登録
    $services->load('MyPlugin\\', dirname(__DIR__) . '/src/');

    // パラメータを設定
    $services->param('my_plugin.dir', dirname(__DIR__));
};
```

`loadConfig()` で読み込みます。

```php
$builder->loadConfig(__DIR__ . '/config/services.php');
```

### 使用できるメソッド

```php
use WPPack\Component\DependencyInjection\Configurator\ContainerConfigurator;
use WPPack\Component\DependencyInjection\Reference;

return static function (ContainerConfigurator $services): void {
    // defaults(): すべてのサービスのデフォルト設定
    $services->defaults()
        ->autowire()    // オートワイヤリングを有効にする
        ->public();     // 公開する

    // load(): ディレクトリのスキャン
    $services->load('App\\', dirname(__DIR__) . '/src/')
        ->exclude('Dto/*');

    // set(): 個別のサービスの設定
    $services->set(MyService::class)
        ->arg('$apiKey', '%env(API_KEY)%')
        ->tag('app.handler')
        ->lazy()
        ->autowire()    // defaults() の設定を上書き
        ->public();     // defaults() の設定を上書き

    // set(): ファクトリで生成するサービス
    $services->set('logger.app', LoggerInterface::class)
        ->factory([new Reference(LoggerFactory::class), 'create'])
        ->arg(0, 'app');

    // alias(): エイリアスの設定
    $services->alias(MyServiceInterface::class, MyService::class);

    // param(): パラメータの設定
    $services->param('app.debug', true);
};
```

- `defaults()` を指定しない場合、オートワイヤリングは無効、サービスは非公開です。非公開のサービスは、ほかのサービスに注入できますが、`Container::get()` では取得できません。
- `load()` で登録したサービスを `set()` に指定すると、その定義に設定が追加されます。

## ディレクトリをスキャンする

`ContainerConfigurator` の `load()` は、`ServiceDiscovery` でディレクトリ内のクラスを登録します。`ServiceDiscovery` は直接使用することもできます。

```php
use WPPack\Component\DependencyInjection\ServiceDiscovery;

$discovery = new ServiceDiscovery($builder, autowire: true, public: true);

$discovery->discover(
    __DIR__ . '/src',
    'App\\',
    excludes: ['Dto/*', 'Entity/*'],
);
```

- クラスに登録用のアトリビュートを付ける必要はありません。
- クラス名は、ファイルのパスから PSR-4 の規則で決まります。
- 抽象クラス、インターフェース、トレイトは登録されません。
- 除外するファイルは、ディレクトリからの相対パスに対する `fnmatch()` のパターンで指定します。

### クラスを除外する

サービスとして登録しないクラスには、`#[Exclude]` を付けます。

```php
use WPPack\Component\DependencyInjection\Attribute\Exclude;

#[Exclude]
final class PostDto
{
    public function __construct(
        public readonly int $id,
        public readonly string $title,
    ) {}
}
```

## インターフェースに実装を対応付ける

スキャンするクラスには、`#[AsAlias]` を付けます。複数のインターフェースに対応付ける場合は、繰り返し付けます。

```php
use WPPack\Component\DependencyInjection\Attribute\AsAlias;

#[AsAlias(CacheInterface::class)]
final class WordPressTransientCache implements CacheInterface
{
    public function get(string $key): mixed
    {
        return get_transient($key);
    }

    public function set(string $key, mixed $value, int $ttl = 0): bool
    {
        return set_transient($key, $value, $ttl);
    }
}
```

`#[AsAlias]` は、`ServiceDiscovery` がスキャンしたクラスでのみ有効です。それ以外のクラスは、設定ファイルの `alias()` または `ContainerBuilder::setAlias()` で対応付けます。

```php
$builder->setAlias(CacheInterface::class, WordPressTransientCache::class);
```

## サービスプロバイダーにまとめる

プラグインやライブラリが提供するサービスの登録を、`ServiceProviderInterface` を実装したクラスにまとめます。

```php
use WPPack\Component\DependencyInjection\ContainerBuilder;
use WPPack\Component\DependencyInjection\ServiceProviderInterface;

final class PaymentServiceProvider implements ServiceProviderInterface
{
    public function register(ContainerBuilder $builder): void
    {
        $builder->register(PaymentGateway::class)->autowire();
        $builder->register(PaymentProcessor::class)->autowire();

        $builder->setAlias(PaymentGatewayInterface::class, PaymentGateway::class);
    }
}
```

```php
$builder->addServiceProvider(new PaymentServiceProvider());
```

`ContainerBuilder::register()` で登録したサービスは、デフォルトで公開されます。
