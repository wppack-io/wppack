# Backends

English | [日本語](../../ja/components/scheduler/backends.md)

This page describes the usage and limits of each backend. For help with the choice, see [Scheduler](README.md#choosing-a-backend).

## Common operations

All backends implement `SchedulerInterface` and are used in the same way.

| Method | What it does |
|---|---|
| `schedule($id, $message)` | Registers a schedule, replacing one with the same ID |
| `unschedule($id)` | Removes it. Does nothing if there is none |
| `has($id)` | Whether it is registered |
| `getNextRunDate($id)` | The next run, or `null` if it is not known (always `null` on EventBridge) |

`createScheduleRaw()` is for EventBridge only. The other backends throw a `LogicException` (`NullScheduler` does nothing).

## WP-Cron

```php
use WPPack\Component\Scheduler\Scheduler\WpCronScheduler;

$scheduler = new WpCronScheduler();
```

- The ID of the schedule is the name of the hook. Receive it with `add_action()` ([example](README.md#2-register-the-hook-that-calls-the-handler)).
- Cron expressions are not supported. To run at a set time, use Action Scheduler or EventBridge.
- It runs when someone visits the site, so work can run late.
- If a schedule cannot be registered, it throws a `SchedulerException`.

## Action Scheduler

This needs the [Action Scheduler](https://actionscheduler.org/) plugin.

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

- **Call it on `action_scheduler_init` or later.**
- You receive the message as with WP-Cron: `add_action()` on the hook named like the ID.
- `group` is `wppack` by default. You can filter by it in the admin.
- `unschedule()` cancels every pending action whose hook is the ID, **whatever its group**. Choose an ID that no other plugin uses.
- Without Action Scheduler, it throws a `SchedulerException`.

## EventBridge

See [Running on EventBridge](eventbridge/README.md).

## Testing

`NullScheduler` is a test implementation that keeps the registered schedules in memory. It does not run them.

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

Handlers can be tested by calling them directly: `(new CleanupHandler())(new CleanupMessage(days: 7))`.

## Related pages

- [Registering the scheduler hooks with attributes](../hook/scheduler.md)
