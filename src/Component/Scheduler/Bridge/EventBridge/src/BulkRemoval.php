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

namespace WPPack\Component\Scheduler\Bridge\EventBridge;

use WPPack\Component\Scheduler\Scheduler\SchedulerInterface;

/**
 * Removes the schedules of many events: together with EventBridgeScheduler,
 * one after the other with another scheduler.
 *
 * @internal
 */
final class BulkRemoval
{
    public function __construct(
        private readonly SchedulerInterface $scheduler,
    ) {}

    /**
     * @param list<string> $scheduleIds
     *
     * @return array<string, \Throwable> the errors, by ID
     */
    public function remove(array $scheduleIds): array
    {
        if ($this->scheduler instanceof EventBridgeScheduler) {
            return $this->scheduler->unscheduleAll($scheduleIds);
        }

        $errors = [];
        foreach ($scheduleIds as $scheduleId) {
            try {
                $this->scheduler->unschedule($scheduleId);
            } catch (\Throwable $e) {
                $errors[$scheduleId] = $e;
            }
        }

        return $errors;
    }
}
