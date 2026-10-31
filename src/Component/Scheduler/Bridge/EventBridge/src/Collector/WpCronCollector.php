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

/**
 * Collects all WP-Cron events from the local cron array.
 *
 * Used for initial migration to EventBridge (e.g., on plugin activation
 * or via WP-CLI `wp wppack scheduler sync`).
 */
final class WpCronCollector
{
    /**
     * @return list<array{hook: string, args: array<mixed>, schedule: string|false, interval: int, timestamp: int}>
     */
    public function collect(): array
    {
        $crons = _get_cron_array();
        $events = [];

        foreach ($crons as $timestamp => $hooks) {
            foreach ($hooks as $hook => $entries) {
                foreach ($entries as $entry) {
                    $events[] = [
                        'hook' => $hook,
                        'args' => $entry['args'] ?? [], // @phpstan-ignore nullCoalesce.offset (cron entries written by other code may lack the key)
                        'schedule' => $entry['schedule'] ?? false, // @phpstan-ignore nullCoalesce.offset (cron entries written by other code may lack the key)
                        'interval' => $entry['interval'] ?? 0,
                        'timestamp' => (int) $timestamp,
                    ];
                }
            }
        }

        return $events;
    }
}
