# Operations and troubleshooting

English | [日本語](../../../ja/components/scheduler/eventbridge/operations.md)

## Before production

- [ ] `WpCronInterceptor` and `ActionSchedulerInterceptor` have a **logger**. Without one, failures to register leave no trace
- [ ] The SQS queue has a **dead-letter queue**, and you are notified when a message arrives there
- [ ] The **visibility timeout** of the queue is at least six times the timeout of the Lambda function
- [ ] The Lambda trigger has **`ReportBatchItemFailures`** turned on. Without it, failed messages are not retried
- [ ] The Lambda trigger has a **batch size** of 1
- [ ] The work is idempotent: running it twice gives the same result

## Work does not run

Check the following in order.

| Check | How | Action |
|---|---|---|
| Is the schedule in EventBridge? | `aws scheduler list-schedules --group-name wppack` | If not, [register it again](#a-schedule-cannot-be-registered) |
| Can EventBridge send to SQS? | The EventBridge Scheduler metrics in CloudWatch | Check `sqs:SendMessage` of the IAM role, and `targetArn` |
| Are messages piling up in SQS? | The SQS console | Check the trigger of the Lambda function |
| Does Lambda report errors? | CloudWatch Logs | Fix the error. You can send messages back from the dead-letter queue |
| Is the plugin with the hook active? | On a multisite: on the site that registered the schedule | Activate it |
| Do messages of other sites fail? | `Set the batch size of the trigger to 1.` in the log | Set the batch size of the Lambda trigger to 1 |

If the time is off by the offset of your time zone, check whether the cron expression is in local time. EventBridge uses UTC.

## A schedule cannot be registered

Registering a schedule with EventBridge fails if, for example, an IAM permission is missing. The log then contains:

```
Failed to create EventBridge schedule for WP-Cron event "my_hook": ...
```

The event itself is still in the WordPress database. Fix the cause, then register it again.

With the EventBridgeSchedulerPlugin, run `wp wppack scheduler sync`. Without it:

```php
$synchronizer->synchronize();
```

| | Registered again automatically? |
|---|---|
| WP-Cron | With the [EventBridgeSchedulerPlugin](../../../plugins/eventbridge-scheduler-plugin.md), every hour. Otherwise no: call `synchronize()` |
| Action Scheduler | Yes: actions that have not run 15 minutes after their time, 25 at a time |

For Action Scheduler this happens on the WP-Cron event `action_scheduler_run_queue`, every minute. If you [replaced WP-Cron too](wp-cron.md) and that event is not registered either, call `synchronize()`.

## Synchronizing

`ScheduleSynchronizer` compares the events in the WordPress database with the schedules in EventBridge, and changes only what differs. If nothing has changed in between, a second run changes nothing.

| State | Status | What `synchronize()` does |
|---|---|---|
| The schedule is right | `registered` | Nothing |
| An event has no schedule in this queue | `missing` | Creates it |
| The time, message or role differs, or the schedule is disabled | `outdated` | Updates it |
| A schedule has no event any more | `leftover` | Deletes it |
| A one-time event of WP-Cron ended with an exception | `failed` | Nothing. It runs again when SQS retries, when you send it back from the dead-letter queue, or with `wp cron event run` |
| EventBridge cannot express the times, or the arguments of the event are not an array or cannot be stored as JSON | `unsupported` | Nothing |

- A recurring schedule is not started anew. As long as its next run is at the time in WordPress, it is left as it is.
- Schedules of your own messages are not touched.
- A schedule that sends to another queue belongs to another installation. It is neither overwritten nor deleted; if an event here needs the same name, that is an error in the log. Use a schedule group of its own for each installation.
- A failed event is removed after 14 days.
- If the schedules or the events cannot be read, nothing is changed.
- A one-time event that is due has no schedule while its message waits in SQS. Synchronizing then sends a second message, but the event still [runs once](#preventing-duplicate-runs).

`$synchronizer->entries(compare: true)` returns these states without changing anything.

## Preventing duplicate runs

SQS can deliver the same message more than once. An event of WP-Cron or an action of Action Scheduler is therefore claimed in the WordPress database before its hook runs. The one process that gets the claim runs it; the others end without doing anything.

```mermaid
sequenceDiagram
    participant S as SQS
    participant A as Lambda A
    participant B as Lambda B
    participant W as WordPress database

    S->>A: Message
    S->>B: The same message
    A->>W: Claim the event (succeeds)
    B->>W: Claim the event (fails)
    B->>B: End without running it
    A->>A: Run the hook
```

| Schedule | How it is claimed |
|---|---|
| WP-Cron, one-time | The event is taken off the `cron` option |
| WP-Cron, recurring | The event in the `cron` option is moved to its next time. If it is already further ahead, this run has been made |
| Action Scheduler, one-time | The status of the action changes from `pending` to `in-progress` |
| Action Scheduler, recurring | The time of the action is moved to the next one |
| Your own messages | Not claimed |

The `cron` option is changed by an UPDATE that only applies if the option is still what was read. If another process was faster, the change starts over from what is stored now. Events that are added or cancelled at the same time are therefore not lost.

### When a run fails

| What happens | An event of WP-Cron |
|---|---|
| An exception | The event is put back and runs from the start when SQS retries |
| A crash: `exit`, a timeout, out of memory | This run is not repeated. A recurring event runs at its next time |

For Action Scheduler, see [Action status](action-scheduler.md#action-status).

### Why a FIFO queue is not needed

- Duplicates are prevented in the database, not in the queue.
- A FIFO queue removes duplicates that are **sent** within five minutes. It does not prevent a message from being delivered again, for example when the work takes longer than the visibility timeout, so the claim in the database is needed in any case.

Use a standard queue: `EventBridgeScheduler` does not set the message group ID that a FIFO queue requires.

### Make the work idempotent

After an exception, the work runs again from the start. Your own messages also run each time they are delivered. Make the work idempotent, so that the result is the same. This example records that the work is done and skips later runs.

```php
public function __invoke(SendInvoiceMessage $message): void
{
    if (get_post_meta($message->orderId, '_invoice_sent', true)) {
        return;
    }

    $this->sendInvoice($message->orderId);
    update_post_meta($message->orderId, '_invoice_sent', time());
}
```

If your own messages often run twice, check whether the work takes longer than the visibility timeout of the queue.
