# Replacing WP-Cron

English | [日本語](../../../ja/components/scheduler/eventbridge/wp-cron.md)

Runs the events registered with `wp_schedule_event()` and the like on EventBridge. The code of WordPress and your plugins stays as it is.

First [set up EventBridge](README.md#setting-up).

## Switching over

Register `WpCronInterceptor` in an mu-plugin.

```php
<?php
// wp-content/mu-plugins/eventbridge-wp-cron.php

use WPPack\Component\Scheduler\Bridge\EventBridge\EventBridgeScheduleFactory;
use WPPack\Component\Scheduler\Bridge\EventBridge\Interceptor\WpCronInterceptor;
use WPPack\Component\Scheduler\Bridge\EventBridge\SqsPayloadFactory;

$interceptor = new WpCronInterceptor(
    scheduler: require '/path/to/eventbridge.php',
    scheduleFactory: new EventBridgeScheduleFactory(),
    payloadFactory: new SqsPayloadFactory(),
    logger: $logger, // a PSR-3 logger; without one, failures are not recorded
);
$interceptor->register();
```

This registers the events that already exist with EventBridge. Run it **once**, at the start.

```php
$count = $interceptor->synchronize(); // the number of events registered
```

On Lambda, register `WpCronMessageHandler` ([example](README.md#3-process-messages-on-lambda)).

## Behavior after switching

| | Behavior |
|---|---|
| `wp_schedule_event()` and the other functions | Work as before |
| `wp_next_scheduled()` and admin tools | Show the events as before. They are still kept in `wp_options` |
| Running events in WordPress | **Stops.** `DISABLE_WP_CRON` is set to `true` if it is not defined |

## How it works

```mermaid
sequenceDiagram
    participant P as Plugin
    participant W as WordPress
    participant E as EventBridge
    participant L as Lambda

    P->>W: wp_schedule_event()
    W->>W: Save in wp_options
    W->>E: Create the schedule
    Note over E,L: At the scheduled time (through SQS)
    E->>L: Message
    L->>L: Run the hook
    L->>W: Update the next run
```

The event is saved in `wp_options` first, so it is not lost if EventBridge fails. However, it does not run until you [register it again](operations.md#a-schedule-cannot-be-registered).

## Switching back

Remove the mu-plugin, and WordPress runs the events again. The schedules in EventBridge stay, so delete the schedule group to keep the events from running twice. On a multisite, delete the groups of all sites (`wppack_2` and so on).

```bash
aws scheduler delete-schedule-group --name wppack
```
