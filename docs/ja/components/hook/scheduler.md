# Scheduler Named Hook アトリビュート

[English](../../../components/hook/scheduler.md) | 日本語

WP-Cron のフック（イベントの実行、スケジュールの登録と解除）に対応するアトリビュートです。名前空間は `WPPack\Component\Hook\Attribute\Scheduler\Action` と `WPPack\Component\Hook\Attribute\Scheduler\Filter` です。使い方は [Hook](README.md) を参照してください。

## アクション

| アトリビュート | WordPress フック | 説明 |
|---|---|---|
| `#[ScheduledEventAction(string $event)]` | `{event}` | WP-Cron のイベントの実行時に処理を実行する |

## フィルター

| アトリビュート | WordPress フック | 説明 |
|---|---|---|
| `#[CronSchedulesFilter]` | `cron_schedules` | cron の間隔を追加する |
| `#[PreScheduleEventFilter]` | `pre_schedule_event` | イベントの登録を変更、中止する |
| `#[PreUnscheduleEventFilter]` | `pre_unschedule_event` | イベントの解除を変更、中止する |
| `#[ScheduleEventFilter]` | `schedule_event` | 登録するイベントを変更する |
| `#[GetScheduleFilter]` | `get_schedule` | イベントの間隔の取得結果を変更する |

## 使用上の補足

`event` にはイベントのフック名を指定します。

## 例

```php
use WPPack\Component\Hook\Attribute\Scheduler\Action\ScheduledEventAction;
use WPPack\Component\Hook\Attribute\Scheduler\Filter\CronSchedulesFilter;
use WPPack\Component\Hook\Attribute\Scheduler\Filter\GetScheduleFilter;
use WPPack\Component\Hook\Attribute\Scheduler\Filter\PreScheduleEventFilter;
use WPPack\Component\Hook\Attribute\Scheduler\Filter\PreUnscheduleEventFilter;
use WPPack\Component\Hook\Attribute\Scheduler\Filter\ScheduleEventFilter;

final class CronSubscriber
{
    #[ScheduledEventAction('my_plugin_sync')]
    public function sync(array $args = []): void
    {
        // イベントの処理
    }

    #[CronSchedulesFilter]
    public function addInterval(array $schedules): array
    {
        $schedules['five_minutes'] = [
            'interval' => 300,
            'display' => __('Every 5 Minutes', 'my-plugin'),
        ];

        return $schedules;
    }

    // 登録済みのイベントを重複して登録しない
    #[PreScheduleEventFilter]
    public function preventDuplicates(
        null|bool|\WP_Error $pre,
        \stdClass $event,
        bool $wpError,
    ): null|bool|\WP_Error {
        // WP-Cron は繰り返しイベントを自身で再登録するため、中止しない
        if (wp_doing_cron() || $event->hook !== 'my_plugin_sync' || !wp_next_scheduled($event->hook, $event->args)) {
            return $pre;
        }

        return $wpError
            ? new \WP_Error('duplicate_event', __('This event is already scheduled', 'my-plugin'))
            : false;
    }

    #[PreUnscheduleEventFilter]
    public function protectEvent(
        null|bool|\WP_Error $pre,
        int $timestamp,
        string $hook,
        array $args,
        bool $wpError,
    ): null|bool|\WP_Error {
        // WP-Cron は実行するイベントを自身で解除するため、中止しない
        if (wp_doing_cron() || $hook !== 'my_plugin_health_check' || current_user_can('manage_options')) {
            return $pre;
        }

        return $wpError
            ? new \WP_Error('protected_event', __('Cannot unschedule this event', 'my-plugin'))
            : false;
    }

    #[ScheduleEventFilter]
    public function modifyEvent(\stdClass|false $event): \stdClass|false
    {
        return $event;
    }

    #[GetScheduleFilter]
    public function filterSchedule(string|false $schedule): string|false
    {
        return $schedule;
    }
}
```
