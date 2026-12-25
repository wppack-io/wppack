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

namespace WPPack\Plugin\EventBridgeSchedulerPlugin;

use WPPack\Component\Scheduler\Bridge\EventBridge\Synchronization\ScheduleSynchronizer;

/**
 * Synchronizes the schedules of the site every hour, itself as an event of
 * WP-Cron. That registers the events from before the plugin was activated, and
 * those whose registration has failed.
 */
final class SynchronizationTask
{
    public const HOOK = 'wppack_scheduler_synchronize';

    /** Seconds after its time at which the event is taken to have no schedule */
    private const OVERDUE = 900;

    public function __construct(
        private readonly ScheduleSynchronizer $synchronizer,
    ) {}

    public function register(): void
    {
        add_action(self::HOOK, $this->run(...));

        $next = wp_next_scheduled(self::HOOK);
        if (!wp_installing() && ($next === false || $next < time() - self::OVERDUE)) {
            // Its schedule may be gone: nothing else would bring it back
            wp_clear_scheduled_hook(self::HOOK);
            // A time that has passed would be put off by an hour
            wp_schedule_event(time() + MINUTE_IN_SECONDS, 'hourly', self::HOOK);
        }
    }

    private function run(): void
    {
        $this->synchronizer->synchronize();
    }
}
