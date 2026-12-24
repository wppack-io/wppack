# EventBridgeScheduler component

English | [日本語](../../ja/components/scheduler/eventbridge-scheduler.md)

**Package:** `wppack/eventbridge-scheduler`
**Namespace:** `WPPack\Component\Scheduler\Bridge\EventBridge\`
**Category:** Substrate (Async & Delivery)

The Amazon EventBridge Scheduler backend for the Scheduler component. It provides reliable scheduling that does not depend on WP-Cron, and processes messages on time through EventBridge → SQS → Lambda.

## Installation

```bash
composer require wppack/eventbridge-scheduler
```

## What is EventBridge Scheduler

[Amazon EventBridge Scheduler](https://docs.aws.amazon.com/scheduler/latest/UserGuide/what-is-scheduler.html) is a fully managed scheduling service from AWS.

Comparison with WP-Cron:

| | WP-Cron | EventBridge Scheduler |
|---|---------|----------------------|
| Trigger | Fires on page access | Fired by AWS on the server side |
| Precision | Delayed when there is no traffic | Precise to the second |
| Reliability | Depends on traffic | Covered by the AWS SLA |
| Serverless | Not supported | Native support |
| Scalability | Single process | Automatic scaling |
| Cost | Free (server load) | Charged per schedule |

## Architecture

### Through SchedulerInterface (direct use)

```mermaid
flowchart TB
    subgraph wp["WordPress"]
        schedule["EventBridgeScheduler::schedule($id, $message)"]
        convert["EventBridgeScheduleFactory: Trigger → Expression<br/>SqsPayloadFactory: Message → SQS payload"]
        client["SchedulerClient::createSchedule()"]
        schedule --> convert --> client
    end
    subgraph eb["EventBridge Scheduler"]
        rule["rate() / cron() / at() schedule"]
    end
    subgraph sqs["Amazon SQS"]
        queue["Message queue"]
    end
    subgraph lambda["Lambda (Bref)"]
        handler["SqsEventHandler → MessageBus → Handler"]
    end
    client --> rule
    rule -->|"when the schedule runs"| queue
    queue -->|"Lambda trigger"| handler
```

### WP-Cron interception (full intercept + local state)

Keeps the existing WP-Cron API and replaces its backend with EventBridge. This is the same approach as Cavalcade (humanmade/Cavalcade).

```mermaid
sequenceDiagram
    participant P as Plugin / WordPress
    participant I as WpCronInterceptor
    participant D as wp_options.cron
    participant E as EventBridge Scheduler
    participant Q as Amazon SQS
    participant L as Lambda

    P->>I: wp_schedule_event()<br/>pre_schedule_event filter
    I->>D: Write the event (DB first, always persisted)
    I->>E: Create a rate(1 hour) schedule (best effort)
    Note over I,E: On failure, log and continue
    I-->>P: true (the event is scheduled)

    Note over E,L: At the scheduled time
    E->>Q: WpCronMessage
    Q->>L: Invoke (SqsEventHandler, MessageBus)
    L->>L: WpCronMessageHandler<br/>do_action_ref_array($hook, $args)<br/>(existing callbacks run)
    L->>D: Update the next run time
```

**Design:**
- **Write**: Intercept with `pre_*` filters → DB first (always persisted in `wp_options.cron`) + EventBridge on a best-effort basis (on failure, log and continue)
- **Read**: Read directly from `wp_options.cron` (fast, compatible with admin tools)
- **Execution**: Return an empty array from `pre_get_ready_cron_jobs` → local execution is disabled, and EventBridge is the sole executor
- **First run**: `rate()` schedules get a `StartDate`, so they begin at the time WordPress planned (or at the next planned time if that has passed)
- **Recovery**: If creating EventBridge schedules fails, `synchronize()` can recover all of them from the state in the database

## EventBridgeScheduler

The EventBridge implementation of `SchedulerInterface`. `schedule()` / `unschedule()` / `has()` create, update, delete, and check EventBridge schedules.

```php
use WPPack\Component\Scheduler\Bridge\EventBridge\EventBridgeScheduler;
use WPPack\Component\Scheduler\Bridge\EventBridge\MultisiteScheduleGroupResolver;

// See the quick start for the complete setup
$scheduler = new EventBridgeScheduler(
    schedulerClient: $schedulerClient,        // async-aws SchedulerClient
    scheduleFactory: $scheduleFactory,        // EventBridgeScheduleFactory
    payloadFactory: $payloadFactory,          // SqsPayloadFactory
    groupResolver: new MultisiteScheduleGroupResolver(),  // ScheduleGroupResolverInterface
    targetArn: 'arn:aws:sqs:...:wppack',     // SQS target ARN
    roleArn: 'arn:aws:iam::...:role/...',    // IAM role ARN
);
```

Schedules are evaluated in UTC (`ScheduleExpressionTimezone: UTC`). Write cron expressions in UTC. If an operation fails, an `EventBridgeException` is thrown.

### schedule()

Converts the trigger of the `ScheduledMessage` to an EventBridge expression and creates a schedule that targets SQS. If a schedule with the same ID exists, it is updated. EventBridge deletes one-time `at()` schedules after they run.

The `from` of `IntervalTrigger` is passed on as the `StartDate` (or the next planned time if it has passed). Without it, a `rate()` schedule begins when it is created.

```php
use WPPack\Component\Scheduler\Message\RecurringMessage;

$scheduler->schedule(
    'daily-cleanup',
    RecurringMessage::schedule('daily', new CleanupMessage()),
);
```

### unschedule()

```php
$scheduler->unschedule('daily-cleanup');
```

If the schedule does not exist, nothing happens.

### has()

```php
if ($scheduler->has('daily-cleanup')) {
    // The schedule exists
}
```

### getNextRunDate()

Always returns `null`, because the EventBridge Scheduler API does not return the next run time.

### createScheduleRaw()

Creates an EventBridge schedule directly, without a trigger. `WpCronInterceptor` and `ActionSchedulerInterceptor` use it internally.

```php
$scheduler->createScheduleRaw(
    scheduleId: 'wpcron_my_hook_abcdef12',
    expression: 'rate(1 hour)',
    payload: '{"headers":{"type":"..."},"body":"..."}',
    autoDelete: false,
    startDate: new \DateTimeImmutable('tomorrow 03:00'),  // First run of a rate() schedule. If omitted, it begins at once
);
```

## WP-Cron interception

### WpCronInterceptor

Intercepts the WP-Cron API with `pre_*` filters and creates schedules in EventBridge.

```php
use WPPack\Component\Scheduler\Bridge\EventBridge\EventBridgeScheduleFactory;
use WPPack\Component\Scheduler\Bridge\EventBridge\Interceptor\WpCronInterceptor;
use WPPack\Component\Scheduler\Bridge\EventBridge\SqsPayloadFactory;

$interceptor = new WpCronInterceptor(
    scheduler: $eventBridgeScheduler,
    scheduleFactory: new EventBridgeScheduleFactory(),
    payloadFactory: new SqsPayloadFactory(),
    logger: $logger,  // ?LoggerInterface: logs EventBridge failures
);

$interceptor->register();   // Add the filters
$interceptor->unregister(); // Remove the filters
```

#### Intercepted filters

| WordPress filter | Method | Behavior |
|---------------------|---------|------|
| `pre_schedule_event` | `onPreScheduleEvent()` | DB first: update the local cron → best effort: create the EventBridge schedule → `true` |
| `pre_reschedule_event` | `onPreRescheduleEvent()` | Updates only the local cron (rate() repeats by itself) → `true` |
| `pre_unschedule_event` | `onPreUnscheduleEvent()` | DB first: delete from the local cron → best effort: delete the EventBridge schedule → `true` |
| `pre_clear_scheduled_hook` | `onPreClearScheduledHook()` | Deletes all schedules for hook+args (EventBridge on a best-effort basis) → number deleted |
| `pre_unschedule_hook` | `onPreUnscheduleHook()` | Deletes all schedules for the hook (EventBridge on a best-effort basis) → number deleted |
| `pre_get_ready_cron_jobs` | `onPreGetReadyCronJobs()` | Returns `[]` (disables local execution) |

`register()` defines `DISABLE_WP_CRON` as `true` if it is not defined, which disables `spawn_cron()` completely.

### WpCronMessageHandler

The handler that processes WP-Cron messages on Lambda. It has the `#[AsMessageHandler]` attribute.

```php
// Called through the MessageBus once registered in the HandlerLocator
// 1. do_action_ref_array($hook, $args): existing callbacks run
// 2. Recurring: updates the next run time in wp_options.cron
// 3. Single: deletes the event from wp_options.cron
```

It must be registered in the `HandlerLocator` of the consumer. Either register it in the DI container and use `RegisterMessageHandlersPass` (see [Registering handlers automatically](../messenger/README.md#registering-handlers-automatically)), or register it by hand.

```php
use WPPack\Component\Messenger\Handler\HandlerLocator;
use WPPack\Component\Scheduler\Bridge\EventBridge\Handler\ActionSchedulerMessageHandler;
use WPPack\Component\Scheduler\Bridge\EventBridge\Handler\WpCronMessageHandler;
use WPPack\Component\Scheduler\Message\ActionSchedulerMessage;
use WPPack\Component\Scheduler\Message\WpCronMessage;

$handlerLocator = new HandlerLocator([
    WpCronMessage::class => [new WpCronMessageHandler()],
    ActionSchedulerMessage::class => [new ActionSchedulerMessageHandler(scheduler: $scheduler)],
]);
```

`$scheduler` is the `EventBridgeScheduler`. It lets the handler remove the schedule of an action that has ended ([details](#actionschedulermessagehandler)).

A recurring event has exactly one entry in `wp_options.cron`: each run replaces it with the entry of the next run.

### WpCronMessage

A POPO message that represents a WP-Cron event. It can be serialized and deserialized with `JsonSerializer`.

```php
use WPPack\Component\Scheduler\Message\WpCronMessage;

$message = new WpCronMessage(
    hook: 'my_cron_hook',
    args: ['arg1', 'arg2'],
    schedule: 'hourly',  // Recurring: schedule name, single: false
    timestamp: 1700000000,
);
```

### ScheduleIdGenerator

Generates an EventBridge schedule name (64 characters at most) deterministically from the `(hook, args, schedule, timestamp)` of a WP-Cron event.

| Kind | Format | Example |
|------|------------|-----|
| Recurring | `wpcron_{hook}_{md5(json(args))[0:8]}` | `wpcron_my_hook_a1b2c3d4` |
| Single | `wpcron_{hook}_{md5(json(args))[0:8]}_{timestamp}` | `wpcron_my_hook_a1b2c3d4_1700000000` |
| Over 64 characters, or with characters other than `0-9a-zA-Z_.-` (such as `/` in the hook name) | `wpcron_{md5(full_id)[0:32]}` | `wpcron_abcdef1234567890...` |
| Action Scheduler | `as_{md5(hook+json(args))[0:16]}_{actionId}` | `as_abcdef1234567890_42` |

### WpCronCollector

For the initial migration. Collects all WP-Cron events from `_get_cron_array()`.

```php
use WPPack\Component\Scheduler\Bridge\EventBridge\Collector\WpCronCollector;

$collector = new WpCronCollector();
$events = $collector->collect();
// → list<array{hook, args, schedule, interval, timestamp}>
```

## EventBridgeScheduleFactory

Converts a `TriggerInterface` to an EventBridge Scheduler expression.

### Trigger → EventBridge conversion

| Trigger | EventBridge expression | Example |
|---------|---------------|-----|
| `IntervalTrigger` | `rate(N minutes)` / `rate(N hours)` | `rate(5 minutes)` |
| `WpCronScheduleTrigger` | `rate(N minutes)` / `rate(N hours)` | `rate(24 hours)` |
| `CronExpressionTrigger` | `cron(expr)` | `cron(0 3 * * ? *)` |
| `DateTimeTrigger` | `at(datetime)` (converted to UTC) | `at(2024-12-31T23:59:59)` |
| `JitterTrigger` | Delegated to the inner trigger (the jitter has no effect) | — |

A one-time schedule that is already due (an overdue event, or an async action) gets a time 5 seconds from now. AWS does not document what `at()` does with a time in the past.

### Choosing the unit of a rate expression

| Interval | Expression |
|------------|-----|
| Less than 60 seconds | `rate(1 minute)`, the minimum granularity of EventBridge |
| Multiple of 3600 seconds | `rate(N hours)` |
| Anything else | `rate(N minutes)`, with fractions of a minute rounded up |

When N is 1, the expression is `rate(1 minute)` / `rate(1 hour)`.

### Converting cron expressions

Converts a WordPress cron expression (5 fields) to an EventBridge cron expression (6 fields, with `?`).

```
WordPress:    */15 * * * *
EventBridge:  cron(*/15 * * * ? *)

WordPress:    0 9 * * 1-5
EventBridge:  cron(0 9 ? * 2,3,4,5,6 *)
```

- Day-of-week numbers are converted from 0-7 in cron (0 and 7 are Sunday) to 1-7 in EventBridge (1 is Sunday). Ranges are listed day by day. Names such as `MON` are kept as is
- EventBridge requires `?` for either the day of the month or the day of the week, so the one that is `*` becomes `?`. If both are given, the day of the month is used and the day of the week is ignored
- An expression that does not have 5 fields throws an `InvalidArgumentException`

### Converting directly from a WP-Cron interval

`fromWpCronInterval()` converts a WP-Cron interval (in seconds) directly to a rate expression.

```php
$factory = new EventBridgeScheduleFactory();
$factory->fromWpCronInterval(3600);    // → ['expression' => 'rate(1 hour)', 'type' => 'rate']
$factory->fromTimestamp(4102444800);   // → ['expression' => 'at(2100-01-01T00:00:00)', 'type' => 'at']
                                       //   A time that has passed becomes one 5 seconds from now

// Start of a rate() schedule: the first planned time, or the next one if that has passed
$factory->startDate(1700000000, 3600); // → DateTimeImmutable
```

## Multisite support

### MultisiteScheduleGroupResolver

On multisite, each blog has its own schedule group. The resolver implements `ScheduleGroupResolverInterface`; inject it into `EventBridgeScheduler`, and operations go to the right group even after `switch_to_blog()`.

Schedule groups are not created automatically. Create every group you use beforehand (one per site on multisite). Without the group, creating a schedule fails.

```bash
aws scheduler create-schedule-group --name wppack
aws scheduler create-schedule-group --name wppack_2
```

On multisite, `SqsPayloadFactory` records the current site in the message with a `MultisiteStamp`, and the consumer switches to that site to run it. Switching does not load the plugins of another site, so activate the plugin that runs the event for the whole network or on the main site.

```php
use WPPack\Component\Scheduler\Bridge\EventBridge\MultisiteScheduleGroupResolver;

// Default prefix: 'wppack'
$resolver = new MultisiteScheduleGroupResolver();

// Custom prefix
$resolver = new MultisiteScheduleGroupResolver(prefix: 'myapp');

$groupName = $resolver->resolve();     // Current blog
$groupName = $resolver->resolve(3);    // Specific blog
```

### Group names

| Blog ID | Group name (prefix: `wppack`) |
|----------|-----------|
| 1 (main) | `wppack` |
| 2 | `wppack_2` |
| 3 | `wppack_3` |

## SqsPayloadFactory

Builds the payload that EventBridge passes to SQS. It encodes messages in the same format as `JsonSerializer`, so the existing `SqsEventHandler` can process them as is.

```php
use WPPack\Component\Scheduler\Bridge\EventBridge\SqsPayloadFactory;

$factory = new SqsPayloadFactory();

// Any message object + stamps
$payload = $factory->create($message, $stamps);

// Create directly from a WP-Cron event
$payload = $factory->createForWpCronEvent(
    hook: 'my_hook',
    args: ['arg1'],
    schedule: 'hourly',
    timestamp: 1700000000,
);
```

### Payload structure

The payload that EventBridge sends to SQS is in the format that `SqsEventHandler` can process (the encoded result of `JsonSerializer`).

```json
{
    "headers": {
        "type": "WPPack\\Component\\Scheduler\\Message\\WpCronMessage",
        "stamps": []
    },
    "body": "{\"hook\":\"my_hook\",\"args\":[\"arg1\"],\"schedule\":\"hourly\",\"timestamp\":1700000000}"
}
```

On multisite, `stamps` contains a `MultisiteStamp`.

```json
{
    "WPPack\\Component\\Messenger\\Stamp\\MultisiteStamp": [{"blogId": 3}]
}
```

## Configuration

This package does not read any constants or environment variables itself. Pass the group name and the ARNs to the constructors in your own code.

### Environment variables

```bash
# AWS region (read by async-aws)
AWS_REGION=ap-northeast-1
```

### wp-config.php constants

The constant names are examples. The [quick start](#quick-start) uses these constants.

```php
// EventBridge schedule group name (the prefix of MultisiteScheduleGroupResolver)
define('WPPACK_SCHEDULER_GROUP', 'wppack');

// SQS target ARN
define('WPPACK_SCHEDULER_TARGET_ARN', 'arn:aws:sqs:ap-northeast-1:123456789012:wppack');

// IAM role ARN (for EventBridge to send to SQS)
define('WPPACK_SCHEDULER_ROLE_ARN', 'arn:aws:iam::123456789012:role/EventBridgeSchedulerRole');
```

## AWS IAM policies

### For the WordPress application

Create, update, and delete EventBridge schedules:

```json
{
    "Version": "2012-10-17",
    "Statement": [
        {
            "Effect": "Allow",
            "Action": [
                "scheduler:CreateSchedule",
                "scheduler:UpdateSchedule",
                "scheduler:DeleteSchedule",
                "scheduler:GetSchedule"
            ],
            "Resource": [
                "arn:aws:scheduler:ap-northeast-1:123456789012:schedule/wppack/*",
                "arn:aws:scheduler:ap-northeast-1:123456789012:schedule/wppack_*/*"
            ]
        },
        {
            "Effect": "Allow",
            "Action": "iam:PassRole",
            "Resource": "arn:aws:iam::123456789012:role/EventBridgeSchedulerRole",
            "Condition": {
                "StringEquals": {
                    "iam:PassedToService": "scheduler.amazonaws.com"
                }
            }
        }
    ]
}
```

### For the EventBridge execution role

The role with which EventBridge sends messages to SQS (its trust policy allows `sts:AssumeRole` for `scheduler.amazonaws.com`):

```json
{
    "Version": "2012-10-17",
    "Statement": [
        {
            "Effect": "Allow",
            "Action": "sqs:SendMessage",
            "Resource": "arn:aws:sqs:ap-northeast-1:123456789012:wppack"
        }
    ]
}
```

## Quick start

### Through SchedulerInterface

```php
use AsyncAws\Scheduler\SchedulerClient;
use WPPack\Component\Scheduler\Bridge\EventBridge\EventBridgeScheduler;
use WPPack\Component\Scheduler\Bridge\EventBridge\EventBridgeScheduleFactory;
use WPPack\Component\Scheduler\Bridge\EventBridge\MultisiteScheduleGroupResolver;
use WPPack\Component\Scheduler\Bridge\EventBridge\SqsPayloadFactory;
use WPPack\Component\Scheduler\Message\RecurringMessage;

$scheduler = new EventBridgeScheduler(
    schedulerClient: new SchedulerClient(['region' => 'ap-northeast-1']),
    scheduleFactory: new EventBridgeScheduleFactory(),
    payloadFactory: new SqsPayloadFactory(),
    groupResolver: new MultisiteScheduleGroupResolver(prefix: WPPACK_SCHEDULER_GROUP),
    targetArn: WPPACK_SCHEDULER_TARGET_ARN,
    roleArn: WPPACK_SCHEDULER_ROLE_ARN,
);

$scheduler->schedule(
    'daily-cleanup',
    RecurringMessage::schedule('daily', new CleanupMessage()),
);
```

### WP-Cron interception

```php
use WPPack\Component\Scheduler\Bridge\EventBridge\EventBridgeScheduleFactory;
use WPPack\Component\Scheduler\Bridge\EventBridge\Interceptor\WpCronInterceptor;
use WPPack\Component\Scheduler\Bridge\EventBridge\SqsPayloadFactory;

// Not registered automatically, so call register() yourself
$interceptor = new WpCronInterceptor(
    scheduler: $eventBridgeScheduler,
    scheduleFactory: new EventBridgeScheduleFactory(),
    payloadFactory: new SqsPayloadFactory(),
    logger: $logger,  // ?LoggerInterface
);
$interceptor->register();

// From here on, the existing WP-Cron API works as is
wp_schedule_event(time(), 'hourly', 'my_hook', ['arg1']);
// → A rate(1 hour) schedule is created in EventBridge
```

## Action Scheduler interception

### Architecture: post-store hook + queue runner disabled

Unlike WP-Cron, Action Scheduler (AS) has no uniform pre-filter such as `pre_schedule_event`. Instead, the `action_scheduler_stored_action` (post-store) hook creates the EventBridge schedule after AS saves the action to the database. The local AS store is left as is, which keeps the admin screens compatible.

```mermaid
sequenceDiagram
    participant P as Plugin / WordPress
    participant D as AS store (database)
    participant I as ActionSchedulerInterceptor
    participant E as EventBridge Scheduler
    participant Q as Amazon SQS
    participant L as Lambda

    P->>D: as_schedule_recurring_action()<br/>Save the action (pending)
    D->>I: action_scheduler_stored_action
    I->>E: Create a rate(1 hour) schedule (best effort)
    Note over P,I: The AS queue runner is off, nothing runs locally

    Note over E,L: At the scheduled time
    E->>Q: ActionSchedulerMessage
    Q->>L: Invoke (SqsEventHandler, MessageBus)
    L->>D: ActionSchedulerMessageHandler<br/>Claim the action
    alt Ended or already run
        L->>L: Do not run it
    else Claimed
        L->>L: do_action_ref_array($hook, $args)<br/>(existing callbacks run)
        L->>D: One-time action: complete<br/>Recurring action: stays pending
    end
```

### ActionSchedulerInterceptor

Intercepts the AS life cycle with post-store, cancel and execute hooks, and creates and deletes schedules in EventBridge.

```php
use WPPack\Component\Scheduler\Bridge\EventBridge\EventBridgeScheduleFactory;
use WPPack\Component\Scheduler\Bridge\EventBridge\Interceptor\ActionSchedulerInterceptor;
use WPPack\Component\Scheduler\Bridge\EventBridge\SqsPayloadFactory;

$interceptor = new ActionSchedulerInterceptor(
    scheduler: $eventBridgeScheduler,
    scheduleFactory: new EventBridgeScheduleFactory(),
    payloadFactory: new SqsPayloadFactory(),
    logger: $logger,  // ?LoggerInterface: logs EventBridge failures
);

$interceptor->register();   // Add the hooks
$interceptor->unregister(); // Remove the hooks
```

#### Intercepted hooks

| AS hook | Method | Behavior |
|----------|---------|------|
| `action_scheduler_stored_action` | `onStoredAction()` | Gets the action from the AS store → creates the EventBridge schedule (best effort) |
| `action_scheduler_canceled_action` | `onCanceledAction()` | Deletes the EventBridge schedule (best effort) |
| `action_scheduler_bulk_cancel_actions` | `onBulkCanceledActions()` | Deletes the EventBridge schedules of all the actions, one API call each (best effort). AS fires it when a hook or a group is cancelled, e.g. `as_unschedule_all_actions('my_hook')` |
| `action_scheduler_begin_execute` | `onBeginExecute()` | Deletes the EventBridge schedule when AS runs the action itself (**Run** in the admin, WP-CLI). AS stores a recurring action again as a new one, which gets its own schedule |
| `action_scheduler_queue_runner_concurrent_batches` | `onConcurrentBatches()` | Returns `0` (disables the queue runner) |
| `action_scheduler_before_process_queue` | `onProcessQueue()` | Creates a new EventBridge schedule for pending actions that are 15 minutes past their time (up to 25 at a time) |
| `action_scheduler_failure_period` | `onFailurePeriod()` | At least 900 seconds, the longest a Lambda function runs, before AS marks an action in progress as failed |

#### AS schedule type → EventBridge expression

| AS schedule type | EventBridge expression | autoDelete |
|-----------------|---------------|------------|
| `ActionScheduler_NullSchedule` (async) | `at(now + 5 seconds)` | `true` |
| `ActionScheduler_SimpleSchedule` (single) | `at(scheduled_date)` | `true` |
| `ActionScheduler_IntervalSchedule` (recurring) | `rate(interval)` | `false` |
| `ActionScheduler_CronSchedule` (cron) | `cron(expression)` | `false` |

For `ActionScheduler_IntervalSchedule` and `ActionScheduler_CronSchedule`, the first planned time is used for the `StartDate`. EventBridge counts intervals in minutes, so others are rounded up. A cron expression that EventBridge cannot express, such as one with a year, is logged as an error; the action stays pending and does not run.

### ActionSchedulerMessageHandler

The handler that processes Action Scheduler messages on Lambda. It has the `#[AsMessageHandler]` attribute.

```php
// Called through the MessageBus once registered in the HandlerLocator
// 1. Ended (cancelled, complete, deleted): removes its schedule and stops
// 2. Claims the action, so that no other delivery of the message runs it
// 3. do_action_ref_array($hook, $args): existing callbacks run
// 4. Single: updates the status in the AS store to complete
//    Recurring: leaves it pending (rate()/cron() of EventBridge repeats the action; AS does not reschedule it)
```

#### Duplicates, failures and crashes

SQS can deliver a message twice, also while the first is still handled.

| | Single action | Recurring action |
|---|---|---|
| Delivered again after it ran | Not run | Not run: each planned time is run once |
| Delivered again while it runs | Not run; the message goes back to the queue | Not run |
| The callback throws | `failed`, with the error in the AS log. Run again when SQS retries the message | Stays pending, with the error in the AS log. Run again when SQS retries the message |
| Lambda crashes or times out | Stays `in-progress`. Run again by the first delivery after `claimTimeout` | That run is skipped. The next one runs as planned |

If the retries of SQS run out, a single action stays `failed`, or `in-progress` until AS marks it as failed. AS does not run it again.

A crash after the callback did its work, but before the action was marked complete, still runs a single action twice. Write callbacks so that a second run does no harm.

Set the visibility timeout of the queue to at least six times the timeout of the Lambda function, and give the queue a dead-letter queue. `claimTimeout`, the third constructor argument, is 900 seconds by default. You can lower it to the timeout of the function, but not below it.

> [!NOTE]
> The planned time is part of the message (`<aws.scheduler.scheduled-time>` of EventBridge). Schedules created by an earlier version do not have it, and duplicates of their recurring actions are still run. Call `ActionSchedulerInterceptor::synchronize()` once to update them.

The claim needs the database store of AS, which is its default. With another store, only actions that have ended are skipped.

The first constructor argument is a PSR-3 logger. The second is the scheduler. Without it, an action that has ended is still not run, but its schedule stays. Pass it: AS reports a deletion only after the action is gone, so the schedule of a deleted recurring action is only removed here, at its next run.

> [!NOTE]
> A recurring action stays pending after each run, so `as_has_scheduled_action()` finds it and `as_unschedule_action()` cancels it together with its EventBridge schedule. Each run moves its scheduled date on to the next one, so Action Scheduler does not report it as past-due. `as_next_scheduled_action()` still returns the first date.

### ActionSchedulerCollector

For the initial migration. Collects the pending actions from the AS store.

```php
use WPPack\Component\Scheduler\Bridge\EventBridge\Collector\ActionSchedulerCollector;

$collector = new ActionSchedulerCollector();
$actions = $collector->collect();
// → list<array{hook, args, group, actionId, scheduleType, interval, cronExpression, scheduledDate}>
```

### ActionSchedulerMessage

A POPO message that represents an Action Scheduler action.

```php
use WPPack\Component\Scheduler\Message\ActionSchedulerMessage;

$message = new ActionSchedulerMessage(
    hook: 'my_as_hook',
    args: ['arg1', 'arg2'],
    group: 'my-group',
    actionId: 42,
    scheduledTime: '2026-12-24T03:00:00Z', // the time this run was planned for
);
```

## Error handling and recovery

### Persistence in the database

Both interceptors follow the **DB first** principle:

- **WpCronInterceptor**: Writes to `wp_options.cron` regardless of the result in EventBridge, and performs the EventBridge operations on a best-effort basis
- **ActionSchedulerInterceptor**: Works in the post-store hook, after AS has saved the action to the database, so AS already guarantees persistence. The EventBridge operations are best effort

If an EventBridge operation (create or delete) fails, the state in the database stays correct. The schedules shown in the admin screens and the local state therefore stay consistent.

### When EventBridge fails

If a call to the EventBridge API fails:

1. The exception is caught with `try/catch`
2. An error is logged through `LoggerInterface` (if a logger is injected)
3. Processing continues (the database operation succeeded, so WordPress itself is not affected)

```php
// Example of the log output when EventBridge fails
// [ERROR] Failed to create EventBridge schedule for WP-Cron event "my_hook": AccessDeniedException
```

### Recovery with synchronize()

If creating EventBridge schedules failed, the `synchronize()` method recovers all of them from the state in the database:

```php
// Synchronize all WP-Cron events
$synced = $wpCronInterceptor->synchronize();

// Synchronize all Action Scheduler actions
$synced = $asInterceptor->synchronize();
```

For Action Scheduler this also happens by itself: when its queue would run (`action_scheduler_run_queue`, every minute), pending actions that are 15 minutes past their time get a new schedule.

`synchronize()` uses `try/catch` per event, so it continues with the rest even if a single event fails. Call it when your plugin is activated, or from your own WP-CLI command.

### Injecting a LoggerInterface

Pass `?LoggerInterface $logger = null` to the constructor of either interceptor to get error logs when EventBridge operations fail. If the logger is `null`, errors are silently ignored.

```php
use Psr\Log\LoggerInterface;

// With a logger: errors are logged
$interceptor = new WpCronInterceptor(
    scheduler: $scheduler,
    scheduleFactory: $scheduleFactory,
    payloadFactory: $payloadFactory,
    logger: $logger,
);

// Without a logger: errors are silently ignored (persistence in the database is guaranteed)
$interceptor = new WpCronInterceptor(
    scheduler: $scheduler,
    scheduleFactory: $scheduleFactory,
    payloadFactory: $payloadFactory,
);
```

## Class list

| Class | Description |
|-------|------|
| `EventBridgeScheduler` | EventBridge implementation of `SchedulerInterface` |
| `EventBridgeScheduleFactory` | Converts triggers to EventBridge expressions |
| `ScheduleIdGenerator` | Maps WP-Cron / AS events to schedule IDs deterministically |
| `ScheduleGroupResolverInterface` | Interface that resolves the group name |
| `MultisiteScheduleGroupResolver` | Group name resolver for multisite |
| `SqsPayloadFactory` | Builds SQS payloads |
| `Interceptor\WpCronInterceptor` | Replaces the backend of the WP-Cron API with EventBridge |
| `Handler\WpCronMessageHandler` | Processes WP-Cron messages on Lambda |
| `Collector\WpCronCollector` | Collects existing WP-Cron events (for migration) |
| `Interceptor\ActionSchedulerInterceptor` | Replaces the backend of Action Scheduler with EventBridge |
| `Handler\ActionSchedulerMessageHandler` | Processes AS messages on Lambda |
| `Collector\ActionSchedulerCollector` | Collects existing AS actions (for migration) |
| `WPPack\Component\Scheduler\Message\WpCronMessage` | Message that represents a WP-Cron event (`wppack/scheduler`) |
| `WPPack\Component\Scheduler\Message\ActionSchedulerMessage` | Message that represents an Action Scheduler action (`wppack/scheduler`) |
| `Exception\EventBridgeException` | EventBridge operation error |

## Dependencies

### Required
- **wppack/scheduler** -- Scheduler foundation (`SchedulerInterface`, triggers, messages)
- **wppack/messenger** -- Messaging bus (`AsMessageHandler`, `JsonSerializer`)
- **wppack/serializer** -- Serializes the payload
- **wppack/site** -- Determines the site
- **async-aws/scheduler ^1.0** -- EventBridge Scheduler API client
- **WordPress 7.2 or later**

The side that receives from SQS also needs **wppack/sqs-messenger** (`SqsEventHandler`).
