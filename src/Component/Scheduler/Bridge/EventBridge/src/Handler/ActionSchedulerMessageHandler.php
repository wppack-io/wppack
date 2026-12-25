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
use WPPack\Component\Scheduler\Bridge\EventBridge\ActionSchedulerRuns;
use WPPack\Component\Scheduler\Bridge\EventBridge\ScheduleIdGenerator;
use WPPack\Component\Scheduler\Exception\SchedulerException;
use WPPack\Component\Scheduler\Message\ActionSchedulerMessage;
use WPPack\Component\Scheduler\Scheduler\SchedulerInterface;

/**
 * Handles Action Scheduler messages dispatched via EventBridge → SQS → Lambda.
 *
 * SQS can deliver a message more than once, so an action is claimed before it
 * runs. A one-time action is in progress while it runs and complete or failed
 * after; a failed one is run again when SQS retries its message. A recurring
 * action stays pending, because its EventBridge schedule goes on: each of its
 * planned times is run once.
 *
 * The schedule of an action that has ended (cancelled, run or deleted) is
 * removed if it is still there, given the scheduler.
 */
#[AsMessageHandler]
final class ActionSchedulerMessageHandler
{
    private const CONTEXT = 'EventBridge';

    private readonly ActionSchedulerRuns $runs;

    /**
     * @param int $claimTimeout Seconds after which an action still in progress is taken for
     *                          crashed and run again. No less than the timeout of the Lambda
     *                          function; the default is the longest that Lambda allows.
     */
    public function __construct(
        private readonly ?LoggerInterface $logger = null,
        private readonly ?SchedulerInterface $scheduler = null,
        private readonly int $claimTimeout = 900,
    ) {
        $this->runs = new ActionSchedulerRuns();
    }

    public function __invoke(ActionSchedulerMessage $message): void
    {
        if (!class_exists(\ActionScheduler::class)) {
            // The action waits in the database for the plugin to be active again
            $this->logger?->warning('Action Scheduler is not active: action #{actionId} does not run.', ['actionId' => $message->actionId]);

            return;
        }

        // @codeCoverageIgnoreStart
        if ($this->hasEnded($message->actionId)) {
            $this->deleteSchedule($message);

            return;
        }

        $action = \ActionScheduler::store()->fetch_action((string) $message->actionId);
        if ($action instanceof \ActionScheduler_NullAction) {
            // It is there, but could not be read: SQS is to deliver the message again
            throw new SchedulerException(\sprintf('Action Scheduler action #%d could not be read.', $message->actionId));
        }
        $schedule = $action->get_schedule();

        if ($schedule->is_recurring()) {
            $this->runRecurring($message, $action, $schedule);
        } else {
            $this->runSingle($message, $action);
        }
        // @codeCoverageIgnoreEnd
    }

    /**
     * The hook and the arguments are those in the database: a message can only
     * tell which action is due, not what it does.
     *
     * @codeCoverageIgnore — requires Action Scheduler
     */
    private function execute(\ActionScheduler_Action $action): void
    {
        do_action_ref_array($action->get_hook(), array_values($action->get_args()));
    }

    /**
     * @codeCoverageIgnore — requires Action Scheduler
     */
    private function runSingle(ActionSchedulerMessage $message, \ActionScheduler_Action $action): void
    {
        $id = $message->actionId;
        $store = \ActionScheduler::store();

        if (!$this->runs->isSupported()) {
            $store->log_execution((string) $id);
        } elseif (!$this->runs->claimSingle($id, $this->claimTimeout)) {
            if ($this->hasEnded($id)) {
                return;
            }

            // The other run may still crash: SQS is to deliver this message again
            throw new SchedulerException(\sprintf('Action Scheduler action #%d is already in progress.', $id));
        }

        try {
            $this->execute($action);
        } catch (\Throwable $e) {
            $this->recordFailure($id, $e, static fn() => $store->mark_failure((string) $id));

            throw $e;
        }

        try {
            $store->mark_complete((string) $id);
        } catch (\Exception $e) {
            $this->logger?->warning('Failed to mark Action Scheduler action {actionId} as complete: {error}', [
                'actionId' => $id,
                'error' => $e->getMessage(),
                'hook' => $message->hook,
            ]);
        }
    }

    /**
     * Once complete, the action could not be cancelled, and
     * as_has_scheduled_action() would have plugins schedule it again.
     *
     * @codeCoverageIgnore — requires Action Scheduler
     */
    private function runRecurring(ActionSchedulerMessage $message, \ActionScheduler_Action $action, \ActionScheduler_Schedule $schedule): void
    {
        $id = $message->actionId;
        // Not a time in the messages of schedules made before it was added
        $time = strtotime($message->scheduledTime);
        $time = $time !== false ? $time : null;
        $nextRun = $schedule instanceof \ActionScheduler_Abstract_Schedule ? $schedule->get_next(new \DateTime())?->getTimestamp() : null;
        $supported = $this->runs->isSupported();

        if ($supported && !$this->runs->claimRecurring($id, $time, $nextRun)) {
            return;
        }

        try {
            $this->execute($action);
        } catch (\Throwable $e) {
            $this->recordFailure($id, $e, function () use ($supported, $id, $time): void {
                if ($supported && $time !== null) {
                    $this->runs->releaseRecurring($id, $time);
                }
            });

            throw $e;
        }
    }

    /**
     * @codeCoverageIgnore — requires Action Scheduler
     *
     * @param \Closure(): void $update
     */
    private function recordFailure(int $actionId, \Throwable $error, \Closure $update): void
    {
        try {
            $update();
            // The log of Action Scheduler takes an \Exception
            $exception = $error instanceof \Exception ? $error : new \Exception($error->getMessage(), 0, $error);
            do_action('action_scheduler_failed_execution', $actionId, $exception, self::CONTEXT);
        } catch (\Throwable $e) {
            // The error of the action itself is the one to report
            $this->logger?->error('Failed to record the failure of Action Scheduler action #{actionId}: {error}', [
                'actionId' => $actionId,
                'error' => $e->getMessage(),
                'exception' => $e,
            ]);
        }
    }

    /**
     * @codeCoverageIgnore — requires Action Scheduler
     */
    private function hasEnded(int $actionId): bool
    {
        global $wpdb;

        try {
            return \in_array(
                \ActionScheduler::store()->get_status((string) $actionId),
                [\ActionScheduler_Store::STATUS_COMPLETE, \ActionScheduler_Store::STATUS_CANCELED],
                true,
            );
        } catch (\InvalidArgumentException $e) {
            // Not found: deleted, unless the query failed. Then SQS is to retry.
            if ($wpdb->last_error !== '') {
                throw $e;
            }

            return true;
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
