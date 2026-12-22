# Scheduler component

English | [日本語](../../ja/components/scheduler/README.md)

**Package:** `wppack/scheduler`
**Namespace:** `WPPack\Component\Scheduler\`
**Category:** Substrate (Async & Delivery)

A trigger-based task scheduler. It wraps `wp_schedule_event()` / `wp_schedule_single_event()` of WordPress in an object-oriented interface, defines schedules with five kinds of triggers, and lets you switch between several backends (WP-Cron / Action Scheduler / EventBridge).

## Installation

```bash
composer require wppack/scheduler
```

## Features

- **Trigger system** — Uniform schedule definitions through `TriggerInterface` (cron expressions, intervals, named WP-Cron schedules, dates and times, with jitter)
- **RecurringMessage / OneTimeMessage** — Declarative message definitions for recurring and one-time runs
- **`ScheduleProviderInterface`** — A class that defines a set of schedules (you register them in your own code)
- **SchedulerInterface** — A CRUD API with interchangeable backends (WP-Cron / Action Scheduler / EventBridge / Null)
- **Messenger integration** — Asynchronous message processing together with `wppack/messenger`
- **Named hook attributes** — WordPress hooks such as cron_schedules and pre_schedule_event

## Basic concept

### Before (plain WordPress)

```php
// WP-Cron
register_activation_hook(__FILE__, 'myplugin_activation');
function myplugin_activation() {
    if (!wp_next_scheduled('myplugin_cleanup_hook')) {
        wp_schedule_event(time(), 'daily', 'myplugin_cleanup_hook');
    }
}

add_action('myplugin_cleanup_hook', 'myplugin_cleanup_old_posts');

function myplugin_cleanup_old_posts() {
    $posts = get_posts([
        'post_status' => 'draft',
        'date_query' => [['before' => '30 days ago']],
        'posts_per_page' => -1,
    ]);

    foreach ($posts as $post) {
        wp_delete_post($post->ID, true);
    }
}

register_deactivation_hook(__FILE__, 'myplugin_deactivation');
function myplugin_deactivation() {
    $timestamp = wp_next_scheduled('myplugin_cleanup_hook');
    if ($timestamp) {
        wp_unschedule_event($timestamp, 'myplugin_cleanup_hook');
    }
}
```

### After (WPPack)

```php
use WPPack\Component\Scheduler\ScheduleProviderInterface;
use WPPack\Component\Scheduler\Schedule;
use WPPack\Component\Scheduler\Message\RecurringMessage;
use WPPack\Component\Messenger\Attribute\AsMessageHandler;

// Message class (plain POPO)
final readonly class CleanupOldPostsMessage
{
    public function __construct(
        public int $retentionDays = 30,
    ) {}
}

// Schedule definition
final class CleanupScheduleProvider implements ScheduleProviderInterface
{
    public function getSchedule(): Schedule
    {
        return (new Schedule())
            ->add(RecurringMessage::every('1 day', new CleanupOldPostsMessage())->name('cleanup-old-posts'));
    }
}

// Message handler
#[AsMessageHandler]
final class CleanupOldPostsHandler
{
    public function __invoke(CleanupOldPostsMessage $message): void
    {
        $posts = get_posts([
            'post_status' => 'draft',
            'date_query' => [['before' => "{$message->retentionDays} days ago"]],
            'posts_per_page' => -1,
        ]);

        foreach ($posts as $post) {
            wp_delete_post($post->ID, true);
        }
    }
}
```

Schedules are not registered automatically. See [Registering schedules](#registering-schedules).

## Architecture

```
┌─ Schedule definition ──────────────────────────────┐
│                                                    │
│  class MyScheduleProvider                          │
│      implements ScheduleProviderInterface          │
│      getSchedule(): Schedule                       │
│                                                    │
└────────────────────┬───────────────────────────────┘
                     ↓ registered by your own code
┌─ SchedulerInterface ───────────────────────────────┐
│  schedule($id, $message)                           │
│  ├── WpCronScheduler (WP-Cron)                     │
│  ├── ActionSchedulerScheduler (Action Scheduler)   │
│  ├── EventBridgeScheduler (AWS EventBridge)        │
│  └── NullScheduler (for tests)                     │
└────────────────────┬───────────────────────────────┘
                     ↓ when the schedule runs
┌─ wppack/messenger ─────────────────────────────────┐
│  MessageBus::dispatch() → Handler                  │
└────────────────────────────────────────────────────┘
```

## Trigger system

`TriggerInterface` is the common interface that defines when a schedule runs.

```php
namespace WPPack\Component\Scheduler\Trigger;

interface TriggerInterface extends \Stringable
{
    public function getNextRunDate(\DateTimeImmutable $now, ?\DateTimeImmutable $lastRun = null): ?\DateTimeImmutable;
    public function getIntervalInSeconds(): ?int;
    public function __toString(): string;
}
```

### The five trigger implementations

#### CronExpressionTrigger

A schedule from a cron expression (in the form `* * * * *`). It uses `dragonmantank/cron-expression`.

```php
use WPPack\Component\Scheduler\Trigger\CronExpressionTrigger;

$trigger = new CronExpressionTrigger('0 3 * * *');     // Every day at 03:00
$trigger = new CronExpressionTrigger('*/15 * * * *');   // Every 15 minutes
$trigger = new CronExpressionTrigger('0 9 * * 1');      // Every Monday at 09:00
```

`getIntervalInSeconds()` returns `null`, because a cron expression has no fixed interval.

#### IntervalTrigger

Repeats at a fixed interval.

```php
use WPPack\Component\Scheduler\Trigger\IntervalTrigger;

$trigger = new IntervalTrigger(
    intervalInSeconds: 300,     // Every 5 minutes
    from: new \DateTimeImmutable('2024-01-01 00:00:00'), // Start date and time (optional)
);
```

With `from`, the first run happens at or after that time. Without it, the trigger is due immediately. `EventBridgeScheduler` does not use `from`.

#### WpCronScheduleTrigger

Uses the built-in named schedules of WordPress WP-Cron.

```php
use WPPack\Component\Scheduler\Trigger\WpCronScheduleTrigger;

$trigger = new WpCronScheduleTrigger('daily');
```

| Schedule name | Interval |
|---------------|------------|
| `hourly` | 3600 seconds (1 hour) |
| `twicedaily` | 43200 seconds (12 hours) |
| `daily` | 86400 seconds (1 day) |
| `weekly` | 604800 seconds (1 week) |

You can also use schedule names registered in WordPress (`wp_get_schedules()`), for example with the `cron_schedules` filter. An unknown schedule name throws an `InvalidArgumentException`.

#### DateTimeTrigger

A trigger that runs once at a given date and time. `OneTimeMessage` uses it.

```php
use WPPack\Component\Scheduler\Trigger\DateTimeTrigger;

$trigger = new DateTimeTrigger(
    new \DateTimeImmutable('2024-12-31 23:59:59'),
);

$trigger->getDateTime(); // DateTimeImmutable
```

- For a date and time in the past, `getNextRunDate()` returns `null`
- After it has run once (`$lastRun` is not null), it also returns `null`
- `getIntervalInSeconds()` returns `null`

#### JitterTrigger

A decorator that adds a random delay (jitter) to an inner trigger. It keeps several schedules from running at the same time.

```php
use WPPack\Component\Scheduler\Trigger\JitterTrigger;
use WPPack\Component\Scheduler\Trigger\IntervalTrigger;

$trigger = new JitterTrigger(
    inner: new IntervalTrigger(3600),
    maxJitterSeconds: 120,  // Default: 60
);
```

A random delay of 0 to `maxJitterSeconds` seconds is added to the return value of `getNextRunDate()`. The built-in backends (WP-Cron / Action Scheduler / EventBridge) register only the inner trigger, so the jitter does not affect the actual run time.

### Trigger comparison

| Trigger | Purpose | `getIntervalInSeconds()` | Example |
|---------|------|-------------------------|-----|
| `CronExpressionTrigger` | Cron expression schedule | `null` | `0 3 * * *` |
| `IntervalTrigger` | Fixed interval | The given value | Every 300 seconds |
| `WpCronScheduleTrigger` | Named WP-Cron schedule | The corresponding number of seconds | `daily` |
| `DateTimeTrigger` | Runs once | `null` | 2024-12-31 |
| `JitterTrigger` | With a random delay | The value of the inner trigger | 0 to 60 seconds |

## RecurringMessage

Defines a message that runs repeatedly. Create it with one of four static factory methods.

### `schedule()` — named WP-Cron schedule

```php
use WPPack\Component\Scheduler\Message\RecurringMessage;

RecurringMessage::schedule('hourly', new HourlyMessage());
RecurringMessage::schedule('twicedaily', new TwiceDailyMessage());
RecurringMessage::schedule('daily', new DailyMessage());
RecurringMessage::schedule('weekly', new WeeklyMessage());
```

### `every()` — interval

Takes the interval in a human-readable format.

```php
RecurringMessage::every('30 seconds', new FrequentMessage());
RecurringMessage::every('5 minutes', new FiveMinuteMessage());
RecurringMessage::every('1 hour', new HourlyMessage());
RecurringMessage::every('2 hours', new BiHourlyMessage());
RecurringMessage::every('1 day', new DailyMessage());
RecurringMessage::every('1 week', new WeeklyMessage());
```

Supported formats:

| Unit | Singular / plural |
|------|---------------|
| Seconds | `second` / `seconds` |
| Minutes | `minute` / `minutes` |
| Hours | `hour` / `hours` |
| Days | `day` / `days` |
| Weeks | `week` / `weeks` |

### `cron()` — cron expression

```php
RecurringMessage::cron('0 3 * * *', new NightlyCleanupMessage());
RecurringMessage::cron('*/15 * * * *', new FrequentCheckMessage());
RecurringMessage::cron('0 9 * * 1', new MondayReportMessage());
```

### `trigger()` — custom trigger

Accepts any implementation of `TriggerInterface`.

```php
use WPPack\Component\Scheduler\Trigger\JitterTrigger;
use WPPack\Component\Scheduler\Trigger\IntervalTrigger;

RecurringMessage::trigger(
    new JitterTrigger(new IntervalTrigger(3600), maxJitterSeconds: 120),
    new HourlyMessage(),
);
```

### `name()` — setting a name

The `name()` method gives the schedule a name (fluent). The backends do not use the name. To use it as the schedule ID, pass the value of `getName()` yourself when you register the schedule.

```php
RecurringMessage::schedule('daily', new CleanupMessage())
    ->name('daily-cleanup');
```

### RecurringMessage API

| Method | Return value | Description |
|---------|--------|------|
| `schedule(string, object)` | `self` | Named WP-Cron schedule |
| `every(string, object)` | `self` | Interval |
| `cron(string, object)` | `self` | Cron expression |
| `trigger(TriggerInterface, object)` | `self` | Custom trigger |
| `name(string)` | `self` | Sets the name (fluent) |
| `getTrigger()` | `TriggerInterface` | Gets the trigger |
| `getMessage()` | `object` | Gets the message |
| `getName()` | `?string` | Gets the name (`null` if not set) |

## OneTimeMessage

Defines a message that runs once at a given date and time. It uses `DateTimeTrigger` internally.

### `at()` — date and time

```php
use WPPack\Component\Scheduler\Message\OneTimeMessage;

OneTimeMessage::at(
    new \DateTimeImmutable('2024-12-31 23:59:59'),
    new NewYearMessage(),
);
```

### `delay()` — delay (string)

Sets a delay relative to the current time.

```php
OneTimeMessage::delay('30 minutes', new ReminderMessage());
OneTimeMessage::delay('2 hours', new FollowUpMessage());
OneTimeMessage::delay('1 day', new DailyDigestMessage());
```

The units are `second` / `minute` / `hour` / `day` (plurals also work). `week` is not supported.

### `delaySeconds()` — delay (seconds)

```php
OneTimeMessage::delaySeconds(1800, new ReminderMessage());
```

### `name()` — setting a name

```php
OneTimeMessage::at($dateTime, new ReminderMessage())
    ->name('welcome-reminder');
```

### OneTimeMessage API

| Method | Return value | Description |
|---------|--------|------|
| `at(DateTimeImmutable, object)` | `self` | Date and time |
| `delay(string, object)` | `self` | Delay (string) |
| `delaySeconds(int, object)` | `self` | Delay (seconds) |
| `name(string)` | `self` | Sets the name (fluent) |
| `getTrigger()` | `TriggerInterface` | Gets the trigger |
| `getMessage()` | `object` | Gets the message |
| `getName()` | `?string` | Gets the name |

## Schedule and ScheduleProviderInterface

### ScheduleProviderInterface

```php
namespace WPPack\Component\Scheduler;

interface ScheduleProviderInterface
{
    public function getSchedule(): Schedule;
}
```

### The `#[AsSchedule]` attribute

An attribute that gives a provider name to a class that implements `ScheduleProviderInterface`.

> [!NOTE]
> No code reads `#[AsSchedule]` yet. The attribute does not register the schedule, so register it in your own code as shown in [Registering schedules](#registering-schedules).

```php
use WPPack\Component\Scheduler\Attribute\AsSchedule;

#[AsSchedule]                          // name: 'default'
#[AsSchedule(name: 'maintenance')]     // Named
```

| Parameter | Type | Default | Description |
|-----------|------|-----------|------|
| `name` | `string` | `'default'` | Name of the schedule provider |

### The Schedule class

`Schedule` is a collection of schedules. Add `RecurringMessage` / `OneTimeMessage` objects with `add()` (fluent).

```php
use WPPack\Component\Scheduler\Schedule;
use WPPack\Component\Scheduler\Message\RecurringMessage;
use WPPack\Component\Scheduler\Message\OneTimeMessage;

$schedule = (new Schedule())
    ->add(RecurringMessage::schedule('daily', new CleanupMessage()))
    ->add(RecurringMessage::every('30 minutes', new CachePurgeMessage()))
    ->add(RecurringMessage::cron('0 3 * * *', new NightlyBackupMessage()))
    ->add(OneTimeMessage::delay('1 hour', new WelcomeMessage()));
```

| Method | Return value | Description |
|---------|--------|------|
| `add(ScheduledMessage)` | `self` | Adds a message (fluent) |
| `getMessages()` | `list<ScheduledMessage>` | Gets all messages |

### Registering schedules

Pass the messages of the provider to `SchedulerInterface::schedule()` to register them.

```php
use WPPack\Component\Scheduler\Scheduler\WpCronScheduler;

$scheduler = new WpCronScheduler();

foreach ((new CleanupScheduleProvider())->getSchedule()->getMessages() as $message) {
    $id = $message->getName();

    if ($id !== null && !$scheduler->has($id)) {
        $scheduler->schedule($id, $message);
    }
}
```

`schedule()` replaces an existing registration and also recalculates the next run time. If you call it on every request, check with `has()` first, as in this example.

### Example with several providers

```php
use WPPack\Component\Scheduler\Attribute\AsSchedule;
use WPPack\Component\Scheduler\Message\RecurringMessage;
use WPPack\Component\Scheduler\Schedule;
use WPPack\Component\Scheduler\ScheduleProviderInterface;

#[AsSchedule(name: 'maintenance')]
final class MaintenanceScheduleProvider implements ScheduleProviderInterface
{
    public function getSchedule(): Schedule
    {
        return (new Schedule())
            ->add(RecurringMessage::schedule('daily', new CleanupMessage()))
            ->add(RecurringMessage::schedule('weekly', new OptimizeTablesMessage()));
    }
}

#[AsSchedule(name: 'reporting')]
final class ReportingScheduleProvider implements ScheduleProviderInterface
{
    public function getSchedule(): Schedule
    {
        return (new Schedule())
            ->add(RecurringMessage::cron('0 9 * * 1', new WeeklyReportMessage()))
            ->add(RecurringMessage::every('1 hour', new MetricsCollectionMessage()));
    }
}
```

## SchedulerInterface (backends)

`SchedulerInterface` is the CRUD API for registering, removing, and checking schedules. Each backend has its own implementation.

```php
namespace WPPack\Component\Scheduler\Scheduler;

interface SchedulerInterface
{
    public function schedule(string $scheduleId, ScheduledMessage $message): void;
    public function unschedule(string $scheduleId): void;
    public function has(string $scheduleId): bool;
    public function getNextRunDate(string $scheduleId): ?\DateTimeImmutable;
    public function createScheduleRaw(
        string $scheduleId,
        string $expression,
        string $payload,
        bool $autoDelete = false,
        ?\DateTimeImmutable $startDate = null,
    ): void;
}
```

`createScheduleRaw()` takes an EventBridge expression directly. `WpCronScheduler` and `ActionSchedulerScheduler` throw a `LogicException`, and `NullScheduler` does nothing. For details, see [EventBridgeScheduler](eventbridge-scheduler.md#createscheduleraw).

### Backend comparison

| Backend | Package | Reliability | Environment |
|------------|-----------|--------|---------|
| WpCronScheduler | `wppack/scheduler` | Standard | Standard WordPress |
| ActionSchedulerScheduler | `wppack/scheduler` | High | WooCommerce sites |
| EventBridgeScheduler | `wppack/eventbridge-scheduler` | Highest | Serverless (AWS) |
| NullScheduler | `wppack/scheduler` | — | Tests |

### Supported triggers

| Trigger | WpCronScheduler | ActionSchedulerScheduler | EventBridgeScheduler |
|---------|-----------------|--------------------------|----------------------|
| `CronExpressionTrigger` | — | Yes | Yes |
| `IntervalTrigger` | Yes | Yes | Yes (rounded up to minutes) |
| `WpCronScheduleTrigger` | — | — | Yes |
| `DateTimeTrigger` | Yes | Yes | Yes |
| `JitterTrigger` | Registers the inner trigger | Registers the inner trigger | Registers the inner trigger |

`WpCronScheduler` and `ActionSchedulerScheduler` throw a `LogicException` for a trigger they do not support. `RecurringMessage::schedule()` uses `WpCronScheduleTrigger`, so with these two backends use `RecurringMessage::every()` instead.

### WpCronScheduler

Registers schedules in the standard WP-Cron of WordPress. The schedule ID becomes the hook name, and the message is passed as the first argument, as the string `base64_encode(serialize($message))`. To run the message, add a callback to that hook and pass the message to the `MessageBus`.

```php
use WPPack\Component\Scheduler\Message\RecurringMessage;
use WPPack\Component\Scheduler\Scheduler\WpCronScheduler;

add_action('cleanup-old-posts', static function (string $payload) use ($messageBus): void {
    $messageBus->dispatch(unserialize(base64_decode($payload)));
});

$scheduler = new WpCronScheduler();

if (!$scheduler->has('cleanup-old-posts')) {
    $scheduler->schedule('cleanup-old-posts', RecurringMessage::every('1 day', new CleanupOldPostsMessage()));
}
```

The interval is added to `cron_schedules` under the name `wppack_every_{seconds}s`. If registration fails, a `SchedulerException` is thrown.

### ActionSchedulerScheduler

Registers schedules in Action Scheduler (`woocommerce/action-scheduler`). The hook name and the payload format are the same as in `WpCronScheduler`.

```php
use WPPack\Component\Scheduler\Message\RecurringMessage;
use WPPack\Component\Scheduler\Scheduler\ActionSchedulerScheduler;

$scheduler = new ActionSchedulerScheduler(group: 'wppack'); // Default: 'wppack'

if (!$scheduler->has('nightly-cleanup')) {
    $scheduler->schedule('nightly-cleanup', RecurringMessage::cron('0 3 * * *', new CleanupOldPostsMessage()));
}
```

Call it after Action Scheduler is initialized (on the `action_scheduler_init` action or later). If Action Scheduler is not loaded, a `SchedulerException` is thrown.

> [!WARNING]
> `unschedule()` cancels only actions without arguments, so the actions registered by `schedule()`, which carry the payload as an argument, remain. Calling `schedule()` again also leaves the old action in place. To cancel one, call `as_unschedule_all_actions('nightly-cleanup', null, 'wppack')`.

### EventBridgeScheduler

See [eventbridge-scheduler.md](eventbridge-scheduler.md). Schedule groups are not created automatically, so create them in AWS beforehand.

### NullScheduler

An in-memory implementation for tests. It does not schedule anything; it keeps the registered messages.

```php
use WPPack\Component\Scheduler\Message\RecurringMessage;
use WPPack\Component\Scheduler\Scheduler\NullScheduler;

$scheduler = new NullScheduler();
$scheduler->schedule('daily-cleanup', RecurringMessage::schedule('daily', new CleanupMessage()));

$scheduler->has('daily-cleanup');    // true
$scheduler->unschedule('daily-cleanup');
$scheduler->has('daily-cleanup');    // false

// For tests: get the registered messages
$schedules = $scheduler->getSchedules(); // array<string, ScheduledMessage>
```

## Named hook attributes

→ See the [Hook component documentation](../hook/scheduler.md).

## Messenger integration

Messages defined with Scheduler are processed by the `MessageBus` of `wppack/messenger`. With `EventBridgeScheduler`, `SqsEventHandler` dispatches the message; with `WpCronScheduler` and `ActionSchedulerScheduler`, the hook callback that you register does. Define message classes as plain POPOs and connect a handler with `#[AsMessageHandler]` (see [Registering handlers automatically](../messenger/README.md#registering-handlers-automatically)).

```
Schedule → SchedulerInterface::schedule()
                 ↓ when the schedule runs
         MessageBus::dispatch($message)
                 ↓
         #[AsMessageHandler] → Handler
```

```php
use WPPack\Component\Messenger\Attribute\AsMessageHandler;

final readonly class CleanupMessage
{
    public function __construct(
        public int $retentionDays = 30,
    ) {}
}

#[AsMessageHandler]
final class CleanupMessageHandler
{
    public function __invoke(CleanupMessage $message): void
    {
        // Delete data older than retentionDays
    }
}
```

## Testing

Test with a combination of `NullScheduler` and `TestMessageBus`.

```php
use PHPUnit\Framework\TestCase;
use WPPack\Component\Scheduler\Schedule;
use WPPack\Component\Scheduler\Message\RecurringMessage;
use WPPack\Component\Scheduler\Scheduler\NullScheduler;
use WPPack\Component\Messenger\Test\TestMessageBus;

class CleanupScheduleProviderTest extends TestCase
{
    public function testScheduleContainsDailyCleanup(): void
    {
        $provider = new CleanupScheduleProvider();
        $schedule = $provider->getSchedule();

        $messages = $schedule->getMessages();
        $this->assertNotEmpty($messages);
        $this->assertInstanceOf(CleanupOldPostsMessage::class, $messages[0]->getMessage());
    }

    public function testScheduleRegistration(): void
    {
        $scheduler = new NullScheduler();

        $scheduler->schedule('daily-cleanup', RecurringMessage::schedule('daily', new CleanupMessage()));

        $this->assertTrue($scheduler->has('daily-cleanup'));
        $this->assertNotNull($scheduler->getNextRunDate('daily-cleanup'));
    }

    public function testMessageDispatching(): void
    {
        $testBus = new TestMessageBus();

        $testBus->dispatch(new CleanupMessage(retentionDays: 7));

        $messages = $testBus->getDispatchedMessages();
        $this->assertCount(1, $messages);
        $this->assertSame(7, $messages[0]->retentionDays);
    }
}
```

## Main classes

| Class | Description |
|-------|------|
| `Attribute\AsSchedule` | Marks a schedule provider (no code reads it yet) |
| `ScheduleProviderInterface` | Schedule definition interface |
| `Schedule` | Schedule collection |
| `Message\ScheduledMessage` | Scheduled message interface |
| `Message\RecurringMessage` | Recurring message |
| `Message\OneTimeMessage` | One-time message |
| `Message\WpCronMessage` | Message that represents a WP-Cron event (used by the EventBridge integration) |
| `Message\ActionSchedulerMessage` | Message that represents an Action Scheduler action (used by the EventBridge integration) |
| `Trigger\TriggerInterface` | Trigger interface |
| `Trigger\CronExpressionTrigger` | Cron expression trigger |
| `Trigger\IntervalTrigger` | Fixed interval trigger |
| `Trigger\WpCronScheduleTrigger` | Named WP-Cron schedule trigger |
| `Trigger\DateTimeTrigger` | Date and time trigger |
| `Trigger\JitterTrigger` | Trigger decorator that adds jitter |
| `Scheduler\SchedulerInterface` | Backend CRUD interface |
| `Scheduler\WpCronScheduler` | WP-Cron backend |
| `Scheduler\ActionSchedulerScheduler` | Action Scheduler backend |
| `Scheduler\NullScheduler` | In-memory implementation for tests |
| `Exception\SchedulerException` | Scheduler exception |
| `Exception\InvalidArgumentException` | Invalid argument exception |
| `Exception\LogicException` | Logic exception |

## Dependencies

### Required
- **wppack/messenger** -- Message bus foundation
- **dragonmantank/cron-expression ^3.0** -- Cron expression parser
- **WordPress 7.2 or later**

### Recommended
- **wppack/eventbridge-scheduler** -- EventBridge backend (high-reliability scheduling)
- **woocommerce/action-scheduler** -- Required for `ActionSchedulerScheduler`
