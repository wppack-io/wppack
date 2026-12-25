# EventBridge reference

English | [日本語](../../../ja/components/scheduler/eventbridge/reference.md)

This page describes the conversion rules, the values shown in the AWS console and the extension points. It is not needed for normal use.

The namespace is `WPPack\Component\Scheduler\Bridge\EventBridge\`.

## Expressions

`EventBridgeScheduleFactory` turns a schedule into an EventBridge expression.

| Schedule | EventBridge expression |
|---|---|
| Every 5 minutes | `rate(5 minutes)` |
| Every day | `rate(24 hours)` |
| Every 90 seconds | `rate(2 minutes)` (rounded up) |
| `0 3 * * *` | `cron(0 3 * * ? *)` |
| `0 9 * * 1-5` | `cron(0 9 ? * 2,3,4,5,6 *)` |
| Once, 2030-01-01 09:00 UTC | `at(2030-01-01T09:00:00)` |

- **Day of the week**: 0–7 of cron (0 and 7 are Sunday) become 1–7 of EventBridge (1 is Sunday). Names such as `MON` stay as they are.
- **Day of the month and day of the week**: EventBridge needs `?` for one of them. If both are given, the day of the week is ignored.
- **Cron expressions without exactly five fields** throw an `InvalidArgumentException`.
- **Times in the past**: a one-time schedule is set to 5 seconds from now.

## Start date

A `StartDate` makes the first run fall on the time WordPress planned.

| Schedule | `StartDate` |
|---|---|
| Recurring WP-Cron events, Action Scheduler actions with an interval | The first planned time, or the next one if that has passed |
| Action Scheduler actions with a cron expression | One second before the first planned time. None if that has passed |
| Your own messages | `from` of `IntervalTrigger`. Without it there is none, and the schedule starts when it is registered |

## Schedule names

For your own messages, the name is the ID you pass to `schedule()`. For WP-Cron and Action Scheduler, `ScheduleIdGenerator` makes it.

| Kind | Format |
|---|---|
| WP-Cron, recurring | `wpcron_{hook}_{hash of the arguments}` |
| WP-Cron, once | `wpcron_{hook}_{hash of the arguments}_{timestamp}` |
| WP-Cron, longer than 64 characters or with characters that are not allowed | `wpcron_{hash of the whole name}` |
| Action Scheduler | `as_{hash of the hook and arguments}_{action ID}` |

## Schedule group names

`MultisiteScheduleGroupResolver` decides them: `wppack` for the main site and `wppack_{site ID}` for the others. Change the `wppack` part with `prefix`. A group that does not exist is created when a schedule is registered.

To name them differently, implement `ScheduleGroupResolverInterface` and pass it to `EventBridgeScheduler`.

## The message in SQS

`SqsPayloadFactory` makes it.

```json
{
    "headers": {
        "type": "WPPack\\Component\\Scheduler\\Message\\WpCronMessage",
        "stamps": []
    },
    "body": "{\"hook\":\"my_hook\",\"key\":\"26547885847c8f1611db48d84c0d9913\",\"schedule\":\"hourly\",\"timestamp\":0,\"scheduledTime\":\"<aws.scheduler.scheduled-time>\",\"scheduleId\":\"wpcron_my_hook_…\"}"
}
```

- On a multisite, `stamps` holds the ID of the site (`MultisiteStamp`).
- A message of WP-Cron does not hold the arguments. `key` is a hash of them, which finds the event that is stored in WordPress when it runs.
- EventBridge fills in `scheduledTime` with the planned time of each run. When it is registered, the value is `<aws.scheduler.scheduled-time>`.

## Passing an expression directly

```php
$scheduler->createScheduleRaw(
    scheduleId: 'my-schedule',
    expression: 'rate(1 hour)',
    payload: (new SqsPayloadFactory())->create(new SyncMessage()),
    autoDelete: false,                                   // true deletes the schedule after it ran
    startDate: new \DateTimeImmutable('tomorrow 03:00'), // optional
);
```

## WordPress hooks used by the replacements

| `WpCronInterceptor` | What it does |
|---|---|
| `pre_schedule_event` | Saves the event in the database and registers it with EventBridge |
| `pre_reschedule_event` | Updates only the database. EventBridge does the repeating |
| `pre_unschedule_event`, `pre_clear_scheduled_hook`, `pre_unschedule_hook` | Delete from the database and EventBridge. A recurring event run with `wp cron event run` stays in EventBridge |
| `pre_get_scheduled_event` | Leaves out one-time events that have failed, so that they can be scheduled again |
| `pre_get_ready_cron_jobs` | Returns an empty array, so that WordPress runs nothing |

| `ActionSchedulerInterceptor` | What it does |
|---|---|
| `action_scheduler_stored_action` | Registers the action with EventBridge |
| `action_scheduler_canceled_action`, `action_scheduler_bulk_cancel_actions` | Delete from EventBridge |
| `action_scheduler_begin_execute` | Deletes from EventBridge when the action is run in the admin or with WP-CLI |
| `action_scheduler_queue_runner_concurrent_batches` | Returns `0`, which stops the automatic runs |
| `action_scheduler_before_process_queue` | Registers actions that were left behind again |
| `action_scheduler_failure_period` | At least 900 seconds before an action in progress counts as failed |

`unregister()` removes them, on both.

## Classes

| Class | Role |
|---|---|
| `EventBridgeScheduler` | Registers, updates and deletes schedules |
| `EventBridgeScheduleFactory` | Turns schedules into expressions |
| `SqsPayloadFactory` | Makes the messages |
| `MultisiteScheduleGroupResolver` | Names the schedule groups |
| `ScheduleIdGenerator` | Names the schedules |
| `Interceptor\WpCronInterceptor` / `Interceptor\ActionSchedulerInterceptor` | Replace WP-Cron and Action Scheduler |
| `Handler\WpCronMessageHandler` / `Handler\ActionSchedulerMessageHandler` | Run the work on Lambda |
| `Synchronization\ScheduleSynchronizer` | Makes the schedules match the events |
| `Collector\WpCronCollector` / `Collector\ActionSchedulerCollector` | Read the existing events, for the synchronizer |
| `Exception\EventBridgeException` | A failed EventBridge operation |
