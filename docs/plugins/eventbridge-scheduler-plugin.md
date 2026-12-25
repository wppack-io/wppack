# EventBridgeSchedulerPlugin

English | [日本語](../ja/plugins/eventbridge-scheduler-plugin.md)

Runs the events of WP-Cron and Action Scheduler with Amazon EventBridge Scheduler and AWS Lambda. The code of WordPress and your other plugins stays as it is.

```mermaid
flowchart LR
    wp["WordPress<br/>wp_schedule_event()<br/>as_schedule_*()"] -->|"registers the event"| eb["EventBridge Scheduler"]
    eb -->|"sends a message on time"| sqs["Amazon SQS"]
    sqs -->|"invokes"| lambda["Lambda<br/>vendor/bin/consumer"]
```

| Goal | How |
|---|---|
| See whether events are registered with EventBridge | [**Tools > Scheduled Events**](#checking-the-registration), or `wp wppack scheduler list` |
| Register what is missing | Automatic, every hour. To do it now: the [**Synchronize**](#synchronizing) button, or `wp wppack scheduler sync` |
| Run the events | The Lambda handler [`vendor/bin/consumer`](#2-deploy-the-lambda-function) |

## Setting up

> [!IMPORTANT]
> Once the settings are saved, WordPress no longer runs the events. **Deploy the Lambda function first.**

```bash
composer require wppack/eventbridge-scheduler-plugin bref/bref
```

### 1. Create the AWS resources

Create an SQS queue, a Lambda function, an IAM role and an IAM policy. For their settings and the policies, see [Running on EventBridge](../components/scheduler/eventbridge/README.md#1-create-the-aws-resources).

### 2. Deploy the Lambda function

Set `vendor/bin/consumer` as the handler. Composer installs this file. An example with [Bref](https://bref.sh/) and the Serverless Framework:

```yaml
functions:
    worker:
        handler: vendor/bin/consumer
        runtime: php-82
        timeout: 120
        events:
            - sqs:
                  arn: arn:aws:sqs:ap-northeast-1:123456789012:wppack
                  batchSize: 1
                  functionResponseType: ReportBatchItemFailures
```

- Deploy the same code as the site, with WordPress and its plugins, and give the function access to the same database.
- The execution role needs the IAM policy of step 1.
- If you set `SCHEDULER_*` as environment variables, set them for the function too.
- Messages are only processed once the plugin is active and configured (step 3).
- WordPress is loaded from where Composer installed it. Without Composer, set the environment variable `WORDPRESS_PATH` to the directory of `wp-load.php`.
- An invocation can load one site. Set `batchSize` to 1, and do not set `BREF_LOOP_MAX`.

You can also run `vendor/bin/consumer` by hand. It reads an SQS event from the standard input.

```bash
vendor/bin/consumer < event.json
```

### 3. Configure the plugin

Activate the plugin and save the ARNs of the SQS queue and the IAM role at **Settings > Scheduler**. On a multisite, this page is in the network admin. You can also use constants or environment variables.

```php
// wp-config.php
define('SCHEDULER_QUEUE_ARN', 'arn:aws:sqs:ap-northeast-1:123456789012:wppack');
define('SCHEDULER_ROLE_ARN', 'arn:aws:iam::123456789012:role/EventBridgeSchedulerRole');
```

| Constant or environment variable | Default | Meaning |
|---|---|---|
| `SCHEDULER_QUEUE_ARN` | (required) | The ARN of the SQS queue. EventBridge is used in the same Region |
| `SCHEDULER_ROLE_ARN` | (required) | The ARN of the IAM role with which EventBridge sends to the queue |
| `SCHEDULER_GROUP` | `wppack` | The name of the schedule group: up to 50 letters, digits, and `_` `.` `-`. For sites other than the main site, `_{site ID}` is added. If you change it, change the ARNs in the IAM policy too |
| `SCHEDULER_WP_CRON` | `true` | Run WP-Cron with EventBridge |
| `SCHEDULER_ACTION_SCHEDULER` | `true` | Run Action Scheduler with EventBridge |

Constants and environment variables take precedence over the saved settings. While the ARN of the queue or the role is missing, or one of them or the group is malformed, the plugin leaves the events alone and WordPress runs them as before.

Installations in the same AWS account and Region, such as production and staging, each need a queue **and a schedule group** of their own.

Before you change the queue or the group, turn off WP-Cron and Action Scheduler and [synchronize](#synchronizing), which deletes the previous schedules. Otherwise they stay, and a schedule that sends to another queue is not overwritten.

Events that already exist are registered by the first automatic synchronization, about a minute after the first request that follows the configuration.

## Checking the registration

**Tools > Scheduled Events** lists the events of the site and whether they are registered with EventBridge.

| Shown as | Value in `list` | Meaning and action |
|---|---|---|
| Registered | `registered` | EventBridge runs the event |
| Not registered | `missing` | The event does not run. Synchronize. For a one-time event whose time has passed, its message can also be waiting to run |
| Disabled in EventBridge | `outdated` | Synchronize. In `list`, a wrong time, message or role has this value too |
| Failed | `failed` | A one-time event of WP-Cron ended with an exception. It is listed for 14 days. Failed actions are listed by Action Scheduler itself. Fix the cause, then send the message back from the dead-letter queue, or run `wp cron event run` |
| Not supported | `unsupported` | EventBridge has no such cron expression, or the arguments of the event are not an array or cannot be stored as JSON. Change the code that schedules the event |
| No event | `leftover` | A schedule without an event. Synchronizing deletes it |

WP-CLI lists them too. On a multisite, choose the site with `--url`.

```bash
wp wppack scheduler list
```

Schedules of messages from your own code are not listed.

## Synchronizing

Synchronizing compares the events of WordPress with the schedules in EventBridge and changes only what differs. Running it again gives the same result ([how](../components/scheduler/eventbridge/operations.md#synchronizing)).

```bash
wp wppack scheduler sync
# Success: 3 created, 0 updated, 1 deleted, 12 unchanged, 0 failed.
```

If a change could not be made, the command ends with exit code 1 and the cause is in the error log.

The hourly synchronization is the WP-Cron event `wppack_scheduler_synchronize`. If it is more than 15 minutes late, the next request registers it again.

## Schedule your own messages

Get the configured scheduler from the container.

```php
use WPPack\Component\Kernel\Kernel;
use WPPack\Component\Scheduler\Message\RecurringMessage;
use WPPack\Component\Scheduler\Scheduler\SchedulerInterface;

$scheduler = Kernel::getInstance()->getContainer()->get(SchedulerInterface::class);
$scheduler->schedule('cleanup', RecurringMessage::cron('0 18 * * *', new CleanupMessage()));
```

Call this on `init` or later, for example from a WP-CLI command, and not on every request: each call is a request to AWS.

Give the handler [`#[AsMessageHandler]`](../components/messenger/README.md) and register it in the container of your plugin or theme. `vendor/bin/consumer` uses the handlers of all active plugins and the theme.

## Copies and moved sites

The plugin keeps the address of the site with its settings. If the address differs, as on a staging site made from a copy of the database, it does not use EventBridge, and WordPress runs the events itself. So a copy does not change the schedules of the original.

**Settings > Scheduler** then shows a notice.

| Case | What to do |
|---|---|
| The site has moved to another address | Choose **Use on This Site** |
| A copy is to use EventBridge too | Save a queue and a schedule group of its own, then choose **Use on This Site** |

Until then, the schedules of a site that has moved go on, and Lambda runs them. A copy at the same address as the original cannot be told apart.

## Switching back

| Goal | How | Schedules in EventBridge |
|---|---|---|
| Only one of the two | Turn off WP-Cron or Action Scheduler in the settings | Deleted by the next synchronization |
| Everything | Deactivate the plugin | Deleted at once |
| Everything, if the plugin is active for the network | Turn off both in the settings, and deactivate the plugin once every site has synchronized | Deleted by the next synchronization of each site, not by the deactivation |

When a site of a network is archived, marked as spam or deleted, its schedules are deleted if the plugin is active for the network. Once the site is restored, they are registered again.

In each case the events stay in WordPress, which runs them again. The schedules of your own messages stay; delete them if you no longer need them.

## Related documentation

- [Replacing WP-Cron](../components/scheduler/eventbridge/wp-cron.md), [Replacing Action Scheduler](../components/scheduler/eventbridge/action-scheduler.md): behavior after switching
- [Operations and troubleshooting](../components/scheduler/eventbridge/operations.md): preventing duplicate runs, and what happens when a run fails
- [Limits](../components/scheduler/eventbridge/README.md#limits)
