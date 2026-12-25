# EventBridge Scheduler

[![codecov](https://img.shields.io/codecov/c/github/wppack-io/wppack?component=eventbridge_scheduler)](https://codecov.io/github/wppack-io/wppack)

Amazon EventBridge Scheduler backend for [WPPack Scheduler](../../README.md).

## Installation

```bash
composer require wppack/eventbridge-scheduler
```

## Usage

### Register the Scheduler

```php
use AsyncAws\Scheduler\SchedulerClient;
use WPPack\Component\Scheduler\Bridge\EventBridge\EventBridgeScheduleFactory;
use WPPack\Component\Scheduler\Bridge\EventBridge\EventBridgeScheduler;
use WPPack\Component\Scheduler\Bridge\EventBridge\MultisiteScheduleGroupResolver;
use WPPack\Component\Scheduler\Bridge\EventBridge\SqsPayloadFactory;

$scheduler = new EventBridgeScheduler(
    schedulerClient: new SchedulerClient(),
    scheduleFactory: new EventBridgeScheduleFactory(),
    payloadFactory: new SqsPayloadFactory(),
    groupResolver: new MultisiteScheduleGroupResolver(),
    targetArn: 'arn:aws:sqs:ap-northeast-1:123456789012:wppack-scheduler',
    roleArn: 'arn:aws:iam::123456789012:role/EventBridgeSchedulerRole',
);
```

### How It Works

Calling `$scheduler->schedule($scheduleId, $message)` creates or updates a schedule in AWS EventBridge Scheduler. At the scheduled time, EventBridge sends a message to SQS, which is consumed by Lambda workers via `wppack/messenger`.

```
ScheduledMessage → EventBridge Scheduler → SQS → Lambda (wppack/messenger)
```

### Replacing WP-Cron and Action Scheduler

`Interceptor\WpCronInterceptor` and `Interceptor\ActionSchedulerInterceptor` register the events of WordPress and its plugins with EventBridge, and `Handler\WpCronMessageHandler` and `Handler\ActionSchedulerMessageHandler` run them on Lambda, once each. `Synchronization\ScheduleSynchronizer` makes the schedules match the events and can run any number of times.

The plugin [`wppack/eventbridge-scheduler-plugin`](../../../../Plugin/EventBridgeSchedulerPlugin/) sets all of this up without code.

### Multisite Support

The bridge resolves schedule groups per site using `ScheduleGroupResolverInterface`, keeping schedules isolated across a multisite network. The groups are created with their first schedule. The payload names the site (`MultisiteStamp`), and the consumer loads WordPress as that site, with the plugins active there.

## Requirements

- `wppack/scheduler` ^1.0
- `wppack/messenger` ^1.0
- `async-aws/scheduler` ^1.0

## Documentation

See [docs/components/scheduler/eventbridge/README.md](../../../../../docs/components/scheduler/eventbridge/README.md) for full documentation.

## License

MIT
