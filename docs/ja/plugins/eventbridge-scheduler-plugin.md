# EventBridgeSchedulerPlugin

[English](../../plugins/eventbridge-scheduler-plugin.md) | 日本語

> [!WARNING]
> **このプラグインはまだ実装されていません。** `wppack/eventbridge-scheduler-plugin` はパッケージの定義（`composer.json`）だけで、PHP のコードはありません。インストールしても WordPress のプラグインとしては動かず、管理画面・WP-CLI コマンド・環境変数による設定もありません。
>
> EventBridge Scheduler は、ブリッジパッケージの [`wppack/eventbridge-scheduler`](../components/scheduler/eventbridge-scheduler.md) を自分のコードから組み立てると使えます。このページではその方法を説明します。

## 概要

`wppack/eventbridge-scheduler` は、WP-Cron と Action Scheduler の予定、および独自のメッセージを Amazon EventBridge Scheduler に登録します。指定時刻になると EventBridge が SQS にメッセージを送り、Lambda（Bref）などのコンシューマーがハンドラーを実行します。

```mermaid
flowchart TB
    source["WP-Cron / Action Scheduler / SchedulerInterface::schedule()"]
    source --> scheduler["EventBridgeScheduler"]
    scheduler -->|"スケジュールを作成"| eb["Amazon EventBridge Scheduler"]
    eb -->|"指定時刻に配信"| sqs["Amazon SQS"]
    sqs --> lambda["SqsEventHandler (Lambda)"]
    lambda --> bus["MessageBus"] --> handler["ハンドラー"]
```

主なクラス（名前空間は `WPPack\Component\Scheduler\Bridge\EventBridge\`）:

| クラス | 役割 |
|-------|------|
| `EventBridgeScheduler` | `SchedulerInterface` の実装。スケジュールの作成・更新・削除 |
| `Interceptor\WpCronInterceptor` | WP-Cron の予定を EventBridge に登録し、ローカルでの WP-Cron 実行を止める |
| `Interceptor\ActionSchedulerInterceptor` | Action Scheduler のアクションを EventBridge に登録し、キューランナーを止める |
| `Handler\WpCronMessageHandler` / `Handler\ActionSchedulerMessageHandler` | 配信されたメッセージを受けてフックを実行 |
| `MultisiteScheduleGroupResolver` | サイトごとのスケジュールグループ名を決める |

## インストール

```bash
composer require wppack/eventbridge-scheduler wppack/sqs-messenger
```

`wppack/sqs-messenger` は SQS から受け取る側で使います。Action Scheduler を使う場合は別に用意してください（同梱されていません）。

## AWS 側の準備

1. SQS キューを作成し、コンシューマーの Lambda 関数のトリガーに設定する。部分的な失敗を返すため、`ReportBatchItemFailures` を有効にする
2. EventBridge Scheduler のスケジュールグループを作成する。`MultisiteScheduleGroupResolver` の既定の名前は、メインサイトが `wppack`、ほかのサイトが `wppack_{ブログ ID}`。グループは自動では作られない
3. EventBridge が SQS に送信するための IAM ロールと、WordPress がスケジュールを操作するための IAM ポリシーを用意する。内容は [AWS IAM ポリシー](../components/scheduler/eventbridge-scheduler.md#aws-iam-ポリシー) を参照

## 使い方

### WP-Cron を EventBridge で実行する

mu-plugin などで `WpCronInterceptor` を登録します。以後、`wp_schedule_event()` などの既存の API で登録した予定が EventBridge に作られます。

```php
<?php
// wp-content/mu-plugins/eventbridge-scheduler.php
// Composer の vendor/autoload.php が読み込まれていること

use AsyncAws\Scheduler\SchedulerClient;
use WPPack\Component\Scheduler\Bridge\EventBridge\EventBridgeScheduleFactory;
use WPPack\Component\Scheduler\Bridge\EventBridge\EventBridgeScheduler;
use WPPack\Component\Scheduler\Bridge\EventBridge\Interceptor\WpCronInterceptor;
use WPPack\Component\Scheduler\Bridge\EventBridge\MultisiteScheduleGroupResolver;
use WPPack\Component\Scheduler\Bridge\EventBridge\SqsPayloadFactory;

$scheduleFactory = new EventBridgeScheduleFactory();
$payloadFactory = new SqsPayloadFactory();

$scheduler = new EventBridgeScheduler(
    schedulerClient: new SchedulerClient(['region' => 'ap-northeast-1']),
    scheduleFactory: $scheduleFactory,
    payloadFactory: $payloadFactory,
    groupResolver: new MultisiteScheduleGroupResolver(prefix: 'wppack'),
    targetArn: 'arn:aws:sqs:ap-northeast-1:123456789012:wppack-scheduler',
    roleArn: 'arn:aws:iam::123456789012:role/EventBridgeSchedulerRole',
);

(new WpCronInterceptor($scheduler, $scheduleFactory, $payloadFactory))->register();
```

すでに登録されている予定は、`WpCronInterceptor::synchronize()` を 1 度呼ぶと EventBridge に作られます。戻り値は同期した件数です。

`register()` は `DISABLE_WP_CRON` を定義し、WP-Cron のローカル実行を止めます。Lambda などのコンシューマーを動かしてから登録してください。EventBridge への登録に失敗しても WordPress 側の予定は保存されます。失敗を知るには、コンストラクタの 4 番目の引数に PSR-3 ロガーを渡してください。

### Action Scheduler を EventBridge で実行する

`WpCronInterceptor` の代わりに、またはあわせて、`ActionSchedulerInterceptor` を登録します。コンストラクタの引数は同じです。

```php
use WPPack\Component\Scheduler\Bridge\EventBridge\Interceptor\ActionSchedulerInterceptor;

(new ActionSchedulerInterceptor($scheduler, $scheduleFactory, $payloadFactory))->register();
```

### 独自のメッセージを予定する

`EventBridgeScheduler` に直接メッセージを渡すこともできます。同じ ID で呼ぶと、既存のスケジュールを更新します。

```php
use WPPack\Component\Scheduler\Message\RecurringMessage;

$scheduler->schedule('daily-cleanup', RecurringMessage::cron('0 3 * * *', new CleanupMessage()));
$scheduler->schedule('hourly-sync', RecurringMessage::every('1 hour', new SyncMessage()));

$scheduler->has('daily-cleanup');        // true
$scheduler->unschedule('daily-cleanup');
```

`#[AsSchedule]` を付けた `ScheduleProviderInterface` のクラスを自動で集めて登録する仕組みは、まだありません。

### Lambda でメッセージを受け取る

`SqsEventHandler` が WordPress を読み込み、メッセージをハンドラーに渡します。使うメッセージごとにハンドラーを登録してください。`$scheduler` はサイト側と同じ作り方の `EventBridgeScheduler` です。終わった Action Scheduler のアクションのスケジュールをハンドラーが削除するため、`scheduler:DeleteSchedule` の権限が要ります。

```php
<?php
// scheduler-worker.php（Lambda のハンドラー）

use WPPack\Component\Messenger\Bridge\Sqs\Handler\SqsEventHandler;
use WPPack\Component\Messenger\Handler\HandlerLocator;
use WPPack\Component\Messenger\MessageBus;
use WPPack\Component\Messenger\Middleware\HandleMessageMiddleware;
use WPPack\Component\Messenger\Serializer\JsonSerializer;
use WPPack\Component\Scheduler\Bridge\EventBridge\Handler\ActionSchedulerMessageHandler;
use WPPack\Component\Scheduler\Bridge\EventBridge\Handler\WpCronMessageHandler;
use WPPack\Component\Scheduler\Message\ActionSchedulerMessage;
use WPPack\Component\Scheduler\Message\WpCronMessage;

require __DIR__ . '/vendor/autoload.php';

$handlers = new HandlerLocator([
    WpCronMessage::class => [new WpCronMessageHandler()],
    ActionSchedulerMessage::class => [new ActionSchedulerMessageHandler(scheduler: $scheduler)],
    CleanupMessage::class => [new CleanupMessageHandler()],
]);

return new SqsEventHandler(
    wordpressPath: '/var/task/web/wp',
    messageBus: new MessageBus([new HandleMessageMiddleware($handlers)]),
    serializer: new JsonSerializer(),
);
```

独自のハンドラーは、メッセージを引数に取る `__invoke()` を持つクラスです:

```php
use WPPack\Component\Messenger\Attribute\AsMessageHandler;

#[AsMessageHandler]
final class CleanupMessageHandler
{
    public function __invoke(CleanupMessage $message): void
    {
        // クリーンアップ処理
    }
}
```

## 制限事項

- **タイムゾーン**: スケジュールは UTC で作られます。cron 式は UTC で書いてください
- **最小間隔**: 1 分です。1 分未満の間隔は 1 分に、分の端数は切り上げになります
- **マルチサイト**: 予定は、登録したサイトで実行されます（コンシューマーが `switch_to_blog()` で切り替えます）。コンシューマーが読み込むのはメインサイトのプラグインなので、予定を実行するプラグインは、ネットワーク全体かメインサイトでも有効にしてください

## 関連ドキュメント

- [EventBridgeScheduler コンポーネント](../components/scheduler/eventbridge-scheduler.md)
- [Scheduler コンポーネント](../components/scheduler/README.md)
- [SqsMessenger コンポーネント](../components/messenger/sqs-messenger.md)
