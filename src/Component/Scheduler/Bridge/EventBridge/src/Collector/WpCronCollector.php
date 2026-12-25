<?php

/*
 * This file is part of the WPPack package.
 *
 * (c) Tsuyoshi Tsurushima
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

declare(strict_types=1);

namespace WPPack\Component\Scheduler\Bridge\EventBridge\Collector;

use WPPack\Component\Scheduler\Bridge\EventBridge\CronArrayHelper;

/**
 * Collects all WP-Cron events from the database.
 */
final class WpCronCollector
{
    /**
     * @return list<array{hook: string, args: array<mixed>, schedule: string|false, interval: int, timestamp: int, failed: bool}>
     */
    public function collect(): array
    {
        $crons = CronArrayHelper::stored();
        $events = [];

        foreach ($crons as $timestamp => $hooks) {
            foreach ($hooks as $hook => $entries) {
                foreach ($entries as $entry) {
                    $events[] = [
                        'hook' => $hook,
                        'args' => $entry['args'] ?? [], // @phpstan-ignore nullCoalesce.offset (cron entries written by other code may lack the key)
                        'schedule' => $entry['schedule'] ?? false, // @phpstan-ignore nullCoalesce.offset (cron entries written by other code may lack the key)
                        // A plugin can give the interval as a float or a string
                        'interval' => (int) ($entry['interval'] ?? 0),
                        'timestamp' => (int) $timestamp,
                        'failed' => isset($entry['failed']),
                    ];
                }
            }
        }

        return $events;
    }
}
