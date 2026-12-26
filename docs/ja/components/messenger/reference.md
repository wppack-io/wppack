# Messenger リファレンス

[English](../../../components/messenger/reference.md) | 日本語

MessageBus の内部構成と、クラスの一覧です。使い方は [Messenger](README.md) を参照してください。

## 処理の流れ

`dispatch()` は、メッセージを `Envelope` で包み、登録した順にミドルウェアを実行します。

```mermaid
flowchart TB
    subgraph app["アプリケーション"]
        dispatch["$messageBus->dispatch(new SendEmailMessage(...))"]
    end
    subgraph bus["MessageBus"]
        wrap["Envelope::wrap($message, $stamps)"]
        subgraph stack["MiddlewareStack"]
            m1["AddBusNameStampMiddleware"] --> m2["AddMultisiteStampMiddleware"] --> m3["SendMessageMiddleware<br/>→ TransportInterface"] --> m4["HandleMessageMiddleware<br/>→ HandlerLocator"]
        end
        wrap --> m1
    end
    subgraph transport["Transport"]
        sync["SyncTransport<br/>（同期）"]
        sqs["SqsTransport<br/>（SQS Bridge）"]
        more["...（拡張可能）"]
    end
    dispatch --> wrap
    m3 --> transport
```

## Envelope と Stamp

`Envelope` は、メッセージに、送信先や遅延などの情報（Stamp）を付けたものです。`dispatch()` の第 2 引数で Stamp を付けるため、通常は直接作成する必要はありません。

```php
use WPPack\Component\Messenger\Envelope;
use WPPack\Component\Messenger\Stamp\DelayStamp;

$envelope = Envelope::wrap($message, [new DelayStamp(5000)]);

$envelope->getMessage();                  // メッセージ
$envelope->last(DelayStamp::class);       // 最後に付けた Stamp、または null
$envelope->all(DelayStamp::class);        // 指定したクラスの Stamp。引数を省略するとすべて

// 変更した新しい Envelope を返す
$envelope = $envelope->with(new DelayStamp(10000));
$envelope = $envelope->withoutAll(DelayStamp::class);
```

### 組み込みの Stamp

| Stamp | コンストラクタ | 説明 |
|-------|-------------|------|
| `DelayStamp` | `delayInMilliseconds: int` | 指定ミリ秒だけ配信を遅延（`SqsTransport` が対応。同期実行では無視） |
| `PriorityStamp` | `priority: int = 0` | メッセージの優先度（組み込みのミドルウェアとトランスポートは参照しない） |
| `TransportStamp` | `transportName: string` | 送信先トランスポートを名前で指定 |
| `BusNameStamp` | `busName: string` | ディスパッチ元バス名（`AddBusNameStampMiddleware` が自動付与） |
| `MultisiteStamp` | `blogId: int` | ブログ ID（`AddMultisiteStampMiddleware` が自動付与） |
| `SentStamp` | `transportName: string` | 送信済みマーカー（トランスポートの `send()` が付与） |
| `ReceivedStamp` | `transportName: string` | 受信マーカー（コンシューマーが付与） |
| `HandledStamp` | `result: mixed, handlerName: string` | 処理済みマーカー（`HandleMessageMiddleware` が自動付与） |

## ミドルウェア

### 組み込みのミドルウェア

| ミドルウェア | 説明 |
|------------|------|
| `AddBusNameStampMiddleware` | `BusNameStamp` を自動付与。コンストラクタで `busName` を指定（デフォルト `'default'`） |
| `AddMultisiteStampMiddleware` | 現在のブログ ID で `MultisiteStamp` を自動付与（シングルサイトでも付与。すでにあれば変更しない） |
| `SendMessageMiddleware` | `TransportStamp` で指定されたトランスポートにメッセージを送信。`ReceivedStamp` か `SentStamp` があれば送信しない。非同期トランスポートの場合はハンドラーに到達しない |
| `HandleMessageMiddleware` | `HandlerLocatorInterface` からハンドラーを取得して実行。`HandledStamp` を付与。例外が出ても残りのハンドラーを実行し、最後に `HandlerFailedException` をスロー。ハンドラーがなければ `NoHandlerForMessageException`（コンストラクタの `allowNoHandlers: true` で抑止） |

### ミドルウェアを追加する

`MiddlewareInterface` を実装し、`MessageBus` に渡します。`$stack->next()` が、次のミドルウェアを返します。

```php
use Psr\Log\LoggerInterface;
use WPPack\Component\Messenger\Middleware\MiddlewareInterface;
use WPPack\Component\Messenger\Middleware\StackInterface;
use WPPack\Component\Messenger\Envelope;

final class LoggingMiddleware implements MiddlewareInterface
{
    public function __construct(
        private readonly LoggerInterface $logger,
    ) {}

    public function handle(Envelope $envelope, StackInterface $stack): Envelope
    {
        $this->logger->info('Dispatching {class}', [
            'class' => $envelope->getMessage()::class,
        ]);

        $envelope = $stack->next()->handle($envelope, $stack);

        $this->logger->info('Dispatched {class}', [
            'class' => $envelope->getMessage()::class,
        ]);

        return $envelope;
    }
}
```

```php
use WPPack\Component\Messenger\MessageBus;
use WPPack\Component\Messenger\Middleware\AddBusNameStampMiddleware;
use WPPack\Component\Messenger\Middleware\AddMultisiteStampMiddleware;
use WPPack\Component\Messenger\Middleware\HandleMessageMiddleware;
use WPPack\Component\Messenger\Middleware\SendMessageMiddleware;

$messageBus = new MessageBus([
    new LoggingMiddleware($logger),
    new AddBusNameStampMiddleware('command'),
    new AddMultisiteStampMiddleware(),
    new SendMessageMiddleware(['sqs' => $sqsTransport]),
    new HandleMessageMiddleware($handlerLocator),
]);
```

## トランスポート

| クラス | 名前 | 動作 |
|---|---|---|
| `SyncTransport` | `sync` | その場で実行する。開発環境で SQS の代わりに使用できる |
| `SqsTransport` | `sqs` | [Amazon SQS](sqs.md) に送信する |

ほかの送信先を追加するには、`TransportInterface` を実装し、`SendMessageMiddleware` に渡します。

```php
namespace WPPack\Component\Messenger\Transport;

interface TransportInterface
{
    public function getName(): string;
    public function send(Envelope $envelope): Envelope;
}
```

開発環境で SQS を使用せずに実行するには、`SyncTransport` を `sqs` という名前で登録します。

```php
use WPPack\Component\Messenger\Middleware\SendMessageMiddleware;
use WPPack\Component\Messenger\Transport\SyncTransport;

new SendMessageMiddleware(['sqs' => new SyncTransport()]);
```

## HandlerLocatorInterface

メッセージを処理するハンドラーを返します。

```php
namespace WPPack\Component\Messenger\Handler;

interface HandlerLocatorInterface
{
    /**
     * @return iterable<HandlerDescriptor>
     */
    public function getHandlers(object $message): iterable;

    /**
     * そのクラスのメッセージを処理するハンドラーがあるか
     */
    public function handles(string $messageClass): bool;
}
```

## シリアライズ

`JsonSerializer` が、メッセージと Stamp の public プロパティを JSON に変換します。形式を変更するには、`SerializerInterface` を実装します。

```php
namespace WPPack\Component\Messenger\Serializer;

interface SerializerInterface
{
    /**
     * @return array{headers: array<string, mixed>, body: string}
     */
    public function encode(Envelope $envelope): array;

    /**
     * @param array{headers: array<string, mixed>, body: string} $data
     */
    public function decode(array $data): Envelope;
}
```

| キー | 内容 |
|------|------|
| `headers.type` | メッセージクラスの FQCN |
| `headers.stamps` | Stamp クラス名 → プロパティ配列のリスト |
| `body` | メッセージの public プロパティを JSON エンコードした文字列 |

## 例外

| 例外 | 説明 |
|------|------|
| `TransportException` | トランスポートでの送信失敗 |
| `HandlerFailedException` | ハンドラーの実行失敗（Envelope と例外リストを保持） |
| `NoHandlerForMessageException` | メッセージに対応するハンドラーがない |
| `MessageEncodingFailedException` | シリアライゼーション失敗 |
| `MessageDecodingFailedException` | エンコード済みデータの不足、メッセージクラスが見つからない |
| `InvalidArgumentException` | 不正な引数（組み込みのクラスはスローしない） |

すべて `WPPack\Component\Messenger\Exception\ExceptionInterface` を実装しています。

## クラス

| クラス | 説明 |
|-------|------|
| `Attribute\AsMessageHandler` | ハンドラーマーカーアトリビュート |
| `MessageBusInterface` | メッセージディスパッチインターフェース |
| `MessageBus` | ミドルウェアチェーンベースの MessageBus 実装 |
| `Envelope` | メッセージ + Stamp の immutable ラッパー |
| `Stamp\StampInterface` | Stamp マーカーインターフェース |
| `Stamp\DelayStamp` | 遅延配信（ミリ秒指定） |
| `Stamp\PriorityStamp` | 優先度指定 |
| `Stamp\TransportStamp` | トランスポート指定 |
| `Stamp\BusNameStamp` | バス名マーカー |
| `Stamp\MultisiteStamp` | マルチサイトブログ ID マーカー |
| `Stamp\SentStamp` | 送信済みマーカー |
| `Stamp\ReceivedStamp` | 受信マーカー |
| `Stamp\HandledStamp` | 処理済みマーカー |
| `Transport\TransportInterface` | トランスポートインターフェース |
| `Transport\SyncTransport` | 同期トランスポート（パススルー） |
| `Middleware\MiddlewareInterface` | ミドルウェアインターフェース |
| `Middleware\StackInterface` | ミドルウェアスタックインターフェース |
| `Middleware\MiddlewareStack` | ミドルウェアスタック実装 |
| `Middleware\AddBusNameStampMiddleware` | BusNameStamp 自動付与 |
| `Middleware\AddMultisiteStampMiddleware` | MultisiteStamp 自動付与 |
| `Middleware\SendMessageMiddleware` | トランスポートへの送信 |
| `Middleware\HandleMessageMiddleware` | ハンドラー実行 |
| `Handler\HandlerLocatorInterface` | ハンドラーロケーターインターフェース |
| `Handler\HandlerLocator` | デフォルトハンドラーロケーター |
| `Handler\HandlerDescriptor` | ハンドラー記述子 |
| `Serializer\SerializerInterface` | シリアライザーインターフェース |
| `Serializer\JsonSerializer` | リフレクションベース JSON シリアライザー |
| `DependencyInjection\RegisterMessageHandlersPass` | ハンドラーを `HandlerLocator` に登録するコンパイラーパス |
| `Test\TestMessageBus` | テスト用 MessageBus |
