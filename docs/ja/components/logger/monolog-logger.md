# Monolog

[English](../../../components/logger/monolog-logger.md) | 日本語

[Logger](README.md) のログを Monolog で出力するパッケージです。`Logger` と `LoggerFactory` はそのまま使用し、ハンドラーとして `MonologHandler` を追加します。`#[LoggerChannel]` による注入や、ほかのハンドラーも併用できます。

```mermaid
flowchart LR
    factory["LoggerFactory::create('payment')"] --> logger["Logger"]
    logger --> handler["MonologHandler"] --> monolog["Monolog\Logger('payment')"] --> output["StreamHandler, SlackHandler ..."]
    logger --> debug["DebugHandler"] --> toolbar["Debug Toolbar"]
```

## インストール

```bash
composer require wppack/monolog-logger
```

## Monolog で出力する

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

`LoggerFactory` に指定したチャンネル名が、Monolog のチャンネル名になります。

## DI コンテナで使用する

`LoggerServiceProvider` の後に `MonologLoggerServiceProvider` を追加します。`LoggerFactory` のハンドラーが `MonologHandler` に置き換えられます。

```php
use Monolog\Handler\ErrorLogHandler as MonologErrorLogHandler;
use Monolog\Handler\StreamHandler;
use Monolog\Level;
use Psr\Log\LoggerInterface;
use WPPack\Component\DependencyInjection\ContainerBuilder;
use WPPack\Component\Logger\Bridge\Monolog\DependencyInjection\MonologLoggerServiceProvider;
use WPPack\Component\Logger\DependencyInjection\LoggerServiceProvider;

$builder = new ContainerBuilder();
$builder->addServiceProvider(new LoggerServiceProvider());
$builder->addServiceProvider(new MonologLoggerServiceProvider(
    handlers: [
        new MonologErrorLogHandler(level: Level::Warning),
        new StreamHandler('/path/to/app.log', Level::Debug),
    ],
));

$container = $builder->compile();

$logger = $container->get(LoggerInterface::class);
$logger->info('Hello World');
```

| パラメータ | 型 | デフォルト | 説明 |
|-----------|---|----------|------|
| `$handlers` | `HandlerInterface[]` | `[]` | Monolog ハンドラー |
| `$processors` | `ProcessorInterface[]` | `[]` | Monolog プロセッサ |
| `$level` | `string` | `'debug'` | MonologHandler の最小ログレベル |

`LoggerFactory` が登録されていない場合は、`\LogicException` がスローされます。

## 出力先の例

```php
use Monolog\Handler\ErrorLogHandler as MonologErrorLogHandler;
use Monolog\Handler\RotatingFileHandler;
use Monolog\Handler\StreamHandler;

new MonologErrorLogHandler();                    // PHP の error_log()
new StreamHandler('/path/to/app.log');           // ファイル
new RotatingFileHandler('/path/to/app.log', 14); // 日付ごとのファイル（14 個まで保持）
```

## リファレンス

### MonologHandler

| 引数 | 型 | デフォルト | 説明 |
|---|---|---|---|
| `$factory` | `MonologLoggerFactory` | （必須） | Monolog のロガーを生成するファクトリ |
| `$level` | `string` | `'debug'` | 出力する最小のレベル |

コンテキストのうち、WPPack が内部で使用するキー（`_channel`、`_file`、`_line`、`_type`、`_error_type`）は、削除してから Monolog に渡します。

### MonologLoggerFactory

チャンネル名ごとに `Monolog\Logger` を生成します。同じ名前には同じインスタンスを返します。

| 引数 | 型 | デフォルト | 説明 |
|---|---|---|---|
| `$defaultHandlers` | `HandlerInterface[]` | `[]` | 生成するロガーに追加する Monolog のハンドラー |
| `$defaultProcessors` | `ProcessorInterface[]` | `[]` | 生成するロガーに追加する Monolog のプロセッサ |
