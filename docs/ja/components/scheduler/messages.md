# 予定の定義

[English](../../../components/scheduler/messages.md) | 日本語

実行する処理と時刻の定義方法を説明します。登録方法は [Scheduler](README.md#最初の予定を作成する) を参照してください。

## 一覧

| 実行時刻 | 定義 |
|---|---|
| 5 分ごと | `RecurringMessage::every('5 minutes', $message)` |
| 毎日（登録した時刻から 24 時間ごと） | `RecurringMessage::every('1 day', $message)` |
| 毎日 3:00 | `RecurringMessage::cron('0 3 * * *', $message)` |
| 毎週月曜 9:00 | `RecurringMessage::cron('0 9 * * 1', $message)` |
| WordPress の `daily` や `hourly` | `RecurringMessage::schedule('daily', $message)` |
| 30 分後に 1 回 | `OneTimeMessage::delay('30 minutes', $message)` |
| 指定した日時に 1 回 | `OneTimeMessage::at($dateTime, $message)` |

`$message` には、独自に定義したメッセージクラスのオブジェクトを指定します。`RecurringMessage` と `OneTimeMessage` は `WPPack\Component\Scheduler\Message\` にあります。

## 繰り返し実行する

### 間隔を指定する

```php
RecurringMessage::every('30 minutes', new SyncMessage());
RecurringMessage::every('2 hours', new ReportMessage());
```

指定できる単位は `second`、`minute`、`hour`、`day`、`week` です（複数形も可）。

> [!NOTE]
> EventBridge の間隔は分単位です。1 分未満の間隔は 1 分になり、端数は切り上げられます。WP-Cron では、間隔にかかわらず、サイトへのアクセスがない間は実行されません。

### 時刻を指定する

```php
RecurringMessage::cron('0 3 * * *', new BackupMessage());     // 毎日 3:00
RecurringMessage::cron('*/15 * * * *', new CheckMessage());   // 15 分ごと
```

- **WP-Cron は cron 式に対応していません。** `WpCronScheduler` に渡すと、`LogicException` がスローされます。
- **EventBridge では、時刻は UTC として扱われます。** 日本時間の 3:00 は `0 18 * * *` と指定します。

### WordPress のスケジュール名を指定する

```php
RecurringMessage::schedule('hourly', new SyncMessage());
```

WordPress の `hourly`、`twicedaily`、`daily`、`weekly` と、`cron_schedules` フィルターで追加した名前を指定できます。登録されていない名前を指定すると、`InvalidArgumentException` がスローされます。

## 1 回だけ実行する

```php
OneTimeMessage::delay('30 minutes', new ReminderMessage());
OneTimeMessage::delaySeconds(1800, new ReminderMessage());
OneTimeMessage::at(new \DateTimeImmutable('2030-01-01 09:00', wp_timezone()), new CampaignMessage());
```

`delay()` に指定できる単位は `second`、`minute`、`hour`、`day` です。`week` には対応していません。

## 複数の予定をまとめる

複数の予定は、1 つのクラスにまとめて定義できます。

```php
use WPPack\Component\Scheduler\Message\RecurringMessage;
use WPPack\Component\Scheduler\Schedule;
use WPPack\Component\Scheduler\ScheduleProviderInterface;

final class MaintenanceSchedule implements ScheduleProviderInterface
{
    public function getSchedule(): Schedule
    {
        return (new Schedule())
            ->add(RecurringMessage::every('1 day', new CleanupMessage())->name('cleanup'))
            ->add(RecurringMessage::every('1 hour', new SyncMessage())->name('sync'));
    }
}
```

定義した予定は自動では登録されません。`name()` で設定した名前を ID として、次のように登録します。

```php
foreach ((new MaintenanceSchedule())->getSchedule()->getMessages() as $message) {
    if (!$scheduler->has($message->getName())) {
        $scheduler->schedule($message->getName(), $message);
    }
}
```

> [!NOTE]
> `#[AsSchedule]` アトリビュートを読み取る処理は、まだ実装されていません。アトリビュートを付けても、予定は自動登録されません。

## Trigger を直接指定する

上記のメソッドは、内部で Trigger（実行時刻を決定するオブジェクト）を生成します。開始日時を指定する場合などは、Trigger を直接渡します。

```php
use WPPack\Component\Scheduler\Trigger\IntervalTrigger;

RecurringMessage::trigger(
    new IntervalTrigger(3600, from: new \DateTimeImmutable('tomorrow 03:00')),
    new SyncMessage(),
);
```

| Trigger | 対応するメソッド | WP-Cron | Action Scheduler | EventBridge |
|---|---|---|---|---|
| `IntervalTrigger` | `every()` | ○ | ○ | ○ |
| `CronExpressionTrigger` | `cron()` | × | ○ | ○ |
| `WpCronScheduleTrigger` | `schedule()` | ○ | ○ | ○ |
| `DateTimeTrigger` | `at()`、`delay()` | ○ | ○ | ○ |
| `JitterTrigger` | なし | △ | △ | △ |

`JitterTrigger` は、内部の Trigger の実行時刻にランダムな遅延を加えます。ただし、いずれのバックエンドも内部の Trigger のみを登録するため、**実際の実行時刻には反映されません**。

`TriggerInterface` を実装した独自の Trigger は、いずれのバックエンドにも登録できません。
