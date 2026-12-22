# Scheduler named hook attributes

English | [日本語](../../ja/components/hook/scheduler.md)

> Recommended location for subscribers that use named hooks: `src/Scheduler/Subscriber/`

## Action attributes

### #[ScheduledEventAction]

**WordPress hook:** dynamic hook based on the event name
**Purpose:** defines what to do when a scheduled event fires.

```php
use WPPack\Component\Hook\Attribute\Scheduler\Action\ScheduledEventAction;

class ScheduledJobs
{
    public function __construct(
        private readonly SyncRunner $runner,
    ) {}

    #[ScheduledEventAction(event: 'wppack_process_queue', priority: 10)]
    public function processJobQueue(): void
    {
        // Process the job queue
    }

    #[ScheduledEventAction(event: 'wppack_sync_data', priority: 10)]
    public function syncExternalData(array $args = []): void
    {
        $sync_type = $args['type'] ?? 'full';

        match ($sync_type) {
            'full' => $this->runner->runFullSync(),
            'incremental' => $this->runner->runIncrementalSync(),
            default => throw new \InvalidArgumentException("Unknown sync type: {$sync_type}"),
        };
    }
}
```

### #[WpCronAction]

**WordPress hook:** `wp_cron`
**Purpose:** runs when the `wp_cron` hook is fired. WordPress core does not fire this hook (`wp_cron` is the name of a core function). The method runs only if other code fires the hook.

```php
use WPPack\Component\Hook\Attribute\Scheduler\Action\WpCronAction;

class CronMonitor
{
    #[WpCronAction(priority: 10)]
    public function onCronRun(): void
    {
        // Monitoring when the wp_cron hook is fired
    }
}
```

## Filter attributes

### #[CronSchedulesFilter]

**WordPress hook:** `cron_schedules`
**Purpose:** adds custom cron schedules.

```php
use WPPack\Component\Hook\Attribute\Scheduler\Filter\CronSchedulesFilter;

class CronScheduleManager
{
    #[CronSchedulesFilter(priority: 10)]
    public function registerCustomSchedules(array $schedules): array
    {
        $schedules['five_minutes'] = [
            'interval' => 300,
            'display' => __('Every 5 Minutes', 'wppack'),
        ];

        return $schedules;
    }
}
```

### #[PreScheduleEventFilter]

**WordPress hook:** `pre_schedule_event`
**Purpose:** changes or prevents the scheduling of an event.

```php
use WPPack\Component\Hook\Attribute\Scheduler\Filter\PreScheduleEventFilter;

class ScheduleValidator
{
    #[PreScheduleEventFilter(priority: 10)]
    public function validateScheduling($pre, \stdClass $event, bool $wp_error)
    {
        if ($this->isDuplicateJob($event)) {
            return $wp_error ? new \WP_Error(
                'duplicate_event',
                __('This event is already scheduled', 'wppack')
            ) : false;
        }

        return $pre;
    }
}
```

### #[PreUnscheduleEventFilter]

**WordPress hook:** `pre_unschedule_event`
**Purpose:** controls the unscheduling of an event.

```php
use WPPack\Component\Hook\Attribute\Scheduler\Filter\PreUnscheduleEventFilter;

class UnscheduleManager
{
    #[PreUnscheduleEventFilter(priority: 10)]
    public function validateUnscheduling($pre, int $timestamp, string $hook, array $args, bool $wp_error)
    {
        // WP-Cron itself unschedules the events it runs, so do not block it
        if (wp_doing_cron()) {
            return $pre;
        }

        $protected_events = ['wppack_health_check', 'wppack_security_scan'];

        if (in_array($hook, $protected_events) && !current_user_can('manage_options')) {
            return $wp_error ? new \WP_Error(
                'protected_event',
                __('Cannot unschedule protected system event', 'wppack')
            ) : false;
        }

        return $pre;
    }
}
```

### #[PreDoEventFilter]

**WordPress hook:** `pre_do_event`
**Purpose:** filters the value of the `pre_do_event` hook. WordPress core does not fire this hook. The method runs only if other code fires the hook.

```php
use WPPack\Component\Hook\Attribute\Scheduler\Filter\PreDoEventFilter;

class EventExecutionGuard
{
    #[PreDoEventFilter(priority: 10)]
    public function beforeEventExecution($pre, \stdClass $event)
    {
        // Guard before the event runs
        return $pre;
    }
}
```

### #[ScheduleEventFilter]

**WordPress hook:** `schedule_event`
**Purpose:** changes a scheduled event.

```php
use WPPack\Component\Hook\Attribute\Scheduler\Filter\ScheduleEventFilter;

class EventModifier
{
    #[ScheduleEventFilter(priority: 10)]
    public function modifyScheduledEvent($event)
    {
        // Change the event and return it
        return $event;
    }
}
```

### #[GetScheduleFilter]

**WordPress hook:** `get_schedule`
**Purpose:** filters the retrieval of schedule information.

```php
use WPPack\Component\Hook\Attribute\Scheduler\Filter\GetScheduleFilter;

class ScheduleOverride
{
    #[GetScheduleFilter(priority: 10)]
    public function filterSchedule($schedule)
    {
        // Filter the schedule information
        return $schedule;
    }
}
```

## List of hook attributes

```php
// Action
#[ScheduledEventAction(event: '...', priority: 10)]  // Handle a scheduled event
#[WpCronAction(priority: 10)]                          // wp_cron (not fired by core)

// Filter — schedule management
#[CronSchedulesFilter(priority: 10)]                   // Add custom cron schedules
#[ScheduleEventFilter(priority: 10)]                   // Change a scheduled event
#[GetScheduleFilter(priority: 10)]                     // Retrieve schedule information

// Filter — event control
#[PreScheduleEventFilter(priority: 10)]                // Control scheduling
#[PreUnscheduleEventFilter(priority: 10)]              // Control unscheduling
#[PreDoEventFilter(priority: 10)]                      // pre_do_event (not fired by core)
```
