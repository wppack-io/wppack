# Stopwatch

English | [日本語](../../ja/components/stopwatch/README.md)

A component that measures the execution time and memory usage of code. You start and stop named timers and get the results as events.

## Installation

```bash
composer require wppack/stopwatch
```

PHP 8.2 or later is required.

## Measuring code

```php
use WPPack\Component\Stopwatch\Stopwatch;

$stopwatch = new Stopwatch();

// Start a timer
$stopwatch->start('my_operation', 'app');

// ... expensive work ...

// Stop the timer and get the event
$event = $stopwatch->stop('my_operation');

echo $event->duration; // milliseconds
echo $event->memory;   // bytes (memory_get_usage when stopped)
echo $event->category; // 'app'
```

## Measuring several operations

Several timers can run at the same time.

```php
$stopwatch->start('db_query', 'database');
$stopwatch->start('template', 'rendering');

$stopwatch->stop('db_query');
$stopwatch->stop('template');

// Get all completed events
$events = $stopwatch->getEvents();
```

## Showing the results in the debug toolbar

The `StopwatchDataCollector` of `wppack/debug` collects the completed events of the injected `Stopwatch`, and shows them in the Stopwatch panel and the Performance panel of the debug toolbar. With a DI container, inject the `Stopwatch` service of the container and measure with it. Events of another `Stopwatch` that you created with `new` are not shown.

The `Profiler` of the same package measures the execution time of a closure. See [Debug](../debug/README.md#measuring-a-closure) for how to use it.

## Reference

### Stopwatch

| Method | Description |
|---|---|
| `start(string $name, string $category = 'default'): void` | Starts a timer. A running timer with the same name starts over |
| `stop(string $name): StopwatchEvent` | Stops a timer and returns the event. Throws `\LogicException` if it was not started |
| `isStarted(string $name): bool` | Returns whether a timer is running |
| `getEvent(string $name): StopwatchEvent` | Returns a completed event. Throws `\LogicException` if there is none |
| `getEvents(): array<string, StopwatchEvent>` | Returns all completed events, keyed by timer name. If a name is measured more than once, only the last result is included |
| `reset(): void` | Removes all timers and events |

### StopwatchEvent

All properties are `readonly`.

| Property | Type | Description |
|---|---|---|
| `name` | `string` | Timer name |
| `category` | `string` | Category |
| `duration` | `float` | Execution time (milliseconds) |
| `memory` | `int` | Memory usage when stopped (bytes) |
| `startTime` | `float` | Start time (milliseconds, from `hrtime()`) |
| `endTime` | `float` | End time (milliseconds, from `hrtime()`) |
