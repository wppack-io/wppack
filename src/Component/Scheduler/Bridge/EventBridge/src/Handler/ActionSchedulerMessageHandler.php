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

namespace WPPack\Component\Scheduler\Bridge\EventBridge\Handler;

use Psr\Log\LoggerInterface;
use WPPack\Component\Messenger\Attribute\AsMessageHandler;
use WPPack\Component\Scheduler\Bridge\EventBridge\ScheduleIdGenerator;
use WPPack\Component\Scheduler\Message\ActionSchedulerMessage;
use WPPack\Component\Scheduler\Scheduler\SchedulerInterface;

/**
 * Handles Action Scheduler messages dispatched via EventBridge → SQS → Lambda.
 *
 * Executes the WordPress action and updates the AS store status to complete.
 * For recurring/cron actions, EventBridge rate()/cron() handles repetition —
 * AS does not auto-reschedule on mark_complete() (only via queue runner).
 *
 * Like the queue runner of AS, it runs only pending actions. The schedule of
 * an action that has ended (cancelled, run or deleted) is removed if it is
 * still there, given the scheduler.
 */
#[AsMessageHandler]
final class ActionSchedulerMessageHandler
{
    public function __construct(
        private readonly ?LoggerInterface $logger = null,
        private readonly ?SchedulerInterface $scheduler = null,
    ) {}

    public function __invoke(ActionSchedulerMessage $message): void
    {
        $stored = $message->actionId > 0 && class_exists(\ActionScheduler::class);

        if ($stored && !$this->isPending($message->actionId)) {
            $this->deleteSchedule($message);

            return;
        }

        do_action_ref_array($message->hook, array_values($message->args));

        if ($stored) {
            // @codeCoverageIgnoreStart
            try {
                // Its EventBridge schedule goes on. Once complete, the action
                // could not be cancelled, and as_has_scheduled_action() would
                // have plugins schedule it again.
                if (\ActionScheduler::store()->fetch_action($message->actionId)->get_schedule()->is_recurring()) {
                    return;
                }

                \ActionScheduler::store()->mark_complete($message->actionId);
            } catch (\Exception $e) {
                $this->logger?->warning('Failed to mark Action Scheduler action {actionId} as complete: {error}', [
                    'actionId' => $message->actionId,
                    'error' => $e->getMessage(),
                    'hook' => $message->hook,
                ]);
            }
            // @codeCoverageIgnoreEnd
        }
    }

    /**
     * @codeCoverageIgnore — requires Action Scheduler
     */
    private function isPending(int $actionId): bool
    {
        global $wpdb;

        try {
            return \ActionScheduler::store()->get_status($actionId) === \ActionScheduler_Store::STATUS_PENDING;
        } catch (\InvalidArgumentException $e) {
            // Not found: deleted, unless the query failed. Then SQS is to retry.
            if ($wpdb->last_error !== '') {
                throw $e;
            }

            return false;
        }
    }

    /**
     * @codeCoverageIgnore — requires Action Scheduler
     */
    private function deleteSchedule(ActionSchedulerMessage $message): void
    {
        try {
            $this->scheduler?->unschedule(
                (new ScheduleIdGenerator())->forActionScheduler($message->hook, $message->args, $message->actionId),
            );
        } catch (\Throwable $e) {
            $this->logger?->error('Failed to delete EventBridge schedule for Action Scheduler action #{actionId}: {error}', [
                'actionId' => $message->actionId,
                'error' => $e->getMessage(),
                'exception' => $e,
            ]);
        }
    }
}
