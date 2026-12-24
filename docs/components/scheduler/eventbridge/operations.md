# Operations and troubleshooting

English | [日本語](../../../ja/components/scheduler/eventbridge/operations.md)

## Before production

- [ ] `WpCronInterceptor` and `ActionSchedulerInterceptor` have a **logger**. Without one, failures to register leave no trace
- [ ] The SQS queue has a **dead-letter queue**, and you are notified when a message arrives there
- [ ] The **visibility timeout** of the queue is at least six times the timeout of the Lambda function
- [ ] The Lambda trigger has **`ReportBatchItemFailures`** turned on. Without it, failed messages are not retried
- [ ] The work is idempotent: running it twice gives the same result

## Work does not run

Check the following in order.

| Check | How | Action |
|---|---|---|
| Is the schedule in EventBridge? | `aws scheduler list-schedules --group-name wppack` | If not, [register it again](#a-schedule-cannot-be-registered) |
| Can EventBridge send to SQS? | The EventBridge Scheduler metrics in CloudWatch | Check `sqs:SendMessage` of the IAM role, and `targetArn` |
| Are messages piling up in SQS? | The SQS console | Check the trigger of the Lambda function |
| Does Lambda report errors? | CloudWatch Logs | Fix the error. You can send messages back from the dead-letter queue |
| Is the plugin with the hook active? | On a multisite: for the network or on the main site | Activate it |

If the time is off by the offset of your time zone, check whether the cron expression is in local time. EventBridge uses UTC.

## A schedule cannot be registered

Registering a schedule with EventBridge fails if, for example, an IAM permission is missing. The log then contains:

```
Failed to create EventBridge schedule for WP-Cron event "my_hook": ...
```

The event itself is still in the WordPress database. Fix the cause, then register it again.

```php
$interceptor->synchronize();
```

| | Registered again automatically? |
|---|---|
| WP-Cron | No. Call `synchronize()` |
| Action Scheduler | Yes: actions that have not run 15 minutes after their time, 25 at a time |

For Action Scheduler this happens on the WP-Cron event `action_scheduler_run_queue`, every minute. If you [replaced WP-Cron too](wp-cron.md) and that event is not registered either, call `synchronize()`.

## Work runs twice

SQS can deliver the same message twice.

| Schedule | Are duplicates prevented? |
|---|---|
| Action Scheduler | Yes, except that a one-time action runs again if Lambda crashes after the work is done and before the result is recorded |
| WP-Cron | No |
| Your own messages | No |

Duplicates cannot be prevented completely, so make the work idempotent. This example records that the work is done and skips later runs.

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

If it happens often, check whether the work takes longer than the visibility timeout of the queue.
