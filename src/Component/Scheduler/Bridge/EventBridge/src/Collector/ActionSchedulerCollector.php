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
 * Collects the pending actions of Action Scheduler from its data store.
 *
 * @phpstan-type Action array{hook: string, args: array<mixed>, group: string, actionId: int, scheduleType: string, interval: int, cronExpression: string, scheduledDate: \DateTimeImmutable|null, nextRun: int|null}
 */
final class ActionSchedulerCollector
{
    /**
     * @param list<int> $unreadable is given the IDs of pending actions whose details cannot be read
     *
     * @param-out list<int> $unreadable
     *
     * @return list<Action>
     */
    public function collect(array &$unreadable = []): array
    {
        $unreadable = [];
        if (!class_exists(\ActionScheduler::class)) {
            return [];
        }

        // @codeCoverageIgnoreStart
        global $wpdb;

        $actionIds = \ActionScheduler::store()->query_actions([
            'status' => \ActionScheduler_Store::STATUS_PENDING,
            'per_page' => -1,
        ]);
        if ($wpdb->last_error !== '') {
            throw new \RuntimeException('The actions of Action Scheduler could not be read: ' . $wpdb->last_error);
        }

        $actions = [];
        foreach ($actionIds as $id) {
            $action = $this->find((int) $id);
            if ($action !== null) {
                $actions[] = $action;
            } else {
                $unreadable[] = (int) $id;
            }
        }

        return $actions;
        // @codeCoverageIgnoreEnd
    }

    /**
     * @codeCoverageIgnore — requires Action Scheduler
     *
     * @return Action|null
     */
    public function find(int $actionId): ?array
    {
        $action = \ActionScheduler::store()->fetch_action((string) $actionId);
        // What the store gives for an action that is not there
        if (!$action instanceof \ActionScheduler_Action || $action instanceof \ActionScheduler_NullAction) {
            return null;
        }

        $schedule = $action->get_schedule();
        $timestamp = method_exists($schedule, 'get_date') ? $schedule->get_date()?->getTimestamp() : null;

        return [
            'hook' => $action->get_hook(),
            'args' => $action->get_args(),
            'group' => $action->get_group(),
            'actionId' => $actionId,
            'scheduleType' => $this->resolveScheduleType($schedule),
            'interval' => $this->resolveInterval($schedule),
            'cronExpression' => $this->resolveCronExpression($schedule),
            'scheduledDate' => $timestamp !== null ? new \DateTimeImmutable('@' . $timestamp) : null,
            'nextRun' => $timestamp !== null && $timestamp <= time() && $schedule instanceof \ActionScheduler_Abstract_RecurringSchedule
                ? $schedule->get_next(new \DateTime())?->getTimestamp()
                : $timestamp,
        ];
    }

    /**
     * @codeCoverageIgnore — requires Action Scheduler plugin class definitions
     */
    private function resolveScheduleType(\ActionScheduler_Schedule $schedule): string
    {
        return match (true) {
            $schedule instanceof \ActionScheduler_CronSchedule => 'cron',
            $schedule instanceof \ActionScheduler_IntervalSchedule => 'interval',
            $schedule instanceof \ActionScheduler_SimpleSchedule => 'single',
            default => 'async',
        };
    }

    /**
     * @codeCoverageIgnore — requires Action Scheduler plugin class definitions
     */
    private function resolveInterval(\ActionScheduler_Schedule $schedule): int
    {
        if ($schedule instanceof \ActionScheduler_IntervalSchedule) {
            return (int) $schedule->get_recurrence();
        }

        return 0;
    }

    /**
     * @codeCoverageIgnore — requires Action Scheduler plugin class definitions
     */
    private function resolveCronExpression(\ActionScheduler_Schedule $schedule): string
    {
        if ($schedule instanceof \ActionScheduler_CronSchedule) {
            return (string) $schedule->get_recurrence();
        }

        return '';
    }
}
