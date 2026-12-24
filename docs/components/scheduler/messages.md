# Defining schedules

English | [日本語](../../ja/components/scheduler/messages.md)

This page describes how to define the work to run and its time. To register a schedule, see [Scheduler](README.md#create-your-first-schedule).

## Overview

| Time | Definition |
|---|---|
| Every 5 minutes | `RecurringMessage::every('5 minutes', $message)` |
| Every day (each 24 hours from when it was registered) | `RecurringMessage::every('1 day', $message)` |
| Every day at 3:00 | `RecurringMessage::cron('0 3 * * *', $message)` |
| Every Monday at 9:00 | `RecurringMessage::cron('0 9 * * 1', $message)` |
| `daily`, `hourly` and so on of WordPress | `RecurringMessage::schedule('daily', $message)` |
| Once, in 30 minutes | `OneTimeMessage::delay('30 minutes', $message)` |
| Once, at a given time | `OneTimeMessage::at($dateTime, $message)` |

`$message` is an object of your own message class. `RecurringMessage` and `OneTimeMessage` are in `WPPack\Component\Scheduler\Message\`.

## Recurring schedules

### At an interval

```php
RecurringMessage::every('30 minutes', new SyncMessage());
RecurringMessage::every('2 hours', new ReportMessage());
```

The units are `second`, `minute`, `hour`, `day` and `week`, singular or plural.

> [!NOTE]
> EventBridge counts in minutes: less than a minute becomes one minute, and fractions are rounded up. WP-Cron runs nothing while the site has no visitors, whatever the interval.

### At a set time

```php
RecurringMessage::cron('0 3 * * *', new BackupMessage());     // every day at 3:00
RecurringMessage::cron('*/15 * * * *', new CheckMessage());   // every 15 minutes
```

- **WP-Cron does not support cron expressions.** `WpCronScheduler` throws a `LogicException`.
- **EventBridge evaluates times in UTC.** For 3:00 in Tokyo, specify `0 18 * * *`.

### With a schedule name of WordPress

```php
RecurringMessage::schedule('hourly', new SyncMessage());
```

You can use `hourly`, `twicedaily`, `daily` and `weekly` of WordPress, and names added with the `cron_schedules` filter. An unknown name throws an `InvalidArgumentException`.

## One-time schedules

```php
OneTimeMessage::delay('30 minutes', new ReminderMessage());
OneTimeMessage::delaySeconds(1800, new ReminderMessage());
OneTimeMessage::at(new \DateTimeImmutable('2030-01-01 09:00', wp_timezone()), new CampaignMessage());
```

The units of `delay()` are `second`, `minute`, `hour` and `day`. `week` is not supported.

## Grouping schedules

Several schedules can be defined in one class.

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

The schedules are not registered automatically. Register them as follows, with the name set by `name()` as the ID.

```php
foreach ((new MaintenanceSchedule())->getSchedule()->getMessages() as $message) {
    if (!$scheduler->has($message->getName())) {
        $scheduler->schedule($message->getName(), $message);
    }
}
```

> [!NOTE]
> Reading the `#[AsSchedule]` attribute is not implemented yet. Adding it does not register the schedules.

## Using triggers directly

The methods above create a trigger, the object that determines when to run. Pass a trigger directly to set a start time, for example.

```php
use WPPack\Component\Scheduler\Trigger\IntervalTrigger;

RecurringMessage::trigger(
    new IntervalTrigger(3600, from: new \DateTimeImmutable('tomorrow 03:00')),
    new SyncMessage(),
);
```

| Trigger | Created by | WP-Cron | Action Scheduler | EventBridge |
|---|---|---|---|---|
| `IntervalTrigger` | `every()` | Yes | Yes | Yes |
| `CronExpressionTrigger` | `cron()` | No | Yes | Yes |
| `WpCronScheduleTrigger` | `schedule()` | Yes | Yes | Yes |
| `DateTimeTrigger` | `at()`, `delay()` | Yes | Yes | Yes |
| `JitterTrigger` | – | Partly | Partly | Partly |

`JitterTrigger` delays the times of another trigger at random. However, all three backends register only the inner trigger, so **the actual runs are not delayed**.

Custom triggers that implement `TriggerInterface` cannot be registered with any of the three backends.
