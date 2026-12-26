# Scheduler named hook attributes

English | [日本語](../../ja/components/hook/scheduler.md)

Attributes for the hooks of WP-Cron (running, scheduling and unscheduling events). The namespaces are `WPPack\Component\Hook\Attribute\Scheduler\Action` and `WPPack\Component\Hook\Attribute\Scheduler\Filter`. For usage, see [Hook](README.md).

## Actions

| Attribute | WordPress hook | Description |
|---|---|---|
| `#[ScheduledEventAction(string $event)]` | `{event}` | Run when a WP-Cron event fires |

## Filters

| Attribute | WordPress hook | Description |
|---|---|---|
| `#[CronSchedulesFilter]` | `cron_schedules` | Add cron intervals |
| `#[PreScheduleEventFilter]` | `pre_schedule_event` | Change or prevent the scheduling of an event |
| `#[PreUnscheduleEventFilter]` | `pre_unschedule_event` | Change or prevent the unscheduling of an event |
| `#[ScheduleEventFilter]` | `schedule_event` | Change the event to schedule |
| `#[GetScheduleFilter]` | `get_schedule` | Change the retrieved schedule of an event |

## Notes

`event` is the hook name of the event.

## Example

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
        // Work of the event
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

    // Do not schedule an event that is already scheduled
    #[PreScheduleEventFilter]
    public function preventDuplicates(
        null|bool|\WP_Error $pre,
        \stdClass $event,
        bool $wpError,
    ): null|bool|\WP_Error {
        // WP-Cron reschedules recurring events itself, so do not prevent that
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
        // WP-Cron unschedules the events it runs, so do not prevent that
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
