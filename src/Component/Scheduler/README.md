# WPPack Scheduler

[![codecov](https://img.shields.io/codecov/c/github/wppack-io/wppack?component=scheduler)](https://codecov.io/github/wppack-io/wppack)

Task scheduler with recurring and one-time message support for WordPress. Runs on WP-Cron, Action Scheduler or Amazon EventBridge.

## Installation

```bash
composer require wppack/scheduler
```

## Usage

### Define Schedules

```php
use WPPack\Component\Scheduler\Message\RecurringMessage;
use WPPack\Component\Scheduler\Schedule;
use WPPack\Component\Scheduler\ScheduleProviderInterface;

final class MaintenanceScheduleProvider implements ScheduleProviderInterface
{
    public function getSchedule(): Schedule
    {
        return (new Schedule())
            ->add(RecurringMessage::every('1 day', new CleanupMessage())->name('cleanup'))
            ->add(RecurringMessage::every('1 hour', new SyncMessage())->name('sync'));
    }
}
```

Providers are not registered automatically. Pass each message to a backend (see below):

```php
use WPPack\Component\Scheduler\Scheduler\WpCronScheduler;

$scheduler = new WpCronScheduler();

foreach ((new MaintenanceScheduleProvider())->getSchedule()->getMessages() as $message) {
    if (!$scheduler->has($message->getName())) {
        $scheduler->schedule($message->getName(), $message);
    }
}
```

### RecurringMessage

```php
// Cron expression (not with WpCronScheduler)
RecurringMessage::cron('0 9 * * 1', new WeeklyReportMessage());

// Interval
RecurringMessage::every('30 minutes', new FrequentMessage());

// Presets
RecurringMessage::cron('@daily', new DailyMessage());
RecurringMessage::cron('@hourly', new HourlyMessage());
```

## Backend Selection

`wppack/scheduler` ships `WpCronScheduler`, `ActionSchedulerScheduler`, and `NullScheduler` for tests. `EventBridgeScheduler` is in the `wppack/eventbridge-scheduler` bridge.

| Backend | Requires | CronExpression | Interval | DateTime | Notes |
|---------|----------|:-:|:-:|:-:|-------|
| `WpCronScheduler` | WordPress core | ❌ | ✅ | ✅ | Uses `wp_schedule_event()` / `wp_schedule_single_event()`. No cron-expression support — WP-Cron itself has none. |
| `ActionSchedulerScheduler` | `woocommerce/action-scheduler` plugin | ✅ | ✅ | ✅ | Uses `as_schedule_cron_action()` / `as_schedule_recurring_action()` / `as_schedule_single_action()`. Recommended for full cron support with no cloud dependency. |
| `EventBridgeScheduler` (bridge) | AWS EventBridge + SQS + `wppack/eventbridge-scheduler` | ✅ | ✅ | ✅ | Precise, durable, serverless-friendly. Schedules fire even when no PHP request arrives. |

`WpCronScheduler` and `ActionSchedulerScheduler` use the `$scheduleId` as the hook name and pass the message as one serialized argument. Dispatch it to `wppack/messenger` in a callback on that hook:

```php
add_action('cleanup', static function (string $payload) use ($messageBus): void {
    $messageBus->dispatch(unserialize(base64_decode($payload)));
});
```

`EventBridgeScheduler` uses the `$scheduleId` as the schedule name and sends the message to SQS as JSON. The SQS consumer of `wppack/sqs-messenger` dispatches it.

The EventBridge bridge also provides **opt-in takeover interceptors** (`WpCronInterceptor`, `ActionSchedulerInterceptor`) that redirect existing `wp_schedule_event()` / `as_schedule_*()` calls to EventBridge. Call `$interceptor->register()` only if you want EventBridge to become the sole executor. Without it, WP-Cron and Action Scheduler keep running locally. The plugin [`wppack/eventbridge-scheduler-plugin`](../../Plugin/EventBridgeSchedulerPlugin/) does this for you, with settings pages and WP-CLI commands.

## Documentation

See [docs/components/scheduler/](../../../docs/components/scheduler/) for full documentation.

## License

MIT
