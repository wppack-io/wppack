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

namespace WPPack\Component\Scheduler\Message;

/**
 * Tells which event of WP-Cron is due. Its arguments stay in WordPress.
 */
final readonly class WpCronMessage
{
    /**
     * @param string $key           tells the events of a hook apart, as in the cron option: a hash of the arguments
     * @param int    $timestamp     when the event was first to run
     * @param string $scheduledTime when this run was planned, in ISO 8601
     * @param string $scheduleId    the schedule that sends the message
     */
    public function __construct(
        public string $hook,
        public string $key,
        public string|false $schedule = false,
        public int $timestamp = 0,
        public string $scheduledTime = '',
        public string $scheduleId = '',
    ) {}
}
