# AWS サーバーレス構成

[English](../../architecture/serverless.md) | 日本語

AWS Lambda で WordPress を実行する場合の、アップロード、メール、スケジュール、非同期処理の流れを説明します。PHP の実行には [Bref](https://bref.sh/) を使用します。

WPPack が提供するのは、キューへの送信、SQS イベントの処理、メッセージとハンドラー、EventBridge へのスケジュールの登録です。Lambda 関数のエントリポイントと、SQS、SNS、EventBridge の設定は、アプリケーションで用意します。WP-Cron と Action Scheduler については、[EventBridgeSchedulerPlugin](../plugins/eventbridge-scheduler-plugin.md) がエントリポイントを提供します。

## 目的別の案内

| 目的 | ページ |
|---|---|
| ファイルを S3 に直接アップロードする | このページの[S3 へのアップロード](#s3-へのアップロード) |
| SES でメールを送信し、バウンスを処理する | このページの[SES によるメール送信](#ses-によるメール送信) |
| WP-Cron と Action Scheduler を EventBridge で実行する | このページの[EventBridge によるスケジュール](#eventbridge-によるスケジュール) |
| Lambda で SQS のメッセージを処理する | このページの[Lambda での処理](#lambda-での処理) |
| AWS を使用せずに開発する | このページの[開発環境](#開発環境) |

## S3 へのアップロード

ブラウザーから S3 に直接アップロードし、ファイルをサーバーに経由させません。

```mermaid
sequenceDiagram
    participant B as ブラウザー
    participant W as WordPress (Lambda)
    participant S as AWS S3
    participant Q as AWS SQS
    participant L as Lambda (Bref)

    B->>W: 1. アップロードの開始
    W->>B: 2. 署名付き POST フォーム
    B->>S: 3. 直接アップロード（POST）
    B->>W: 4. アタッチメントの登録
    opt ブラウザーを経由しないファイル
        S->>Q: S3 イベント
        Q->>L: メッセージを配信
        L->>L: S3ObjectCreatedHandler を実行
    end
```

1. ブラウザーが `POST /wp-json/wppack/v1/s3/presigned-url` を呼び出します。
2. WordPress が、署名付きの POST フォームの情報を返します。
3. ブラウザーが S3 にアップロードします。S3 は、キー、Content-Type、サイズを検証します。
4. ブラウザーが REST API を呼び出し、WordPress がアタッチメントを登録して、サムネイルを生成するメッセージ（`GenerateThumbnailsMessage`）をディスパッチします。

ブラウザーを経由せずに S3 に保存されたファイルも登録する場合は、S3 イベントを SQS に送信し、Lambda で `S3ObjectCreatedHandler` を実行します。同じファイルは重複して登録されません。

S3StoragePlugin が登録する `MessageBus` にはトランスポートの設定がないため、デフォルトでは、サムネイルは同じリクエスト内で生成されます。設定方法は [S3StoragePlugin](../plugins/s3-storage-plugin.md) を参照してください。

## SES によるメール送信

`wp_mail()` のメールを SES で送信し、バウンスと苦情の通知を処理します。

```mermaid
flowchart TB
    n1["WordPress"]
    n2["Mailer コンポーネント"]
    n1 -->|"wp_mail()"| n2
    n3["AWS SES"]
    n2 -->|"トランスポート"| n3
    n4["AWS SNS"]
    n3 -->|"バウンス、苦情"| n4
    n5["AWS SQS"]
    n4 --> n5
    n6["Lambda (Bref)<br/>ハンドラーを実行"]
    n5 --> n6
```

トランスポートは、DSN のスキームで選択します。

| スキーム | トランスポート |
|---|---|
| `ses+api://` | `SesApiTransport` |
| `ses+https://` | `SesHttpTransport` |
| `ses+smtp://` | `SesSmtpTransport` |

恒久的なバウンスと苦情があったアドレスは、ハンドラーが抑制リストに追加します。設定方法は [AmazonMailerPlugin](../plugins/amazon-mailer-plugin.md) を参照してください。

## EventBridge によるスケジュール

WP-Cron と Action Scheduler の予定を EventBridge Scheduler に登録し、指定した時刻に Lambda で実行します。

```mermaid
flowchart TB
    cron["WP-Cron<br/>wp_schedule_event()"]
    as["Action Scheduler<br/>as_schedule_*()"]
    db[("WordPress のデータベース")]
    eb["EventBridge Scheduler"]
    sqs["AWS SQS"]
    lambda["Lambda (Bref)<br/>元のフックを実行"]
    cron -->|"WpCronInterceptor"| db
    as -->|"ActionSchedulerInterceptor"| db
    db -->|"登録・削除のたびに同期"| eb
    eb -->|"指定した時刻に送信"| sqs
    sqs --> lambda
```

1. `WpCronInterceptor` と `ActionSchedulerInterceptor` の `register()` を呼び出すと、予定の登録と削除が EventBridge Scheduler に反映されます。EventBridgeSchedulerPlugin は、両方を呼び出します。
2. EventBridge Scheduler が、指定した時刻に SQS へメッセージを送信します。
3. Lambda で `WpCronMessageHandler` または `ActionSchedulerMessageHandler` が、元のフックを実行します。

インターセプターを登録すると、WP-Cron と Action Scheduler によるローカルの実行は停止します。

予定の一次データは、WordPress のデータベースに保存します。理由は次のとおりです。

- WordPress の管理画面や既存のツールで確認できる
- EventBridge を使用できない環境では、インターセプターを登録せずに WP-Cron と Action Scheduler だけで実行できる
- EventBridge への登録に失敗しても、`ScheduleSynchronizer` で再度登録できる

独自のメッセージは、WP-Cron を使用せずに直接登録することもできます。この場合、予定は EventBridge にだけ保存されます。`#[AsSchedule]` を付けたプロバイダーを自動的に収集する処理は、まだありません。

```php
use WPPack\Component\Scheduler\Message\RecurringMessage;

// $scheduler は EventBridgeScheduler
$scheduler->schedule(
    'daily-cleanup',
    RecurringMessage::cron('@daily', new CleanupMessage()),
);
```

設定方法は [EventBridge](../components/scheduler/eventbridge/README.md) を参照してください。

## Lambda での処理

### メッセージを SQS に送信する

`MessageBus` に `SendMessageMiddleware` を追加し、ディスパッチ時に `TransportStamp` でトランスポートを指定します。スタンプのないメッセージは、同期実行されます。

```php
use WPPack\Component\Messenger\MessageBus;
use WPPack\Component\Messenger\Middleware\HandleMessageMiddleware;
use WPPack\Component\Messenger\Middleware\SendMessageMiddleware;
use WPPack\Component\Messenger\Stamp\TransportStamp;

// $sqsTransport は SqsTransport、$handlerLocator は HandlerLocator
$messageBus = new MessageBus([
    new SendMessageMiddleware(['sqs' => $sqsTransport]),
    new HandleMessageMiddleware($handlerLocator),
]);

$messageBus->dispatch(new CleanupMessage(), [new TransportStamp('sqs')]);
```

### WPPack のメッセージを受信する

Lambda 関数のハンドラーには、`wppack/sqs-messenger` の `SqsEventHandler` を使用します。WordPress をメッセージのサイトとして読み込み、メッセージをディスパッチします。

```php
use WPPack\Component\Messenger\Bridge\Sqs\Handler\SqsEventHandler;
use WPPack\Component\Messenger\Serializer\JsonSerializer;

// $messageBus は MessageBusInterface、$handlerLocator はハンドラーを登録した HandlerLocator
return new SqsEventHandler(
    wordpressPath: '/var/task/wordpress',
    messageBus: $messageBus,
    serializer: new JsonSerializer(),
    handlerLocator: $handlerLocator, // ハンドラーのあるメッセージだけを処理する
);
```

- [バッチサイズは 1](../components/messenger/sqs.md#マルチサイト) に設定してください。
- イベントソースマッピングで `ReportBatchItemFailures` を有効にすると、失敗したメッセージだけが再試行されます。

### AWS の通知を受信する

S3、GuardDuty、SES の通知は AWS の形式で届くため、`SqsEventHandler` では処理できません。専用のキューと関数で受信し、`S3EventNormalizer` または `SesNotificationNormalizer` でメッセージに変換します。

```php
// WordPress の読み込み後に実行する。$normalizer は S3EventNormalizer
foreach ($event['Records'] as $record) {
    foreach ($normalizer->normalize(json_decode($record['body'], true)) as $message) {
        $messageBus->dispatch($message);
    }
}
```

SNS を経由する SES の通知では、`body` に SNS のメッセージ全体が含まれます。`Message` の値を取り出して再度 JSON デコードするか、SNS サブスクリプションの raw message delivery を有効にしてください。

## 開発環境

開発環境では、AWS の認証情報は不要です。設定しないサービスは、ローカルの機能で動作します。

| 本番環境 | 開発環境 | 切り替え方法 |
|---|---|---|
| SQS → Lambda | 同期実行 | `TransportStamp` を付けない、または `SyncTransport` を使用する |
| EventBridge Scheduler | WP-Cron または Action Scheduler | EventBridgeSchedulerPlugin の `SCHEDULER_QUEUE_ARN` を設定しない、またはインターセプターを登録しない |
| S3 | ローカルのファイルシステム | S3StoragePlugin の `STORAGE_DSN` を設定しない |
| SES | WordPress 標準の `wp_mail()` | AmazonMailerPlugin の `MAILER_DSN` を設定しない |

本番環境では、定数または環境変数で設定します。管理画面の設定より優先されます。

```bash
STORAGE_DSN='s3://my-bucket?region=ap-northeast-1'
MAILER_DSN='ses+api://default?region=ap-northeast-1'
```

## AWS SDK

AWS の SDK には [AsyncAWS](https://async-aws.com/) を使用します。必要なサービスのパッケージだけをインストールでき、非同期 API と型を備え、Symfony と組み合わせやすいためです。

各パッケージは、必要な `async-aws/*` のパッケージに直接依存します。AWS に共通のパッケージはありません。たとえば、`wppack/sqs-messenger` は `async-aws/sqs`、`wppack/eventbridge-scheduler` は `async-aws/scheduler` に依存します。
