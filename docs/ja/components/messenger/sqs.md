# Amazon SQS で実行する

[English](../../../components/messenger/sqs.md) | 日本語

`wppack/sqs-messenger` は、メッセージを Amazon SQS に送信し、Lambda で実行するパッケージです。Lambda は、[Bref](https://bref.sh/) で PHP を実行します。

```mermaid
flowchart LR
    wp["WordPress<br/>dispatch()"] --> transport["SqsTransport"] -->|"SendMessage"| queue[("SQS キュー")]
    queue -->|"起動"| handler["Lambda<br/>SqsEventHandler"] --> run["WordPress を読み込み、<br/>ハンドラーを実行"]
```

定期的な処理を EventBridge で実行する場合は、キューの受信まで含む [EventBridge Scheduler プラグイン](../../plugins/eventbridge-scheduler-plugin.md)を使用できます。

## 導入する

### 1. インストールする

```bash
composer require wppack/sqs-messenger
```

### 2. 権限を設定する

SQS のキューを作成し、次の権限を許可します。

| 対象 | 権限 |
|---|---|
| メッセージを送信する WordPress | `sqs:SendMessage` |
| メッセージを実行する Lambda | `sqs:ReceiveMessage`、`sqs:DeleteMessage`、`sqs:GetQueueAttributes` |

認証情報は、IAM ロールや環境変数など、AWS の標準の順序で取得します。

### 3. MessageBus を作成する

WordPress と Lambda の両方で使用するコードです。

```php
use AsyncAws\Sqs\SqsClient;
use WPPack\Component\Messenger\Bridge\Sqs\Transport\SqsTransport;
use WPPack\Component\Messenger\Handler\HandlerLocator;
use WPPack\Component\Messenger\MessageBus;
use WPPack\Component\Messenger\Middleware\AddBusNameStampMiddleware;
use WPPack\Component\Messenger\Middleware\AddMultisiteStampMiddleware;
use WPPack\Component\Messenger\Middleware\HandleMessageMiddleware;
use WPPack\Component\Messenger\Middleware\SendMessageMiddleware;
use WPPack\Component\Messenger\Serializer\JsonSerializer;

// ハンドラーの登録（同期で実行するメッセージと、Lambda での受信に使う）
$handlerLocator = new HandlerLocator([
    SendEmailMessage::class => [new SendEmailMessageHandler($mailer)],
]);

// トランスポート設定
$sqsTransport = new SqsTransport(
    sqsClient: new SqsClient(['region' => 'ap-northeast-1']),
    serializer: new JsonSerializer(),
    queueUrl: $_ENV['SQS_QUEUE_URL'],
);

// MessageBus 構築
$messageBus = new MessageBus([
    new AddBusNameStampMiddleware(),
    new AddMultisiteStampMiddleware(),
    new SendMessageMiddleware(['sqs' => $sqsTransport]),
    new HandleMessageMiddleware($handlerLocator),
]);
```

### 4. 送信する

```php
use WPPack\Component\Messenger\Stamp\TransportStamp;

$messageBus->dispatch(
    new SendEmailMessage(userId: 123, subject: 'Welcome!', body: 'Hello!'),
    [new TransportStamp('sqs')],
);
```

送信に失敗すると、`TransportException` がスローされます。

### 5. Lambda で受信する

Lambda のハンドラーに指定するファイルで、`SqsEventHandler` を返します。

```php
use WPPack\Component\Messenger\Bridge\Sqs\Handler\SqsEventHandler;
use WPPack\Component\Messenger\Serializer\JsonSerializer;

// 手順 3 の $messageBus と $handlerLocator を使用する
return new SqsEventHandler(
    wordpressPath: '/var/task/wordpress', // wp-load.php があるディレクトリ
    messageBus: $messageBus,
    serializer: new JsonSerializer(),
    handlerLocator: $handlerLocator,
    logger: $logger, // PSR-3 ロガー（省略可）
);
```

SQS のトリガー（イベントソースマッピング）には、次の設定が必要です。

| 設定 | 値 | 理由 |
|---|---|---|
| バッチサイズ | `1` | メッセージごとに、そのサイトとして WordPress を読み込むため |
| `ReportBatchItemFailures` | 有効 | 失敗したメッセージを再実行するため |

Bref の `BREF_LOOP_MAX` は設定しないでください。1 つのプロセスで複数のメッセージを処理すると、最初のメッセージのサイト以外のメッセージが失敗します。

## 遅らせて実行する

`DelayStamp` に、待機する時間をミリ秒で指定します。

```php
use WPPack\Component\Messenger\Stamp\DelayStamp;
use WPPack\Component\Messenger\Stamp\TransportStamp;

$messageBus->dispatch($message, [
    new TransportStamp('sqs'),
    new DelayStamp(delayInMilliseconds: 300_000), // 5 分後
]);
```

1 秒未満は切り上げます。SQS の上限は 15 分です。それより長い値は 15 分に短縮し、ロガーに警告を記録します。15 分より後に実行する場合は、[Scheduler](../scheduler/README.md) を使用してください。

## 失敗したメッセージの再実行

ハンドラーが例外をスローすると、そのメッセージはキューに残り、SQS の可視性タイムアウトの後に再配信されます。再配信の回数の上限と、上限を超えたメッセージの移動先は、SQS のデッドレターキューで設定します。

次のメッセージも失敗として扱われます。

- ハンドラーが登録されていないメッセージ（オブジェクトを作成する前に拒否します）
- 読み込み済みの WordPress と異なるサイトのメッセージ

## マルチサイト

`AddMultisiteStampMiddleware` が、送信元のサイト ID をメッセージに記録します。Lambda では、そのサイトとして WordPress を読み込むため、サイトで有効なプラグインとテーマも使用できます。

## クラス

### SqsTransport

| パラメータ | 型 | デフォルト | 説明 |
|-----------|------|-----------|------|
| `sqsClient` | `SqsClient` | — | async-aws SQS クライアント |
| `serializer` | `SerializerInterface` | — | メッセージシリアライザー |
| `queueUrl` | `string` | — | SQS キュー URL |
| `name` | `string` | `'sqs'` | トランスポート名 |
| `logger` | `?LoggerInterface` | `null` | PSR-3 ロガー（遅延をクランプしたときに警告を出力） |
| `jsonEncoder` | `JsonEncoder` | `new JsonEncoder()` | メッセージ本文の JSON エンコーダー（`wppack/serializer`） |

### SqsEventHandler

| パラメータ | 型 | デフォルト | 説明 |
|-----------|------|-----------|------|
| `wordpressPath` | `string` | — | WordPress ルートディレクトリパス |
| `messageBus` | `MessageBusInterface` | — | メッセージバス |
| `serializer` | `SerializerInterface` | — | メッセージシリアライザー |
| `handlerLocator` | `HandlerLocatorInterface` | — | ハンドラーのあるメッセージだけをデコードする |
| `logger` | `?LoggerInterface` | `null` | PSR-3 ロガー |
| `jsonEncoder` | `JsonEncoder` | `new JsonEncoder()` | メッセージ本文の JSON デコードに使用（`wppack/serializer`） |
