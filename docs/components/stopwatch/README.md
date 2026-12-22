# Stopwatch

English | [日本語](../../ja/components/stopwatch/README.md)

A stopwatch component that measures the execution time of code. It starts and stops named timers and collects the timing data.

## Installation

```bash
composer require wppack/stopwatch
```

## Basic usage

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

## Running several timers at once

Several timers can run at the same time:

```php
$stopwatch->start('db_query', 'database');
$stopwatch->start('template', 'rendering');

$stopwatch->stop('db_query');
$stopwatch->stop('template');

// Get all completed events
$events = $stopwatch->getEvents();
```

## Integration with the Debug component

The `StopwatchDataCollector` of `wppack/debug` collects the completed events of the injected `Stopwatch`, and shows them in the Stopwatch panel and the Performance panel of the debug toolbar. With a DI container, inject the `Stopwatch` service of the container and measure with it. Events of a `Stopwatch` that you created with `new` are not shown.

`Profiler` measures the execution time of a closure.

```php
use WPPack\Component\Stopwatch\Stopwatch;
use WPPack\Component\Debug\Profiler\Profiler;

$stopwatch = new Stopwatch();
$profiler = new Profiler($stopwatch);

// profile() measures the execution time of the callback
$result = $profiler->profile('my_operation', function () {
    // work
    return 'done';
}, 'app');
```

## API reference

### Stopwatch

| Method | Description |
|---------|------|
| `start(string $name, string $category = 'default'): void` | Starts a named timer. A running timer with the same name starts over |
| `stop(string $name): StopwatchEvent` | Stops a timer and returns the event. Throws `\LogicException` if it was not started |
| `isStarted(string $name): bool` | Checks whether a timer is running |
| `getEvent(string $name): StopwatchEvent` | Gets a completed event. Throws `\LogicException` if there is none |
| `getEvents(): array<string, StopwatchEvent>` | Gets all completed events, keyed by timer name. If the same name is measured again, only the last result remains |
| `reset(): void` | Clears all timers and events |

### StopwatchEvent (readonly)

| Property | Type | Description |
|-----------|------|------|
| `name` | `string` | Timer name |
| `category` | `string` | Category label |
| `duration` | `float` | Execution time (milliseconds) |
| `memory` | `int` | Memory usage when stopped (bytes) |
| `startTime` | `float` | Start time (milliseconds, based on hrtime) |
| `endTime` | `float` | End time (milliseconds, based on hrtime) |

## Requirements

- PHP 8.2+
