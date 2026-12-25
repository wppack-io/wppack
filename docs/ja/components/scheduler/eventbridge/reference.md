# EventBridge リファレンス

[English](../../../../components/scheduler/eventbridge/reference.md) | 日本語

式の変換規則、AWS コンソールに表示される値の意味、拡張方法を説明します。通常の使用では参照する必要はありません。

名前空間は `WPPack\Component\Scheduler\Bridge\EventBridge\` です。

## 時刻の式の変換

`EventBridgeScheduleFactory` が、予定を EventBridge の式に変換します。

| 予定 | EventBridge の式 |
|---|---|
| 5 分ごと | `rate(5 minutes)` |
| 1 日ごと | `rate(24 hours)` |
| 90 秒ごと | `rate(2 minutes)`（分に切り上げ） |
| `0 3 * * *` | `cron(0 3 * * ? *)` |
| `0 9 * * 1-5` | `cron(0 9 ? * 2,3,4,5,6 *)` |
| 2030-01-01 09:00 UTC に 1 回 | `at(2030-01-01T09:00:00)` |

- **曜日**: cron の 0〜7（0 と 7 が日曜）を、EventBridge の 1〜7（1 が日曜）に変換します。`MON` のような名前はそのまま使います。
- **日と曜日**: EventBridge では一方を `?` にする必要があります。両方を指定した式では、曜日の指定を無視します。
- **5 フィールド以外の cron 式**: `InvalidArgumentException` がスローされます。
- **過去の日時**: 1 回だけの予定では、5 秒後の時刻に置き換えます。

## 開始日時

初回の実行が WordPress の予定時刻に一致するように、`StartDate` を設定します。

| 予定 | `StartDate` |
|---|---|
| WP-Cron の繰り返し、Action Scheduler の一定間隔 | 初回の予定時刻。過去の場合は次回の予定時刻 |
| Action Scheduler の cron 式 | 初回の予定時刻の 1 秒前。過去の場合は設定しない |
| 独自のメッセージ | `IntervalTrigger` の `from`。指定がない場合は設定せず、登録時から開始する |

## スケジュールの名前

独自のメッセージでは、`schedule()` に指定した ID を使用します。WP-Cron と Action Scheduler では、`ScheduleIdGenerator` が生成します。

| 種類 | 形式 |
|---|---|
| WP-Cron（繰り返し） | `wpcron_{フック名}_{引数のハッシュ}` |
| WP-Cron（1 回） | `wpcron_{フック名}_{引数のハッシュ}_{タイムスタンプ}` |
| WP-Cron（64 文字を超える場合、または使用できない文字を含む場合） | `wpcron_{全体のハッシュ}` |
| Action Scheduler | `as_{フック名と引数のハッシュ}_{アクションの ID}` |

## スケジュールグループの名前

`MultisiteScheduleGroupResolver` が決定します。メインサイトは `wppack`、ほかのサイトは `wppack_{サイトの ID}` です。`wppack` の部分は `prefix` で変更できます。グループが存在しない場合は、予定の登録時に作成されます。

命名規則を変更する場合は、`ScheduleGroupResolverInterface` を実装して `EventBridgeScheduler` に渡します。

## SQS メッセージの形式

`SqsPayloadFactory` が生成します。

```json
{
    "headers": {
        "type": "WPPack\\Component\\Scheduler\\Message\\WpCronMessage",
        "stamps": []
    },
    "body": "{\"hook\":\"my_hook\",\"key\":\"26547885847c8f1611db48d84c0d9913\",\"schedule\":\"hourly\",\"timestamp\":0,\"scheduledTime\":\"<aws.scheduler.scheduled-time>\",\"scheduleId\":\"wpcron_my_hook_…\"}"
}
```

- マルチサイトでは、`stamps` にサイトの ID が含まれます（`MultisiteStamp`）。
- WP-Cron のメッセージに引数は含まれません。`key` は引数のハッシュで、実行時に WordPress に保存されている予定を特定するために使用します。
- `scheduledTime` には、EventBridge が実行ごとの予定時刻を設定します。登録時の値は `<aws.scheduler.scheduled-time>` です。

## 式を直接指定する

```php
$scheduler->createScheduleRaw(
    scheduleId: 'my-schedule',
    expression: 'rate(1 hour)',
    payload: (new SqsPayloadFactory())->create(new SyncMessage()),
    autoDelete: false,                                   // true の場合、実行後に削除する
    startDate: new \DateTimeImmutable('tomorrow 03:00'), // 省略可
);
```

## 置き換えに使用する WordPress のフック

| `WpCronInterceptor` | 動作 |
|---|---|
| `pre_schedule_event` | DB に保存し、EventBridge に登録する |
| `pre_reschedule_event` | DB のみを更新する。繰り返しは EventBridge が行う |
| `pre_unschedule_event`、`pre_clear_scheduled_hook`、`pre_unschedule_hook` | DB と EventBridge から削除する。`wp cron event run` で実行した繰り返しの予定は、EventBridge に残す |
| `pre_get_scheduled_event` | 実行に失敗した 1 回だけの予定を除く。同じ予定を再び登録できるようにするため |
| `pre_get_ready_cron_jobs` | 空の配列を返し、WordPress による実行を停止する |

| `ActionSchedulerInterceptor` | 動作 |
|---|---|
| `action_scheduler_stored_action` | EventBridge に登録する |
| `action_scheduler_canceled_action`、`action_scheduler_bulk_cancel_actions` | EventBridge から削除する |
| `action_scheduler_begin_execute` | 管理画面や WP-CLI で実行するときに、EventBridge から削除する |
| `action_scheduler_queue_runner_concurrent_batches` | `0` を返し、自動実行を停止する |
| `action_scheduler_before_process_queue` | 実行されていないアクションを再登録する |
| `action_scheduler_failure_period` | 実行中のアクションを失敗とみなすまでの時間を、900 秒以上にする |

いずれも `unregister()` で解除できます。

## クラス

| クラス | 役割 |
|---|---|
| `EventBridgeScheduler` | 予定の登録・更新・削除 |
| `EventBridgeScheduleFactory` | 時刻の式の変換 |
| `SqsPayloadFactory` | メッセージの作成 |
| `MultisiteScheduleGroupResolver` | スケジュールグループの名前 |
| `ScheduleIdGenerator` | スケジュールの名前 |
| `Interceptor\WpCronInterceptor` / `Interceptor\ActionSchedulerInterceptor` | WP-Cron と Action Scheduler の置き換え |
| `Handler\WpCronMessageHandler` / `Handler\ActionSchedulerMessageHandler` | Lambda での実行 |
| `Synchronization\ScheduleSynchronizer` | 予定とスケジュールの同期 |
| `Collector\WpCronCollector` / `Collector\ActionSchedulerCollector` | 登録済みの予定の取得（同期で使用） |
| `Exception\EventBridgeException` | EventBridge の操作の失敗 |
