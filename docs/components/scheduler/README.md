# Scheduler

English | [日本語](../../ja/components/scheduler/README.md)

Runs work at a given time or interval, such as deleting old drafts every day at 3:00 or sending an email in an hour.

You define the work and its schedule as PHP classes. The backend that runs it (WP-Cron, Action Scheduler or Amazon EventBridge) can be changed later.

## Where to start

| Goal | Page |
|---|---|
| Learn the basic usage | [Create your first schedule](#create-your-first-schedule) on this page |
| Specify "every day", "every 5 minutes" or "in an hour" | [Defining schedules](messages.md) |
| Choose between WP-Cron, Action Scheduler and EventBridge | [Choosing a backend](#choosing-a-backend) on this page |
| Check the limits of WP-Cron and Action Scheduler, or write tests | [Backends](backends.md) |
| Run on AWS | [EventBridge](eventbridge/README.md) |

## Installation

```bash
composer require wppack/scheduler
```

## Create your first schedule

This example deletes drafts older than 30 days, every day. It consists of three parts.

| | Role |
|---|---|
| Message | Data that describes the work |
| Handler | The class that receives the message and performs the work |
| Schedule | When to run it |

### 1. Define the message and the handler

```php
final readonly class CleanupMessage
{
    public function __construct(
        public int $days = 30,
    ) {}
}

final class CleanupHandler
{
    public function __invoke(CleanupMessage $message): void
    {
        $posts = get_posts([
            'post_status' => 'draft',
            'date_query' => [['before' => "{$message->days} days ago"]],
            'posts_per_page' => 100,
        ]);

        foreach ($posts as $post) {
            wp_delete_post($post->ID, true);
        }
    }
}
```

### 2. Register the hook that calls the handler

The ID of the schedule (`cleanup` in this example) is used as the name of the WordPress hook.

```php
use WPPack\Component\Messenger\Handler\HandlerLocator;
use WPPack\Component\Messenger\MessageBus;
use WPPack\Component\Messenger\Middleware\HandleMessageMiddleware;

$bus = new MessageBus([
    new HandleMessageMiddleware(new HandlerLocator([
        CleanupMessage::class => [new CleanupHandler()],
    ])),
]);

add_action('cleanup', static function (string $payload) use ($bus): void {
    $bus->dispatch(unserialize(base64_decode($payload)));
});
```

### 3. Register the schedule

```php
use WPPack\Component\Scheduler\Message\RecurringMessage;
use WPPack\Component\Scheduler\Scheduler\WpCronScheduler;

add_action('init', static function (): void {
    $scheduler = new WpCronScheduler();

    if (!$scheduler->has('cleanup')) {
        $scheduler->schedule('cleanup', RecurringMessage::every('1 day', new CleanupMessage()));
    }
});
```

> [!IMPORTANT]
> Do not omit the `has()` check. `schedule()` recalculates the next run each time, so calling it on every request can prevent the work from running.

To remove the schedule, call `$scheduler->unschedule('cleanup')`.

## Choosing a backend

| | WP-Cron | Action Scheduler | EventBridge |
|---|---|---|---|
| Suited to | Small sites, work that tolerates delays | Large numbers of jobs, jobs that need a history | Sites on AWS |
| Needs | Nothing | The [Action Scheduler](https://actionscheduler.org/) plugin | AWS (EventBridge Scheduler, SQS and, for example, Lambda) |
| Without visitors | Runs late | Runs late | Runs on time |
| Cron expressions such as `0 3 * * *` | No | Yes | Yes |
| Class | `WpCronScheduler` | `ActionSchedulerScheduler` | `EventBridgeScheduler` |

Without special requirements, `WpCronScheduler` is recommended. Schedules are registered in the same way with every backend. With EventBridge, however, you [register the handler on Lambda](eventbridge/README.md#3-process-messages-on-lambda) instead of calling `add_action()` in step 2.

## Requirements

- PHP 8.2 or higher, WordPress 7.2 or higher
- `wppack/messenger` (installed automatically)
