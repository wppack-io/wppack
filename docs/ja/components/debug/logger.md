# Debug の Logger との連携

[English](../../../components/debug/logger.md) | 日本語

[Logger](../logger/README.md) コンポーネントのログ、PHP エラー、`error_log()` の出力を、[Debug](README.md) のツールバーに表示します。

## 有効にする

`LoggerServiceProvider` を `DebugServiceProvider` より先に登録します。`ExceptionHandler` と `WpDieHandler` が使用する `logger.debug` サービスも登録します。

```php
use Psr\Log\LoggerInterface;
use WPPack\Component\Debug\DependencyInjection\DebugServiceProvider;
use WPPack\Component\DependencyInjection\Reference;
use WPPack\Component\Logger\DependencyInjection\LoggerServiceProvider;
use WPPack\Component\Logger\LoggerFactory;

$builder->addServiceProvider(new LoggerServiceProvider());
$builder->addServiceProvider(new DebugServiceProvider());

$builder->register('logger.debug', LoggerInterface::class)
    ->setFactory([new Reference(LoggerFactory::class), 'create'])
    ->setArgument(0, 'debug');
```

PHP エラーを Logger で記録するには、`ErrorHandler` サービスを取得します。取得すると `register()` が呼び出されます。DebugPlugin の `boot()` は、このサービスを取得しません。

```php
$container->get(\WPPack\Component\Logger\ErrorHandler::class);
```

取得しない場合も、PHP の `log_errors` が有効であれば、PHP エラーは `error_log()` の出力としてツールバーに表示されます。

## 表示されるログ

| ログ | チャンネル |
|---|---|
| アプリケーションが Logger で出力したログ | ロガーのチャンネル |
| PHP エラー | プラグイン名またはテーマ名（[チャンネルの決定](../logger/php-errors.md#チャンネルの決定)） |
| [`error_log()` の出力](../logger/error-log.md) | `error_log` |
| WordPress の非推奨警告 | `wordpress` |

WordPress の非推奨警告は、`LoggerDataCollector` が `deprecated_function_run`、`deprecated_argument_run`、`deprecated_hook_run`、`doing_it_wrong_run` アクションから取得し、`notice` レベルで記録します。Logger を経由しないため、ツールバーだけに表示されます。

```mermaid
flowchart TB
    php["PHP Error<br/>(E_WARNING, E_DEPRECATED, etc.)"] --> eh["ErrorHandler (Logger)"]
    eh --> resolver["WordPressChannelResolver<br/>例: plugin:akismet"]
    resolver --> log["LoggerFactory::create($channel)->log()"]
    raw["error_log('...')"] --> temp["一時ファイル"]
    temp --> interceptor["ErrorLogInterceptor::collect()"]
    interceptor --> rawlog["LoggerFactory::create('error_log')->log()"]
    app["アプリケーションコード<br/>$logger->info('...')"]
    log --> elh["ErrorLogHandler"]
    log --> dh["DebugHandler"]
    app --> elh
    app --> dh
    rawlog --> dh
    elh --> errorlog["error_log()"]
    dh --> collector["LoggerDataCollector"]
    dep["WordPress deprecation hook"] -->|"captureDeprecation()"| collector
    collector --> toolbar["ツールバー"]
```

## 登録される処理

`DebugServiceProvider` は、`LoggerFactory` が登録されている場合に次の処理を行います。

1. `DebugHandler` を登録し、`LoggerFactory::pushHandler()` で追加する
2. `LoggerDataCollector` と `LoggerPanelRenderer` を登録する
3. `ErrorHandler` サービスの生成時に `register()` を呼び出すように設定する
4. `ErrorLogInterceptor` を `LoggerDataCollector` に渡す
5. `ExceptionHandler` と `WpDieHandler` に `logger.debug` サービスを渡す
