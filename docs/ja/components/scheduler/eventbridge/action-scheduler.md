# Action Scheduler の置き換え

[English](../../../../components/scheduler/eventbridge/action-scheduler.md) | 日本語

WooCommerce などが使用する Action Scheduler のアクションを、EventBridge で実行します。`as_schedule_single_action()` などを呼び出すコードを変更する必要はありません。

事前に [EventBridge の環境を構築](README.md#環境の構築)してください。

## 切り替え手順

mu-plugin で `ActionSchedulerInterceptor` を登録します。[WP-Cron の置き換え](wp-cron.md)と併用できます。

```php
<?php
// wp-content/mu-plugins/eventbridge-action-scheduler.php

use WPPack\Component\Scheduler\Bridge\EventBridge\EventBridgeScheduleFactory;
use WPPack\Component\Scheduler\Bridge\EventBridge\Interceptor\ActionSchedulerInterceptor;
use WPPack\Component\Scheduler\Bridge\EventBridge\SqsPayloadFactory;

$interceptor = new ActionSchedulerInterceptor(
    scheduler: require '/path/to/eventbridge.php',
    scheduleFactory: new EventBridgeScheduleFactory(),
    payloadFactory: new SqsPayloadFactory(),
    logger: $logger, // PSR-3 ロガー。省略すると、登録の失敗が記録されない
);
$interceptor->register();
```

既存のアクションは、[`ScheduleSynchronizer`](wp-cron.md#切り替え手順) に `actionScheduler: true` を指定して EventBridge に登録します。WP-Cron を置き換えていない場合は、`wpCron: false` も指定します。Action Scheduler の初期化後（`action_scheduler_init` アクション以降）に実行してください。何度実行しても構いません。

Lambda には `ActionSchedulerMessageHandler` を登録します（[例](README.md#3-lambda-でメッセージを処理する)）。`scheduler` は必ず指定してください。取り消しまたは削除されたアクションのスケジュールを削除するために使用します。

> [!NOTE]
> 以前のバージョンから更新した場合も、`synchronize()` を実行してください。以前のバージョンで作成されたスケジュールは予定時刻を送信しないため、繰り返しのアクションの重複実行を防止できません。

## 切り替え後の動作

| | 動作 |
|---|---|
| `as_*()` 関数、管理画面での一覧表示と取り消し | 変更なし |
| 管理画面の「実行」 | 即時に実行され、EventBridge のスケジュールは削除される |
| Action Scheduler による自動実行 | **停止する** |
| 繰り返しのアクション | 実行ごとに新しいアクションは作成されず、1 つのアクションが `pending`（待機中）のまま維持される |
| 失敗が続く繰り返しのアクション | 自動では停止しない |

## アクションの状態

| 事象 | 1 回だけのアクション | 繰り返しのアクション |
|---|---|---|
| 成功 | `complete` になる | `pending` のまま、次回の予定時刻に更新される |
| 例外の発生 | `failed` になり、エラーがログに記録される。SQS の再試行時に再実行される | `pending` のまま、エラーがログに記録される。SQS の再試行時に再実行される |
| Lambda の異常終了 | `in-progress` のまま残る。15 分経過後に届いたメッセージで再実行される | その回は実行されない。次回は予定どおり実行される |
| メッセージの重複配信 | 実行されない | 実行されない |

再試行の上限に達すると、1 回だけのアクションは `failed` で終了します。原因を解消したうえで、必要に応じて再登録してください。

15 分という既定値は、Lambda 関数の最長の実行時間に基づきます。関数のタイムアウトがこれより短い場合は、`new ActionSchedulerMessageHandler(scheduler: $scheduler, claimTimeout: 300)` のように短縮できます。**関数のタイムアウトより短い値は指定しないでください。** 実行中のアクションが重複して実行される可能性があります。

## 処理の流れ

```mermaid
sequenceDiagram
    participant P as プラグイン
    participant W as Action Scheduler（DB）
    participant E as EventBridge
    participant L as Lambda

    P->>W: as_schedule_single_action()
    W->>E: スケジュールを作成
    Note over E,L: 指定時刻（SQS を経由）
    E->>L: メッセージ
    L->>W: アクションを確保
    alt 確保に成功
        L->>L: フックを実行
        L->>W: 結果を記録
    else 実行済み・取り消し済み
        L->>L: 何もしない
    end
```

「確保」は、同じアクションが複数の Lambda で同時に実行されることを防ぐ処理です。Action Scheduler の標準のデータストア（データベース）でのみ機能します。

## 注意事項

- `as_next_scheduled_action()` は、繰り返しのアクションでは**初回の日時**を返します。
- 年を含む 6 フィールドの cron 式など、EventBridge で表現できない式は登録できません。エラーがログに記録され、アクションは実行されません。
- 日と曜日の両方を指定した cron 式では、曜日の指定が無視されます。
