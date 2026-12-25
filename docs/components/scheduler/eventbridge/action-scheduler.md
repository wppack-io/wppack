# Replacing Action Scheduler

English | [日本語](../../../ja/components/scheduler/eventbridge/action-scheduler.md)

Runs the actions of Action Scheduler, as used by WooCommerce, on EventBridge. Code that calls `as_schedule_single_action()` and the like stays as it is.

First [set up EventBridge](README.md#setting-up).

## Switching over

Register `ActionSchedulerInterceptor` in an mu-plugin. You can use it together with the [replacement of WP-Cron](wp-cron.md).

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
    logger: $logger, // a PSR-3 logger; without one, failures are not recorded
);
$interceptor->register();
```

Register the actions that already exist with [`ScheduleSynchronizer`](wp-cron.md#switching-over) and `actionScheduler: true` (and `wpCron: false` unless you replaced WP-Cron too), on `action_scheduler_init` or later. You can run it any number of times.

On Lambda, register `ActionSchedulerMessageHandler` ([example](README.md#3-process-messages-on-lambda)). Always pass it the `scheduler`: it removes the schedules of actions that were cancelled or deleted.

> [!NOTE]
> Call `synchronize()` after updating from an earlier version too. Older schedules do not send their planned time, so duplicate runs of recurring actions cannot be prevented.

## Behavior after switching

| | Behavior |
|---|---|
| The `as_*()` functions, and listing and cancelling in the admin | Work as before |
| **Run** in the admin | Runs the action at once and deletes its EventBridge schedule |
| Automatic runs by Action Scheduler | **Stop** |
| Recurring actions | No new action is created for each run. A single action stays `pending` |
| Recurring actions that keep failing | Are not stopped automatically |

## Action status

| Event | One-time action | Recurring action |
|---|---|---|
| It succeeded | `complete` | Stays `pending`, with its next planned time |
| It threw an error | `failed`, with the error in the log. Runs again when SQS retries | Stays `pending`, with the error in the log. Runs again when SQS retries |
| Lambda crashed | Stays `in-progress`. Runs again with a message that arrives after 15 minutes | That run is skipped. The next one runs as planned |
| The same message arrived again | Does not run | Does not run |

When the retries run out, a one-time action ends as `failed`. Fix the cause, then schedule it again if you need it.

The 15 minutes are the longest a Lambda function can run. If the timeout of yours is shorter, you can lower them, for example with `new ActionSchedulerMessageHandler(scheduler: $scheduler, claimTimeout: 300)`. **Do not go below the timeout of the function**, or an action can run again while it is still running.

## How it works

```mermaid
sequenceDiagram
    participant P as Plugin
    participant W as Action Scheduler (database)
    participant E as EventBridge
    participant L as Lambda

    P->>W: as_schedule_single_action()
    W->>E: Create the schedule
    Note over E,L: At the scheduled time (through SQS)
    E->>L: Message
    L->>W: Claim the action
    alt Claimed
        L->>L: Run the hook
        L->>W: Record the result
    else Already run or cancelled
        L->>L: Do nothing
    end
```

A claim marks an action so that two Lambda functions do not run it at the same time. It works only with the standard store of Action Scheduler, the database.

## Notes

- For a recurring action, `as_next_scheduled_action()` returns the date of the **first** run.
- Cron expressions that EventBridge cannot express, such as those with a sixth field for the year, cannot be registered. The error is logged and the action does not run.
- In a cron expression with both a day of the month and a day of the week, the day of the week is ignored.
