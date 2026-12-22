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

namespace WPPack\Component\Scheduler\Scheduler;

use WPPack\Component\Scheduler\Message\ScheduledMessage;

interface SchedulerInterface
{
    public function schedule(string $scheduleId, ScheduledMessage $message): void;

    public function unschedule(string $scheduleId): void;

    public function has(string $scheduleId): bool;

    public function getNextRunDate(string $scheduleId): ?\DateTimeImmutable;

    /**
     * Create or update a schedule from raw EventBridge parameters.
     *
     * Used by interceptors to create schedules from WP-Cron / Action Scheduler
     * parameters without constructing a ScheduledMessage.
     *
     * @param \DateTimeImmutable|null $startDate The first run of a rate() schedule; without it, it runs at once
     */
    public function createScheduleRaw(
        string $scheduleId,
        string $expression,
        string $payload,
        bool $autoDelete = false,
        ?\DateTimeImmutable $startDate = null,
    ): void;
}
