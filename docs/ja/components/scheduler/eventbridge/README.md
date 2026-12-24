# EventBridge で実行する

[English](../../../../components/scheduler/eventbridge/README.md) | 日本語

Amazon EventBridge Scheduler が時刻を管理し、Lambda が処理を実行します。サイトへのアクセスの有無にかかわらず指定時刻に実行されるため、サーバーレス環境に適しています。

```mermaid
flowchart LR
    wp["WordPress"] -->|"予定を登録"| eb["EventBridge Scheduler"]
    eb -->|"指定時刻にメッセージを送信"| sqs["Amazon SQS"]
    sqs -->|"起動"| lambda["Lambda<br/>（WordPress を読み込み、処理を実行）"]
```

## 目的別の案内

| 目的 | ページ |
|---|---|
| 環境を構築する（必須） | このページ |
| 既存の WP-Cron の予定を EventBridge で実行する | [WP-Cron の置き換え](wp-cron.md) |
| WooCommerce などが使用する Action Scheduler を EventBridge で実行する | [Action Scheduler の置き換え](action-scheduler.md) |
| 独自のメッセージを予定する | このページの[独自のメッセージを予定する](#独自のメッセージを予定する) |
| 実行されない、重複して実行される、登録に失敗する場合の対処を確認する | [運用とトラブルシューティング](operations.md) |
| 式の変換規則、スケジュール名、メッセージの形式を調べる | [リファレンス](reference.md) |

## 環境の構築

1. [AWS のリソースを作成する](#1-aws-のリソースを作成する)
2. [WordPress を設定する](#2-wordpress-を設定する)
3. [Lambda でメッセージを処理する](#3-lambda-でメッセージを処理する)

> [!IMPORTANT]
> WP-Cron または Action Scheduler を置き換えると、WordPress は予定を実行しなくなります。**Lambda まで正常に動作することを確認してから**切り替えてください。

```bash
composer require wppack/eventbridge-scheduler wppack/sqs-messenger
```

### 1. AWS のリソースを作成する

| リソース | 設定 |
|---|---|
| SQS のキュー（標準キュー） | 可視性タイムアウトを Lambda 関数のタイムアウトの 6 倍以上に設定し、デッドレターキューを設定する。FIFO キューには対応していない |
| Lambda 関数 | トリガーに上記のキューを設定し、`ReportBatchItemFailures` を有効にする |
| IAM ロール | EventBridge から SQS への送信を許可する |
| IAM ポリシー | WordPress と Lambda によるスケジュールの操作を許可する |

スケジュールグループの作成は不要です。サイトごとのグループ（`wppack`、`wppack_2`、`wppack_3` など）は、最初の予定を登録するときに自動的に作成されます。グループ数の上限は、既定では 1 リージョンあたり 500 です。サイト数がこれを超える場合は、AWS に上限の引き上げを申請してください。

<details>
<summary>EventBridge から SQS への送信を許可する IAM ロール</summary>

信頼ポリシーで `scheduler.amazonaws.com` に `sts:AssumeRole` を許可し、次の権限を付与します。

```json
{
    "Version": "2012-10-17",
    "Statement": [
        {
            "Effect": "Allow",
            "Action": "sqs:SendMessage",
            "Resource": "arn:aws:sqs:ap-northeast-1:123456789012:wppack"
        }
    ]
}
```

</details>

<details>
<summary>WordPress と Lambda に付与する IAM ポリシー</summary>

```json
{
    "Version": "2012-10-17",
    "Statement": [
        {
            "Effect": "Allow",
            "Action": [
                "scheduler:CreateSchedule",
                "scheduler:UpdateSchedule",
                "scheduler:DeleteSchedule",
                "scheduler:GetSchedule"
            ],
            "Resource": [
                "arn:aws:scheduler:ap-northeast-1:123456789012:schedule/wppack/*",
                "arn:aws:scheduler:ap-northeast-1:123456789012:schedule/wppack_*/*"
            ]
        },
        {
            "Effect": "Allow",
            "Action": "scheduler:CreateScheduleGroup",
            "Resource": [
                "arn:aws:scheduler:ap-northeast-1:123456789012:schedule-group/wppack",
                "arn:aws:scheduler:ap-northeast-1:123456789012:schedule-group/wppack_*"
            ]
        },
        {
            "Effect": "Allow",
            "Action": "iam:PassRole",
            "Resource": "arn:aws:iam::123456789012:role/EventBridgeSchedulerRole",
            "Condition": {
                "StringEquals": {
                    "iam:PassedToService": "scheduler.amazonaws.com"
                }
            }
        }
    ]
}
```

</details>

### 2. WordPress を設定する

次の設定は WordPress と Lambda の両方で使用するため、独立したファイルに記述します。

```php
<?php
// eventbridge.php

use AsyncAws\Scheduler\SchedulerClient;
use WPPack\Component\Scheduler\Bridge\EventBridge\EventBridgeScheduleFactory;
use WPPack\Component\Scheduler\Bridge\EventBridge\EventBridgeScheduler;
use WPPack\Component\Scheduler\Bridge\EventBridge\MultisiteScheduleGroupResolver;
use WPPack\Component\Scheduler\Bridge\EventBridge\SqsPayloadFactory;

return new EventBridgeScheduler(
    schedulerClient: new SchedulerClient(['region' => 'ap-northeast-1']),
    scheduleFactory: new EventBridgeScheduleFactory(),
    payloadFactory: new SqsPayloadFactory(),
    groupResolver: new MultisiteScheduleGroupResolver(prefix: 'wppack'),
    targetArn: 'arn:aws:sqs:ap-northeast-1:123456789012:wppack',
    roleArn: 'arn:aws:iam::123456789012:role/EventBridgeSchedulerRole',
);
```

`targetArn` には SQS キューの ARN、`roleArn` には手順 1 で作成した IAM ロールの ARN を指定します。

### 3. Lambda でメッセージを処理する

使用する機能に対応するハンドラーのみを登録します。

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

$scheduler = require __DIR__ . '/eventbridge.php';

$handlers = new HandlerLocator([
    WpCronMessage::class => [new WpCronMessageHandler()],                                      // WP-Cron
    ActionSchedulerMessage::class => [new ActionSchedulerMessageHandler(scheduler: $scheduler)], // Action Scheduler
    CleanupMessage::class => [new CleanupHandler()],                                           // 独自のメッセージ
]);

return new SqsEventHandler(
    wordpressPath: '/var/task/web/wp',
    messageBus: new MessageBus([new HandleMessageMiddleware($handlers)]),
    serializer: new JsonSerializer(),
);
```

## 独自のメッセージを予定する

```php
use WPPack\Component\Scheduler\Message\RecurringMessage;

$scheduler = require __DIR__ . '/eventbridge.php';

$scheduler->schedule('cleanup', RecurringMessage::cron('0 18 * * *', new CleanupMessage()));
```

同じ ID を指定すると、既存の予定が更新されます。1 回だけの予定は、実行後に EventBridge によって削除されます。操作に失敗すると、`EventBridgeException` がスローされます。

`has()` と `schedule()` は、呼び出すたびに AWS の API を使用します。リクエストごとではなく、プラグインの有効化時または WP-CLI コマンドで登録してください。

## 制限事項

- **タイムゾーン**: 時刻は UTC として扱われます。日本時間の 3:00 は、cron 式では `0 18 * * *` と指定します。
- **間隔**: 分単位です。1 分未満の間隔は 1 分になり、端数は切り上げられます。
- **重複実行**: 同じ処理が複数回実行される場合があります。処理は冪等になるように実装してください（[詳細](operations.md#処理が重複して実行される)）。
- **マルチサイト**: 予定を処理するプラグインは、ネットワーク全体またはメインサイトで有効にしてください。Lambda は登録元のサイトに切り替えて処理を実行しますが、読み込まれるのはメインサイトのプラグインです。
