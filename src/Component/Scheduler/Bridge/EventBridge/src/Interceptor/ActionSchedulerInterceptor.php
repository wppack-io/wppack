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

namespace WPPack\Component\Scheduler\Bridge\EventBridge\Interceptor;

use Psr\Log\LoggerInterface;
use WPPack\Component\Scheduler\Bridge\EventBridge\ActionSchedulerRuns;
use WPPack\Component\Scheduler\Bridge\EventBridge\BulkRemoval;
use WPPack\Component\Scheduler\Bridge\EventBridge\Collector\ActionSchedulerCollector;
use WPPack\Component\Scheduler\Bridge\EventBridge\EventBridgeScheduleFactory;
use WPPack\Component\Scheduler\Bridge\EventBridge\ScheduleIdGenerator;
use WPPack\Component\Scheduler\Bridge\EventBridge\SqsPayloadFactory;
use WPPack\Component\Scheduler\Bridge\EventBridge\Synchronization\ScheduleDefinitionFactory;
use WPPack\Component\Scheduler\Scheduler\SchedulerInterface;

/**
 * Intercepts Action Scheduler via post-store hooks and delegates to EventBridge Scheduler.
 *
 * AS has no pre_* filters like WP-Cron. Instead, we hook into action_scheduler_stored_action
 * (post-store) to create EventBridge schedules after AS saves actions to DB. The AS local
 * store is kept intact for admin UI compatibility.
 *
 * Store:  action_scheduler_stored_action → EventBridge schedule creation
 * Cancel: action_scheduler_canceled_action, action_scheduler_bulk_cancel_actions → EventBridge schedule deletion
 * Run by hand (admin, WP-CLI): action_scheduler_begin_execute → EventBridge schedule deletion
 * Left behind: action_scheduler_before_process_queue → EventBridge schedule creation, for pending actions that did not run
 * Exec:   Queue runner disabled via action_scheduler_queue_runner_concurrent_batches → 0
 */
final class ActionSchedulerInterceptor
{
    /** Actions left behind that get a new schedule at a time */
    private const RECOVERY_BATCH = 25;

    /** The longest a Lambda function can run, in seconds */
    private const MAX_RUN_TIME = 900;

    private readonly ScheduleIdGenerator $idGenerator;
    private readonly ActionSchedulerRuns $runs;
    private readonly ActionSchedulerCollector $collector;
    private readonly ScheduleDefinitionFactory $definitions;

    public function __construct(
        private readonly SchedulerInterface $scheduler,
        EventBridgeScheduleFactory $scheduleFactory,
        SqsPayloadFactory $payloadFactory,
        private readonly ?LoggerInterface $logger = null,
    ) {
        $this->idGenerator = new ScheduleIdGenerator();
        $this->runs = new ActionSchedulerRuns();
        $this->collector = new ActionSchedulerCollector();
        $this->definitions = new ScheduleDefinitionFactory($scheduleFactory, $payloadFactory);
    }

    public function register(): void
    {
        add_action('action_scheduler_stored_action', [$this, 'onStoredAction'], 10, 1);
        add_action('action_scheduler_canceled_action', [$this, 'onCanceledAction'], 10, 1);
        add_action('action_scheduler_bulk_cancel_actions', [$this, 'onBulkCanceledActions'], 10, 1);
        add_action('action_scheduler_begin_execute', [$this, 'onBeginExecute'], 10, 1);
        add_action('action_scheduler_before_process_queue', [$this, 'onProcessQueue'], 10, 0);
        add_filter('action_scheduler_queue_runner_concurrent_batches', [$this, 'onConcurrentBatches'], 10, 1);
        add_filter('action_scheduler_failure_period', [$this, 'onFailurePeriod'], 10, 1);
    }

    public function unregister(): void
    {
        remove_action('action_scheduler_stored_action', [$this, 'onStoredAction'], 10);
        remove_action('action_scheduler_canceled_action', [$this, 'onCanceledAction'], 10);
        remove_action('action_scheduler_bulk_cancel_actions', [$this, 'onBulkCanceledActions'], 10);
        remove_action('action_scheduler_begin_execute', [$this, 'onBeginExecute'], 10);
        remove_action('action_scheduler_before_process_queue', [$this, 'onProcessQueue'], 10);
        remove_filter('action_scheduler_queue_runner_concurrent_batches', [$this, 'onConcurrentBatches'], 10);
        remove_filter('action_scheduler_failure_period', [$this, 'onFailurePeriod'], 10);
    }

    /**
     * Called after Action Scheduler stores an action in its data store.
     *
     * Fetches the action details, determines the schedule type, and creates
     * a corresponding EventBridge schedule.
     */
    public function onStoredAction(int $actionId): void
    {
        if (!class_exists(\ActionScheduler::class)) {
            return;
        }

        $this->createSchedule($actionId); // @codeCoverageIgnore
    }

    /**
     * Called when the queue of Action Scheduler would run, by default every
     * minute. Its runner is off, so a pending action whose schedule could not
     * be created, or whose message was lost, would stay behind: it gets a new
     * schedule.
     */
    public function onProcessQueue(): void
    {
        if (!class_exists(\ActionScheduler::class)) {
            return;
        }

        // @codeCoverageIgnoreStart
        if (!$this->runs->isSupported()) {
            return;
        }

        foreach ($this->runs->overdue(self::RECOVERY_BATCH) as $actionId) {
            $created = $this->createSchedule($actionId);
            $schedule = \ActionScheduler::store()->fetch_action((string) $actionId)->get_schedule();
            // Also after a failure, or the same actions would fill every batch
            $this->runs->rescheduled(
                $actionId,
                $created && $schedule->is_recurring() ? $schedule->get_next(new \DateTime())?->getTimestamp() : null,
            );
        }
        // @codeCoverageIgnoreEnd
    }

    /**
     * @codeCoverageIgnore — requires Action Scheduler
     */
    private function createSchedule(int $actionId): bool
    {
        $action = $this->collector->find($actionId);
        if ($action === null) {
            return false;
        }

        // Action Scheduler has stored the action: an exception would tell its
        // caller that it has not
        try {
            $definition = $this->definitions->forAction($action);
            $this->scheduler->createScheduleRaw($definition->id, $definition->expression, $definition->payload, $definition->autoDelete, $definition->startDate);

            return true;
        } catch (\Throwable $e) {
            $this->logger?->error('Failed to create EventBridge schedule for Action Scheduler action #{actionId} "{hook}": {error}', [
                'actionId' => $actionId,
                'hook' => $action['hook'],
                'error' => $e->getMessage(),
                'exception' => $e,
            ]);

            return false;
        }
    }

    /**
     * Called when Action Scheduler cancels an action.
     */
    public function onCanceledAction(int $actionId): void
    {
        $this->deleteSchedule($actionId);
    }

    /**
     * Called when Action Scheduler cancels all actions of a hook or a group:
     * its database store does not report them one by one.
     *
     * @param array<int|string> $actionIds
     */
    public function onBulkCanceledActions(array $actionIds): void
    {
        $this->deleteSchedules(array_values(array_map('intval', $actionIds)));
    }

    /**
     * Called when Action Scheduler runs an action itself: "Run" in the admin
     * or WP-CLI. The action ends with this run, and a recurring one is stored
     * again as a new action with a schedule of its own.
     */
    public function onBeginExecute(int $actionId): void
    {
        $this->deleteSchedule($actionId);
    }

    /**
     * Disable AS queue runner by returning 0 concurrent batches.
     *
     * AS's get_allowed_concurrent_batches() returns 0, causing run() to return immediately.
     */
    public function onConcurrentBatches(mixed $batches): int
    {
        return 0;
    }

    /**
     * Action Scheduler takes an action in progress for this long as failed,
     * after 5 minutes by default. A Lambda function can run longer.
     */
    public function onFailurePeriod(mixed $seconds): int
    {
        $seconds = is_numeric($seconds) ? (int) $seconds : 0;

        // Negative turns it off
        return $seconds < 0 ? $seconds : max($seconds, self::MAX_RUN_TIME);
    }

    private function deleteSchedule(int $actionId): void
    {
        $this->deleteSchedules([$actionId]);
    }

    /**
     * The actions must still be in the store: a schedule ID is made of the
     * details of its action.
     *
     * @param list<int> $actionIds
     */
    private function deleteSchedules(array $actionIds): void
    {
        if (!class_exists(\ActionScheduler::class)) {
            return;
        }

        // @codeCoverageIgnoreStart
        $scheduleIds = [];
        foreach ($actionIds as $actionId) {
            $action = \ActionScheduler::store()->fetch_action((string) $actionId);
            if ($action instanceof \ActionScheduler_Action) {
                $scheduleIds[$actionId] = $this->idGenerator->forActionScheduler($action->get_hook(), $action->get_args(), $actionId);
            }
        }

        foreach ((new BulkRemoval($this->scheduler))->remove(array_values($scheduleIds)) as $scheduleId => $e) {
            $this->logger?->error('Failed to delete EventBridge schedule for Action Scheduler action #{actionId}: {error}', [
                'actionId' => array_search($scheduleId, $scheduleIds, true),
                'error' => $e->getMessage(),
                'exception' => $e,
            ]);
        }
        // @codeCoverageIgnoreEnd
    }
}
