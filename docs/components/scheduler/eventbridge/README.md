# Running on EventBridge

English | [日本語](../../../ja/components/scheduler/eventbridge/README.md)

Amazon EventBridge Scheduler manages the time and Lambda performs the work. The work runs on time whether or not the site has visitors, which suits serverless environments.

```mermaid
flowchart LR
    wp["WordPress"] -->|"registers the schedule"| eb["EventBridge Scheduler"]
    eb -->|"sends a message on time"| sqs["Amazon SQS"]
    sqs -->|"invokes"| lambda["Lambda<br/>(loads WordPress and runs the work)"]
```

## Where to start

| Goal | Page |
|---|---|
| Replace WP-Cron and Action Scheduler with a plugin, without writing code | [EventBridgeSchedulerPlugin](../../../plugins/eventbridge-scheduler-plugin.md) |
| Set up the environment (required) | This page |
| Run `wp_schedule_event()` of existing plugins on EventBridge | [Replacing WP-Cron](wp-cron.md) |
| Run Action Scheduler, as used by WooCommerce, on EventBridge | [Replacing Action Scheduler](action-scheduler.md) |
| Schedule your own messages | [Schedule your own messages](#schedule-your-own-messages) on this page |
| Resolve work that does not run, runs twice or cannot be registered | [Operations and troubleshooting](operations.md) |
| Look up expressions, schedule names and the message format | [Reference](reference.md) |

## Setting up

1. [Create the AWS resources](#1-create-the-aws-resources)
2. [Configure WordPress](#2-configure-wordpress)
3. [Process messages on Lambda](#3-process-messages-on-lambda)

> [!IMPORTANT]
> Once you replace WP-Cron or Action Scheduler, WordPress no longer runs their work. **Verify that the whole path to Lambda works** before you switch.

```bash
composer require wppack/eventbridge-scheduler wppack/sqs-messenger
```

### 1. Create the AWS resources

| Resource | Settings |
|---|---|
| An SQS queue (standard) | A visibility timeout of at least six times the timeout of the Lambda function, and a dead-letter queue that keeps failed messages. A FIFO queue is not needed ([why](operations.md#why-a-fifo-queue-is-not-needed)) |
| A Lambda function | Triggered by the queue, with a **batch size of 1** and `ReportBatchItemFailures` turned on |
| An IAM role | For EventBridge to send to SQS |
| An IAM policy | For WordPress and Lambda to manage the schedules |

You do not need to create schedule groups. The group of each site (`wppack`, `wppack_2`, `wppack_3` and so on) is created with its first schedule. AWS allows 500 groups per Region by default. For more sites, request a higher quota.

<details>
<summary>The IAM role for EventBridge to send to SQS</summary>

The trust policy. `aws:SourceAccount` is your account ID, so that the role cannot be used through another AWS account.

```json
{
    "Version": "2012-10-17",
    "Statement": [
        {
            "Effect": "Allow",
            "Principal": { "Service": "scheduler.amazonaws.com" },
            "Action": "sts:AssumeRole",
            "Condition": {
                "StringEquals": {
                    "aws:SourceAccount": "123456789012"
                }
            }
        }
    ]
}
```

The permission:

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

</details>

<details>
<summary>The IAM policy for WordPress and Lambda</summary>

The two ARNs with `wppack_*` are for the other sites of a multisite. On a single site, leave them out: they also match the groups of other environments, such as `wppack_staging`.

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
            "Action": "scheduler:ListSchedules",
            "Resource": "*"
        },
        {
            "Effect": "Allow",
            "Action": "scheduler:CreateScheduleGroup",
            "Resource": [
                "arn:aws:scheduler:ap-northeast-1:123456789012:schedule-group/wppack",
                "arn:aws:scheduler:ap-northeast-1:123456789012:schedule-group/wppack_*"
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

</details>

### 2. Configure WordPress

Both WordPress and Lambda use this configuration, so keep it in a separate file.

```php
<?php
// eventbridge.php

use AsyncAws\Scheduler\SchedulerClient;
use WPPack\Component\Scheduler\Bridge\EventBridge\EventBridgeScheduleFactory;
use WPPack\Component\Scheduler\Bridge\EventBridge\EventBridgeScheduler;
use WPPack\Component\Scheduler\Bridge\EventBridge\MultisiteScheduleGroupResolver;
use WPPack\Component\Scheduler\Bridge\EventBridge\SqsPayloadFactory;

return new EventBridgeScheduler(
    schedulerClient: new SchedulerClient(['region' => 'ap-northeast-1']),
    scheduleFactory: new EventBridgeScheduleFactory(),
    payloadFactory: new SqsPayloadFactory(),
    groupResolver: new MultisiteScheduleGroupResolver(prefix: 'wppack'),
    targetArn: 'arn:aws:sqs:ap-northeast-1:123456789012:wppack',
    roleArn: 'arn:aws:iam::123456789012:role/EventBridgeSchedulerRole',
);
```

`targetArn` is the SQS queue and `roleArn` the IAM role of step 1.

### 3. Process messages on Lambda

Register only the handlers for the features you use.

```php
<?php
// scheduler-worker.php (the Lambda handler)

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

$scheduler = require __DIR__ . '/eventbridge.php';

$handlers = new HandlerLocator([
    WpCronMessage::class => [new WpCronMessageHandler(scheduler: $scheduler)],                   // WP-Cron
    ActionSchedulerMessage::class => [new ActionSchedulerMessageHandler(scheduler: $scheduler)], // Action Scheduler
    CleanupMessage::class => [new CleanupHandler()],                                           // your own message
]);

return new SqsEventHandler(
    wordpressPath: '/var/task/web/wp',
    messageBus: new MessageBus([new HandleMessageMiddleware($handlers)]),
    serializer: new JsonSerializer(),
    handlerLocator: $handlers, // only messages with a handler are processed
);
```

WordPress is loaded as the site that registered the message, with the plugins and the theme of that site. It can only be loaded once in a process, which has two consequences:

- **Set the batch size to 1.** The default is 10. If an invocation gets messages of several sites, those for another site than the first message count as failed and are delivered again.
- **Handle each invocation in a new process.** Bref does so by default. Do not set `BREF_LOOP_MAX`.

## Schedule your own messages

```php
use WPPack\Component\Scheduler\Message\RecurringMessage;

$scheduler = require __DIR__ . '/eventbridge.php';

$scheduler->schedule('cleanup', RecurringMessage::cron('0 18 * * *', new CleanupMessage()));
```

Calling it with the same ID updates the schedule. EventBridge deletes a one-time schedule after it ran. A failure throws an `EventBridgeException`.

`has()` and `schedule()` call the AWS API each time. Register schedules when your plugin is activated or from a WP-CLI command, not on every request.

## Limits

- **Times are in UTC.** For 3:00 in Tokyo, the cron expression is `0 18 * * *`.
- **Intervals are in minutes.** Less than a minute becomes one minute, and fractions are rounded up.
- **Your own messages can run twice.** Make their work idempotent. For WP-Cron and Action Scheduler, duplicates are prevented ([details](operations.md#preventing-duplicate-runs)).
