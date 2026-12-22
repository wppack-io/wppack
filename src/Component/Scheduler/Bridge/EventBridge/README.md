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

### Multisite Support

The bridge resolves schedule groups per site using `ScheduleGroupResolverInterface`, keeping schedules isolated across a multisite network. Create the schedule groups in AWS beforehand. The payload names the site (`MultisiteStamp`), and the consumer runs the event there; the plugin that handles it must be active for the network or on the main site.

## Requirements

- `wppack/scheduler` ^1.0
- `wppack/messenger` ^1.0
- `async-aws/scheduler` ^1.0

## Documentation

See [docs/components/scheduler/eventbridge-scheduler.md](../../../../../docs/components/scheduler/eventbridge-scheduler.md) for full documentation.

## License

MIT
