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

use WPPack\Component\Scheduler\Exception\SchedulerException;

/**
 * Who may run an Action Scheduler action, kept in the table of Action Scheduler.
 *
 * SQS can deliver a message twice, also while the first is still handled. Each
 * claim is a single UPDATE that only one of them can match.
 *
 * @internal
 *
 * @codeCoverageIgnore — requires Action Scheduler
 */
final class ActionSchedulerRuns
{
    /** Seconds after the planned time from which a pending action counts as left behind */
    private const OVERDUE_AFTER = 900;

    /**
     * The other stores of Action Scheduler keep no table to claim in.
     */
    public function isSupported(): bool
    {
        return \ActionScheduler::store() instanceof \ActionScheduler_DBStore;
    }

    /**
     * Takes a one-time action. A failed one is taken again, for the retries of
     * SQS, and so is one whose run began too long ago to be still going.
     */
    public function claimSingle(int $actionId, int $claimTimeout): bool
    {
        return $this->update(
            'status = %s, attempts = attempts + 1, last_attempt_gmt = %s, last_attempt_local = %s'
            . ' WHERE action_id = %d AND (status IN (%s, %s) OR (status = %s AND last_attempt_gmt <= %s))',
            [
                \ActionScheduler_Store::STATUS_RUNNING,
                ...$this->dates(time()),
                $actionId,
                \ActionScheduler_Store::STATUS_PENDING,
                \ActionScheduler_Store::STATUS_FAILED,
                \ActionScheduler_Store::STATUS_RUNNING,
                gmdate('Y-m-d H:i:s', time() - $claimTimeout),
            ],
        );
    }

    /**
     * Takes one run of a recurring action, which stays pending: the time the
     * run was planned for is kept as the last attempt, and neither that run
     * nor an earlier one can be taken again.
     *
     * @param int|null $scheduledTime null if the message does not tell: it is run
     */
    public function claimRecurring(int $actionId, ?int $scheduledTime, ?int $nextRun): bool
    {
        $set = 'attempts = attempts + 1, last_attempt_gmt = %s, last_attempt_local = %s';
        $where = ' WHERE action_id = %d AND status = %s';
        $values = $this->dates($scheduledTime ?? time());

        // Or Action Scheduler would report the action as past-due
        if ($nextRun !== null) {
            $set .= ', scheduled_date_gmt = %s, scheduled_date_local = %s';
            $values = [...$values, ...$this->dates($nextRun)];
        }

        $values = [...$values, $actionId, \ActionScheduler_Store::STATUS_PENDING];

        if ($scheduledTime !== null) {
            $where .= ' AND (last_attempt_gmt IS NULL OR last_attempt_gmt < %s)';
            $values[] = $this->dates($scheduledTime)[0];
        }

        return $this->update($set . $where, $values);
    }

    /**
     * Lets SQS retry a run of a recurring action that failed, unless a later one began.
     */
    public function releaseRecurring(int $actionId, int $scheduledTime): void
    {
        $this->update(
            'last_attempt_gmt = %s, last_attempt_local = %s WHERE action_id = %d AND last_attempt_gmt = %s',
            [...$this->dates($scheduledTime - 1), $actionId, $this->dates($scheduledTime)[0]],
        );
    }

    /**
     * Pending actions whose time has passed without a run.
     *
     * @return list<int>
     */
    public function overdue(int $limit): array
    {
        global $wpdb;

        $cutoff = gmdate('Y-m-d H:i:s', time() - self::OVERDUE_AFTER);

        return array_values(array_map('intval', $wpdb->get_col($wpdb->prepare(
            "SELECT action_id FROM {$wpdb->actionscheduler_actions}"
            . ' WHERE status = %s AND scheduled_date_gmt <= %s AND (last_attempt_gmt IS NULL OR last_attempt_gmt <= %s)'
            . ' ORDER BY scheduled_date_gmt, action_id LIMIT %d',
            \ActionScheduler_Store::STATUS_PENDING,
            $cutoff,
            $cutoff,
            $limit,
        ))));
    }

    /**
     * Keeps an action out of overdue() until its new schedule had time to run.
     *
     * @param int|null $nextRun of a recurring action that got one; without it, the action is overdue again later
     */
    public function rescheduled(int $actionId, ?int $nextRun): void
    {
        $columns = $nextRun !== null ? ['scheduled_date_gmt', 'scheduled_date_local'] : ['last_attempt_gmt', 'last_attempt_local'];

        $this->update(
            "{$columns[0]} = %s, {$columns[1]} = %s WHERE action_id = %d AND status = %s",
            [...$this->dates($nextRun ?? time()), $actionId, \ActionScheduler_Store::STATUS_PENDING],
        );
    }

    /**
     * @param list<int|string> $values
     */
    private function update(string $sql, array $values): bool
    {
        global $wpdb;

        $updated = $wpdb->query($wpdb->prepare("UPDATE {$wpdb->actionscheduler_actions} SET " . $sql, $values));

        if ($updated === false) {
            throw new SchedulerException('Failed to update the Action Scheduler action: ' . $wpdb->last_error);
        }

        return $updated > 0;
    }

    /**
     * @return array{string, string} in UTC and in the time zone of the site
     */
    private function dates(int $timestamp): array
    {
        return [gmdate('Y-m-d H:i:s', $timestamp), (string) wp_date('Y-m-d H:i:s', $timestamp)];
    }
}
