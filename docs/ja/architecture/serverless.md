# サーバレスアーキテクチャ

[English](../../architecture/serverless.md) | 日本語

## 概要

WPPack は AWS のサーバレスサービスを活用して、WordPress の非同期処理・スケジューリング・メール送信・メディア管理を実現します。Lambda 上での PHP の実行には Bref を使います。

> [!NOTE]
> WPPack が提供するのは、キューへの送信、SQS イベントの処理、メッセージとハンドラー、EventBridge へのスケジュール登録といった部品です。Lambda 関数のエントリポイント、SQS・SNS・EventBridge の設定、これらの部品の組み立ては、利用するアプリケーション側で用意します。

## AsyncAWS 採用理由

AWS SDK として [AsyncAWS](https://async-aws.com/) を採用しています。

- **軽量**: 必要なサービスのパッケージだけをインストール（AWS SDK 全体を含まない）
- **非同期対応**: Promise ベースの非同期 API
- **Symfony コミュニティ**: Symfony エコシステムとの親和性が高い
- **型安全**: PHP 8.x の型システムを活用した厳格な型付け

### パッケージ構成

各プラグイン・コンポーネントが必要な `async-aws/*` パッケージを直接 `require` します。AWS 関連の共通パッケージは作りません。

```json
// wppack/sqs-messenger の composer.json（抜粋）
{
    "require": {
        "async-aws/sqs": "^2.0"
    }
}

// wppack/eventbridge-scheduler の composer.json（抜粋）
{
    "require": {
        "async-aws/scheduler": "^1.0"
    }
}
```

## S3 ストレージフロー

ブラウザから S3 に直接アップロードし、サーバーの負荷を回避します。

```
┌──────────┐  1. 署名付き POST フォーム  ┌──────────┐
│ Browser  │ ←───────────────────────── │ WordPress│
│          │  3. attachment の登録       │ (Lambda) │
│          │ ─────────────────────────→ │          │
└──────────┘                            └──────────┘
     │
     │  2. Direct upload (POST)
     ▼
┌──────────┐    S3 Event（任意）         ┌──────────┐
│  AWS S3  │ ─────────────────────────→ │ AWS SQS  │
└──────────┘                            └──────────┘
                                             │
                                             ▼
                                        ┌──────────┐
                                        │  Lambda  │
                                        │  (Bref)  │
                                        └──────────┘
                                             │
                                             ▼
                                        WPPack Messenger
                                        → Handler 実行
                                        （attachment 登録等）
```

1. WordPress が署名付き POST フォームを生成してブラウザに返す（`POST /wp-json/wppack/v1/s3/presigned-url`）
2. ブラウザが S3 に直接アップロード（サーバーを経由しない）。S3 がキー・Content-Type・サイズを検証する
3. ブラウザが REST API を呼び、WordPress が attachment を登録してサムネイル生成のメッセージ（`GenerateThumbnailsMessage`）をディスパッチする

ブラウザを経由せずに S3 に置かれたオブジェクトも登録したい場合は、S3 Event を SQS に送り、Lambda で `S3ObjectCreatedHandler` を実行します。同じファイルを重複して登録することはありません。

S3StoragePlugin が自分で登録する `MessageBus` にはトランスポートの設定がないため、そのままではサムネイル生成も同じリクエストの中で同期実行されます。

詳細は [S3StoragePlugin](../plugins/s3-storage-plugin.md) を参照してください。

## SES メール送信フロー

`wp_mail()` をフックして SES 経由で送信し、バウンス・苦情の通知を処理します。

```
┌──────────┐    wp_mail()          ┌──────────┐
│WordPress │ ────────────────────→ │  Mailer  │
│          │                       │Component │
└──────────┘                       └──────────┘
                                        │
                                        │ SesApiTransport 等
                                        ▼
                                   ┌──────────┐
                                   │ AWS SES  │
                                   └──────────┘
                                        │
                                        │ Bounce / Complaint
                                        ▼
                                   ┌──────────┐
                                   │ AWS SNS  │
                                   └──────────┘
                                        │
                                        ▼
                                   ┌──────────┐
                                   │ AWS SQS  │
                                   └──────────┘
                                        │
                                        ▼
                                   ┌──────────┐
                                   │  Lambda  │
                                   │  (Bref)  │
                                   └──────────┘
                                        │
                                        ▼
                                   WPPack Messenger
                                   → Handler 実行
                                   （バウンス処理等）
```

1. `wp_mail` フィルターで Mailer コンポーネントが送信処理を引き受ける
2. DSN に応じたトランスポートが SES でメールを送信する。`ses+api://` は `SesApiTransport`、`ses+https://` は `SesHttpTransport`、`ses+smtp://` は `SesSmtpTransport`
3. バウンス・苦情が発生すると SNS → SQS → Lambda の流れで通知される
4. WPPack Messenger がハンドラーを実行し、恒久的なバウンスや苦情のあったアドレスを抑制リストに追加する

詳細は [AmazonMailerPlugin](../plugins/amazon-mailer-plugin.md) を参照してください。

## EventBridge Scheduler 統合

`wppack/eventbridge-scheduler` が、WP-Cron と Action Scheduler のスケジュールを EventBridge Scheduler に登録します。

```
┌──────────────────────┐   ┌──────────────────────┐
│ WP-Cron              │   │ Action Scheduler     │
│ wp_schedule_event()  │   │ as_schedule_*()      │
└──────────────────────┘   └──────────────────────┘
            │                          │
            │ WpCronInterceptor        │ ActionSchedulerInterceptor
            ▼                          ▼
┌─────────────────────────────────────────────────┐
│ WordPress DB                                    │  ← 一次データソース
│ （wp_options の cron / Action Scheduler の表）    │
└─────────────────────────────────────────────────┘
            │
            │ 登録・削除のたびに同期
            ▼
┌──────────────────────┐
│ EventBridge          │  ← 時刻の管理
│ Scheduler            │
└──────────────────────┘
            │
            │ 指定時刻にトリガー
            ▼
┌──────────────────────┐
│ AWS SQS              │
└──────────────────────┘
            │
            ▼
┌──────────────────────┐
│ Lambda (Bref)        │
│ → Messenger          │
│ → Handler 実行       │
└──────────────────────┘
```

1. `WpCronInterceptor::register()` と `ActionSchedulerInterceptor::register()` を呼ぶと、WP-Cron と Action Scheduler の登録・削除を捕まえるようになる。自動では登録されない
2. スケジュールは WordPress の DB に保存し、EventBridge Scheduler にも作成する
3. 指定時刻に EventBridge が SQS にメッセージを送信する
4. Lambda が SQS を消費し、`WpCronMessageHandler` / `ActionSchedulerMessageHandler` が元のフックを実行する

インターセプターを登録すると、WP-Cron と Action Scheduler のローカル実行は止まり、EventBridge だけが実行を担います。

WP-Cron などを通さずに自分のメッセージを直接スケジュールすることもできます。この場合、スケジュールは EventBridge にだけ保存されます。

```php
use WPPack\Component\Scheduler\Message\RecurringMessage;

// $scheduler は EventBridgeScheduler
$scheduler->schedule(
    'daily-cleanup',
    RecurringMessage::cron('@daily', new CleanupMessage()),
);
```

> [!NOTE]
> `#[AsSchedule]` を付けたスケジュールプロバイダーを自動で収集する処理は、まだありません。これを担う予定の `wppack/eventbridge-scheduler-plugin` は、現在パッケージ定義だけです。

設定と API の詳細は [EventBridgeScheduler コンポーネント](../components/scheduler/eventbridge-scheduler.md) を参照してください。

### WordPress の DB が一次データソースである理由

- WordPress の管理画面や既存のツールから確認できる
- EventBridge が利用できない環境でも、インターセプターを登録しなければ WP-Cron や Action Scheduler だけで動作する
- EventBridge への登録に失敗しても DB にデータが残り、インターセプターの `synchronize()` で登録し直せる

## Bref (PHP on Lambda) 統合

[Bref](https://bref.sh/) を使って PHP を AWS Lambda 上で実行します。

### Lambda の役割

- **SQS Consumer**: SQS メッセージを受信し、WPPack Messenger でハンドラーを実行
- **WordPress 環境**: Lambda 上で WordPress をブートストラップし、プラグイン・テーマの機能を利用可能

### Lambda ハンドラー

`wppack/sqs-messenger` の `SqsEventHandler` が SQS イベントを処理します。

```php
use WPPack\Component\Messenger\Bridge\Sqs\Handler\SqsEventHandler;
use WPPack\Component\Messenger\Serializer\JsonSerializer;

// $messageBus は、ハンドラーを登録した MessageBusInterface
return new SqsEventHandler(
    wordpressPath: '/var/task/wordpress',
    messageBus: $messageBus,
    serializer: new JsonSerializer(),
);
```

`SqsEventHandler` は最初の呼び出しで `wp-load.php` を読み込み、各レコードをメッセージに戻して `$messageBus` にディスパッチします。戻り値は `batchItemFailures` なので、イベントソースマッピングで `ReportBatchItemFailures` を有効にすると、失敗したメッセージだけが再試行されます。

`SqsEventHandler` が処理できるのは、`SqsTransport` や EventBridge ブリッジが作る WPPack 形式のメッセージだけです。S3・GuardDuty・SES の通知は AWS の形式で届くので、専用のキューと関数で受け取り、`S3EventNormalizer` や `SesNotificationNormalizer` でメッセージに変換してからディスパッチします。

```php
// WordPress を読み込んだ後。$normalizer は S3EventNormalizer
foreach ($event['Records'] as $record) {
    foreach ($normalizer->normalize(json_decode($record['body'], true)) as $message) {
        $messageBus->dispatch($message);
    }
}
```

SES の通知が SNS 経由で届く場合、`body` は SNS の封筒です。`Message` を取り出してもう一度 JSON デコードするか、SNS サブスクリプションの raw message delivery を有効にしてください。

### メッセージを SQS に送る

`MessageBus` に `SendMessageMiddleware` を加え、ディスパッチするときに `TransportStamp` でトランスポートを指定します。スタンプの無いメッセージは同期実行されます。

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

## 開発環境でのローカル実行

本番では AWS サービスを使いますが、開発環境ではローカルで動作します。

| 本番 | 開発環境 | 切り替え方 |
|---|---|---|
| SQS → Lambda | 同期実行（直接ハンドラーを呼び出し） | `TransportStamp` を付けない、または `SyncTransport` を使う |
| EventBridge Scheduler | WP-Cron または Action Scheduler | インターセプターを登録しない |
| S3 | ローカルファイルシステム（WordPress デフォルト） | S3StoragePlugin を設定しない（`STORAGE_DSN`） |
| SES | WordPress デフォルトの `wp_mail()` | AmazonMailerPlugin を設定しない（`MAILER_DSN`） |

`STORAGE_DSN` と `MAILER_DSN` は、定数か環境変数で設定します。どちらも管理画面の設定より優先されます。

```bash
# 本番環境
STORAGE_DSN='s3://my-bucket?region=ap-northeast-1'
MAILER_DSN='ses+api://default?region=ap-northeast-1'
```

開発環境では AWS の認証情報は不要です。
