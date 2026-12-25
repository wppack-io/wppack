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
| コードを書かずに、プラグインで WP-Cron と Action Scheduler を置き換える | [EventBridgeSchedulerPlugin](../../../plugins/eventbridge-scheduler-plugin.md) |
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
| SQS のキュー（標準キュー） | 可視性タイムアウトを Lambda 関数のタイムアウトの 6 倍以上に設定し、デッドレターキューを設定する。FIFO キューは不要（[理由](operations.md#fifo-キューが不要な理由)） |
| Lambda 関数 | トリガーに上記のキューを設定し、**バッチサイズを 1** にして、`ReportBatchItemFailures` を有効にする |
| IAM ロール | EventBridge から SQS への送信を許可する |
| IAM ポリシー | WordPress と Lambda によるスケジュールの操作を許可する |

スケジュールグループの作成は不要です。サイトごとのグループ（`wppack`、`wppack_2`、`wppack_3` など）は、最初の予定を登録するときに自動的に作成されます。グループ数の上限は、既定では 1 リージョンあたり 500 です。サイト数がこれを超える場合は、AWS に上限の引き上げを申請してください。

<details>
<summary>EventBridge から SQS への送信を許可する IAM ロール</summary>

信頼ポリシーは次のとおりです。`aws:SourceAccount` には自分のアカウント ID を指定します。これにより、ほかの AWS アカウントを経由したロールの使用を防ぎます。

```json
{
    "Version": "2012-10-17",
    "Statement": [
        {
            "Effect": "Allow",
            "Principal": { "Service": "scheduler.amazonaws.com" },
            "Action": "sts:AssumeRole",
            "Condition": {
                "StringEquals": {
                    "aws:SourceAccount": "123456789012"
                }
            }
        }
    ]
}
```

付与する権限は次のとおりです。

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

`wppack_*` を含む 2 つの ARN は、マルチサイトのメインサイト以外で使用します。`wppack_staging` など別の環境のグループにも一致するため、単体サイトでは削除してください。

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
            "Action": "scheduler:ListSchedules",
            "Resource": "*"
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
    WpCronMessage::class => [new WpCronMessageHandler(scheduler: $scheduler)],                   // WP-Cron
    ActionSchedulerMessage::class => [new ActionSchedulerMessageHandler(scheduler: $scheduler)], // Action Scheduler
    CleanupMessage::class => [new CleanupHandler()],                                           // 独自のメッセージ
]);

return new SqsEventHandler(
    wordpressPath: '/var/task/web/wp',
    messageBus: new MessageBus([new HandleMessageMiddleware($handlers)]),
    serializer: new JsonSerializer(),
    handlerLocator: $handlers, // ハンドラーのあるメッセージだけを処理する
);
```

WordPress は、メッセージを登録したサイトとして、そのサイトで有効なプラグインとテーマとともに読み込まれます。1 つのプロセスで WordPress を読み込めるのは 1 回だけなので、次の 2 つが必要です。

- **バッチサイズは 1 にする。** 既定値は 10 です。1 回の起動に複数のサイトのメッセージが含まれると、最初のメッセージと異なるサイトの分は失敗として扱われ、再配信されます。
- **起動ごとに新しいプロセスで処理する。** Bref では既定の動作です。`BREF_LOOP_MAX` は設定しないでください。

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
- **重複実行**: WP-Cron と Action Scheduler の予定では防止されます。独自のメッセージは複数回実行される場合があるため、処理を冪等に実装してください（[詳細](operations.md#重複実行の防止)）。
