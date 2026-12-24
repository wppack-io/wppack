# バックエンド

[English](../../../components/scheduler/backends.md) | 日本語

各バックエンドの使用方法と注意事項を説明します。選択の基準は [Scheduler](README.md#バックエンドの選択) を参照してください。

## 共通の操作

すべてのバックエンドは `SchedulerInterface` を実装しており、共通の方法で操作できます。

| メソッド | 動作 |
|---|---|
| `schedule($id, $message)` | 予定を登録する。同じ ID の予定がある場合は置き換える |
| `unschedule($id)` | 予定を解除する。存在しない場合は何もしない |
| `has($id)` | 予定が登録されているかを返す |
| `getNextRunDate($id)` | 次回の実行日時を返す。取得できない場合は `null`（EventBridge では常に `null`） |

`createScheduleRaw()` は EventBridge 専用です。ほかのバックエンドで呼び出すと、`LogicException` がスローされます（`NullScheduler` では何も行いません）。

## WP-Cron

```php
use WPPack\Component\Scheduler\Scheduler\WpCronScheduler;

$scheduler = new WpCronScheduler();
```

- 予定の ID がフック名として使用されます。`add_action()` でフックを登録してください（[例](README.md#2-ハンドラーを呼び出すフックを登録する)）。
- cron 式には対応していません。時刻を指定する場合は、Action Scheduler または EventBridge を使用してください。
- サイトへのアクセスを契機に実行されるため、実行が遅れる場合があります。
- 登録に失敗すると、`SchedulerException` がスローされます。

## Action Scheduler

[Action Scheduler](https://actionscheduler.org/) プラグインが必要です。

```php
use WPPack\Component\Scheduler\Message\RecurringMessage;
use WPPack\Component\Scheduler\Scheduler\ActionSchedulerScheduler;

add_action('action_scheduler_init', static function (): void {
    $scheduler = new ActionSchedulerScheduler(group: 'my-plugin');

    if (!$scheduler->has('nightly-cleanup')) {
        $scheduler->schedule('nightly-cleanup', RecurringMessage::cron('0 3 * * *', new CleanupMessage()));
    }
});
```

- **`action_scheduler_init` アクション以降に呼び出してください。**
- WP-Cron と同様に、ID と同名のフックを `add_action()` で登録します。
- `group` の既定値は `wppack` です。管理画面での絞り込みに使用できます。
- `unschedule()` は、フック名が ID と一致する待機中のアクションを、**グループにかかわらずすべて**取り消します。ほかのプラグインと重複しない ID を使用してください。
- Action Scheduler が読み込まれていない場合は、`SchedulerException` がスローされます。

## EventBridge

[EventBridge で実行する](eventbridge/README.md)を参照してください。

## テスト

`NullScheduler` は、登録された予定をメモリに保持するテスト用の実装です。処理は実行しません。

```php
use PHPUnit\Framework\TestCase;
use WPPack\Component\Scheduler\Message\RecurringMessage;
use WPPack\Component\Scheduler\Scheduler\NullScheduler;

final class CleanupScheduleTest extends TestCase
{
    public function testCleanupIsScheduled(): void
    {
        $scheduler = new NullScheduler();

        $scheduler->schedule('cleanup', RecurringMessage::every('1 day', new CleanupMessage()));

        self::assertTrue($scheduler->has('cleanup'));
        self::assertInstanceOf(CleanupMessage::class, $scheduler->getSchedules()['cleanup']->getMessage());
    }
}
```

ハンドラーは、`(new CleanupHandler())(new CleanupMessage(days: 7))` のように直接呼び出してテストできます。

## 関連ページ

- [アトリビュートによる Scheduler のフックの登録](../hook/scheduler.md)
