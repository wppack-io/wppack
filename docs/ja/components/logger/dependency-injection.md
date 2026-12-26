# Logger の DI コンテナでの使用

[English](../../../components/logger/dependency-injection.md) | 日本語

`wppack/dependency-injection` のコンテナにロガーを登録し、チャンネルごとに注入する方法を説明します。ログの出力方法は [Logger](README.md) を参照してください。

## ロガーを登録する

`LoggerServiceProvider` と `RegisterLoggerPass` を追加します。

```php
use WPPack\Component\DependencyInjection\ContainerBuilder;
use WPPack\Component\Logger\DependencyInjection\LoggerServiceProvider;
use WPPack\Component\Logger\DependencyInjection\RegisterLoggerPass;

$builder = new ContainerBuilder();

$builder->addServiceProvider(new LoggerServiceProvider(
    defaultChannel: 'app',   // LoggerInterface のチャンネル
    level: 'debug',          // ErrorLogHandler の最小レベル
    captureAllErrors: true,  // ErrorHandler に渡す
));

// #[LoggerChannel] を処理する
$builder->addCompilerPass(new RegisterLoggerPass());
```

引数に指定した値は、いずれもデフォルト値です。登録されるサービスは次のとおりです。

| サービス | 説明 |
|---|---|
| `Psr\Log\LoggerInterface` | `defaultChannel` のロガー |
| `LoggerFactory` | チャンネルごとのロガーを生成する |
| `ErrorLogHandler` | `LoggerFactory` のハンドラー |
| `ErrorHandler` | [PHP エラーの記録](php-errors.md) |
| `ChannelResolverInterface` | `WordPressChannelResolver`。[チャンネルの決定](php-errors.md#チャンネルの決定)に使用する |
| `ErrorLogInterceptor` | [error_log() の収集](error-log.md) |

## チャンネルごとに注入する

コンストラクタの `LoggerInterface` の引数に `#[LoggerChannel]` を付けると、`RegisterLoggerPass` が指定したチャンネルのロガーを注入します。

```php
use Psr\Log\LoggerInterface;
use WPPack\Component\Logger\Attribute\LoggerChannel;

final class PaymentService
{
    public function __construct(
        #[LoggerChannel('payment')]
        private readonly LoggerInterface $logger, // payment チャンネルのロガー
    ) {}
}
```

## サービスプロバイダーを使用せずに登録する

`LoggerFactory` と `LoggerInterface` だけを登録する場合は、次のようにします。

```php
use WPPack\Component\DependencyInjection\ContainerBuilder;
use WPPack\Component\DependencyInjection\Reference;
use WPPack\Component\Logger\LoggerFactory;
use WPPack\Component\Logger\Handler\ErrorLogHandler;
use WPPack\Component\Logger\DependencyInjection\RegisterLoggerPass;
use Psr\Log\LoggerInterface;

$builder = new ContainerBuilder();

// LoggerFactory をデフォルトハンドラー付きで登録
$builder->register(LoggerFactory::class)
    ->addArgument([new ErrorLogHandler()]);

// デフォルトロガー（channel: 'app'）
$builder->register(LoggerInterface::class)
    ->setFactory([new Reference(LoggerFactory::class), 'create'])
    ->setArgument(0, 'app');

// #[LoggerChannel] アトリビュートの自動解決
$builder->addCompilerPass(new RegisterLoggerPass());
```
