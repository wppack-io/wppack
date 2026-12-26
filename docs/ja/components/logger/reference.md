# Logger リファレンス

[English](../../../components/logger/reference.md) | 日本語

使い方は [Logger](README.md) を参照してください。

## 独自のハンドラー

`HandlerInterface` を実装すると、独自の出力先を追加できます。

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

## 独自のチャンネルの決定方法

`ChannelResolverInterface` を実装すると、[PHP エラーのチャンネル](php-errors.md#チャンネルの決定)の決定方法を変更できます。

```php
namespace WPPack\Component\Logger\ChannelResolver;

interface ChannelResolverInterface
{
    public function resolve(string $filePath): string;
}
```

## Debug コンポーネントとの連携

`LoggerServiceProvider` と Debug コンポーネントの `DebugServiceProvider` の両方を登録すると、次のログがデバッグツールバーに表示されます。設定は [Debug の Logger との連携](../debug/logger.md)を参照してください。

```mermaid
flowchart LR
    info["$logger->info()"] --> log["Logger::log()"]
    php["PHP Error"] --> eh["ErrorHandler"] --> log
    raw["error_log('...')"] --> temp["一時ファイル"] --> interceptor["ErrorLogInterceptor::collect()"] --> log
    log --> dh["DebugHandler"] --> collector["LoggerDataCollector"]
    dep["deprecated_function_run ..."] --> collector
```

## クラス

| クラス | 説明 |
|---|---|
| `Logger` | PSR-3 のロガー |
| `LoggerFactory` | チャンネルごとの `Logger` を生成する |
| `ErrorHandler` | PHP エラーをログに変換する |
| `ErrorLogInterceptor` | `error_log()` の出力を収集する |
| `Handler\HandlerInterface` | ハンドラーのインターフェース |
| `Handler\ErrorLogHandler` | `error_log()` に出力するハンドラー |
| `Context\LoggerContext` | `withContext()` に渡すコンテキスト |
| `ChannelResolver\ChannelResolverInterface` | ファイルのパスからチャンネル名を決定するインターフェース |
| `ChannelResolver\DefaultChannelResolver` | 固定のチャンネル名を返す |
| `ChannelResolver\WordPressChannelResolver` | プラグイン名またはテーマ名を返す |
| `Attribute\LoggerChannel` | 注入するロガーのチャンネルを指定するアトリビュート |
| `DependencyInjection\LoggerServiceProvider` | Logger のサービスを登録する |
| `DependencyInjection\RegisterLoggerPass` | `#[LoggerChannel]` を処理するコンパイラーパス |
| `Exception\InvalidArgumentException` | 不正なレベルを渡した場合にスローされる例外 |
| `Test\TestHandler` | テスト用のハンドラー |
