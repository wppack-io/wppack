# EventBridgeSchedulerPlugin

English | [日本語](../ja/plugins/eventbridge-scheduler-plugin.md)

> [!WARNING]
> **This plugin is not implemented yet.** `wppack/eventbridge-scheduler-plugin` is a package definition (`composer.json`) only and contains no PHP code. Installing it does not give you a working WordPress plugin, and there is no admin page, no WP-CLI command and no configuration by environment variables.
>
> You can use EventBridge Scheduler today by assembling the bridge package [`wppack/eventbridge-scheduler`](../ja/components/scheduler/eventbridge-scheduler.md) (Japanese) in your own code. This page explains how.

## Overview

`wppack/eventbridge-scheduler` registers WP-Cron events, Action Scheduler actions and your own messages with Amazon EventBridge Scheduler. At the scheduled time, EventBridge sends a message to SQS, and a consumer such as Lambda (Bref) runs the handler.

```
WP-Cron / Action Scheduler / SchedulerInterface::schedule()
  → EventBridgeScheduler (creates the schedule)
  → Amazon EventBridge Scheduler
  → Amazon SQS (delivered at the scheduled time)
  → SqsEventHandler (Lambda) → MessageBus → handler
```

Main classes (in the namespace `WPPack\Component\Scheduler\Bridge\EventBridge\`):

| Class | Role |
|-------|------|
| `EventBridgeScheduler` | Implementation of `SchedulerInterface`. Creates, updates and deletes schedules |
| `Interceptor\WpCronInterceptor` | Registers WP-Cron events with EventBridge and stops local WP-Cron execution |
| `Interceptor\ActionSchedulerInterceptor` | Registers Action Scheduler actions with EventBridge and stops the queue runner |
| `Handler\WpCronMessageHandler` / `Handler\ActionSchedulerMessageHandler` | Receive the delivered messages and run the hooks |
| `MultisiteScheduleGroupResolver` | Decides the schedule group name of each site |

## Installation

```bash
composer require wppack/eventbridge-scheduler wppack/sqs-messenger
```

`wppack/sqs-messenger` is used on the side that receives from SQS. If you use Action Scheduler, provide it separately (it is not bundled).

## Preparation on AWS

1. Create an SQS queue and make it a trigger of the consumer Lambda function. Enable `ReportBatchItemFailures`, because the handler reports partial failures
2. Create the EventBridge Scheduler schedule groups. By default, `MultisiteScheduleGroupResolver` names them `wppack` for the main site and `wppack_{blog ID}` for the other sites. The groups are not created automatically
3. Prepare an IAM role that lets EventBridge send to SQS, and an IAM policy that lets WordPress manage the schedules. See [AWS IAM policies](../ja/components/scheduler/eventbridge-scheduler.md#aws-iam-ポリシー) (Japanese) for their content

## Usage

### Running WP-Cron with EventBridge

Register `WpCronInterceptor`, for example in a mu-plugin. From then on, events scheduled with the existing API, such as `wp_schedule_event()`, are created in EventBridge.

```php
<?php
// wp-content/mu-plugins/eventbridge-scheduler.php
// The vendor/autoload.php of Composer must be loaded

use AsyncAws\Scheduler\SchedulerClient;
use WPPack\Component\Scheduler\Bridge\EventBridge\EventBridgeScheduleFactory;
use WPPack\Component\Scheduler\Bridge\EventBridge\EventBridgeScheduler;
use WPPack\Component\Scheduler\Bridge\EventBridge\Interceptor\WpCronInterceptor;
use WPPack\Component\Scheduler\Bridge\EventBridge\MultisiteScheduleGroupResolver;
use WPPack\Component\Scheduler\Bridge\EventBridge\SqsPayloadFactory;

$scheduleFactory = new EventBridgeScheduleFactory();
$payloadFactory = new SqsPayloadFactory();

$scheduler = new EventBridgeScheduler(
    schedulerClient: new SchedulerClient(['region' => 'ap-northeast-1']),
    scheduleFactory: $scheduleFactory,
    payloadFactory: $payloadFactory,
    groupResolver: new MultisiteScheduleGroupResolver(prefix: 'wppack'),
    targetArn: 'arn:aws:sqs:ap-northeast-1:123456789012:wppack-scheduler',
    roleArn: 'arn:aws:iam::123456789012:role/EventBridgeSchedulerRole',
);

(new WpCronInterceptor($scheduler, $scheduleFactory, $payloadFactory))->register();
```

To create the events that are already scheduled in EventBridge, call `WpCronInterceptor::synchronize()` once. It returns the number of events synchronized.

`register()` defines `DISABLE_WP_CRON` and stops the local execution of WP-Cron. Get the consumer (Lambda, etc.) running before you register it. Even if registering with EventBridge fails, the event is saved in WordPress. To be told about failures, pass a PSR-3 logger as the fourth constructor argument.

### Running Action Scheduler with EventBridge

Register `ActionSchedulerInterceptor` instead of, or together with, `WpCronInterceptor`. The constructor arguments are the same.

```php
use WPPack\Component\Scheduler\Bridge\EventBridge\Interceptor\ActionSchedulerInterceptor;

(new ActionSchedulerInterceptor($scheduler, $scheduleFactory, $payloadFactory))->register();
```

### Scheduling your own messages

You can also pass messages to `EventBridgeScheduler` directly. Calling it with the same ID updates the existing schedule.

```php
use WPPack\Component\Scheduler\Message\RecurringMessage;

$scheduler->schedule('daily-cleanup', RecurringMessage::cron('0 3 * * *', new CleanupMessage()));
$scheduler->schedule('hourly-sync', RecurringMessage::every('1 hour', new SyncMessage()));

$scheduler->has('daily-cleanup');        // true
$scheduler->unschedule('daily-cleanup');
```

Nothing collects and registers `ScheduleProviderInterface` classes with `#[AsSchedule]` automatically yet.

### Receiving messages in Lambda

`SqsEventHandler` loads WordPress and passes the messages to their handlers. Register a handler for each message you use.

```php
<?php
// scheduler-worker.php (Lambda handler)

use WPPack\Component\Messenger\Bridge\Sqs\Handler\SqsEventHandler;
use WPPack\Component\Messenger\Handler\HandlerLocator;
use WPPack\Component\Messenger\MessageBus;
use WPPack\Component\Messenger\Middleware\HandleMessageMiddleware;
use WPPack\Component\Messenger\Serializer\JsonSerializer;
use WPPack\Component\Scheduler\Bridge\EventBridge\Handler\ActionSchedulerMessageHandler;
use WPPack\Component\Scheduler\Bridge\EventBridge\Handler\WpCronMessageHandler;
use WPPack\Component\Scheduler\Message\ActionSchedulerMessage;
use WPPack\Component\Scheduler\Message\WpCronMessage;

require __DIR__ . '/vendor/autoload.php';

$handlers = new HandlerLocator([
    WpCronMessage::class => [new WpCronMessageHandler()],
    ActionSchedulerMessage::class => [new ActionSchedulerMessageHandler()],
    CleanupMessage::class => [new CleanupMessageHandler()],
]);

return new SqsEventHandler(
    wordpressPath: '/var/task/web/wp',
    messageBus: new MessageBus([new HandleMessageMiddleware($handlers)]),
    serializer: new JsonSerializer(),
);
```

Your own handler is a class with an `__invoke()` that takes the message:

```php
use WPPack\Component\Messenger\Attribute\AsMessageHandler;

#[AsMessageHandler]
final class CleanupMessageHandler
{
    public function __invoke(CleanupMessage $message): void
    {
        // Clean up
    }
}
```

## Limitations

- **Time zone**: Schedules are created in UTC. Write cron expressions in UTC
- **Minimum interval**: 1 minute. An interval shorter than 1 minute becomes 1 minute, and a fraction of a minute is rounded up
- **Start of recurring events**: WP-Cron events and Action Scheduler actions with a fixed interval run counting from the time the schedule was created in EventBridge. The first run time (`$timestamp` of `wp_schedule_event()`) is not used. To run at a fixed time, schedule a message with a cron expression
- **Day of the week**: The day of the week in a cron expression is passed on without conversion. In EventBridge numbers Sunday is 1, one day off from standard cron (Sunday is 0), so use names such as `MON`
- **Multisite**: Schedule groups are separate per site, but the WP-Cron and Action Scheduler messages carry no site information. Events of a subsite also run on the main site in the consumer, so this cannot be used for the subsites of a multisite

## Related documentation

- [EventBridgeScheduler component](../ja/components/scheduler/eventbridge-scheduler.md) (Japanese)
- [Scheduler component](../ja/components/scheduler/README.md) (Japanese)
- [SqsMessenger component](../ja/components/messenger/sqs-messenger.md) (Japanese)
