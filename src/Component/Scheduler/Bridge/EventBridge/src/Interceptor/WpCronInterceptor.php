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
use WPPack\Component\Scheduler\Bridge\EventBridge\BulkRemoval;
use WPPack\Component\Scheduler\Bridge\EventBridge\CronArrayHelper;
use WPPack\Component\Scheduler\Bridge\EventBridge\EventBridgeScheduleFactory;
use WPPack\Component\Scheduler\Bridge\EventBridge\ScheduleIdGenerator;
use WPPack\Component\Scheduler\Bridge\EventBridge\SqsPayloadFactory;
use WPPack\Component\Scheduler\Bridge\EventBridge\Synchronization\ScheduleDefinitionFactory;
use WPPack\Component\Scheduler\Scheduler\SchedulerInterface;

/**
 * Intercepts WP-Cron API via pre_* filters and delegates to EventBridge Scheduler.
 *
 * Same approach as Cavalcade (humanmade/Cavalcade): hook into pre_schedule_event etc.
 * to replace the execution backend while keeping the WP-Cron API surface intact.
 *
 * Write: pre_* filters → EventBridge + local wp_options.cron (dual-write)
 * Read:  wp_options.cron directly (fast, admin tool compatible)
 * Exec:  pre_get_ready_cron_jobs → [] (disable local execution, EventBridge is sole executor)
 *
 * @phpstan-import-type Event from CronArrayHelper
 * @phpstan-import-type Events from CronArrayHelper
 */
final class WpCronInterceptor
{
    private readonly ScheduleIdGenerator $idGenerator;
    private readonly ScheduleDefinitionFactory $definitions;

    public function __construct(
        private readonly SchedulerInterface $scheduler,
        EventBridgeScheduleFactory $scheduleFactory,
        SqsPayloadFactory $payloadFactory,
        private readonly ?LoggerInterface $logger = null,
    ) {
        $this->idGenerator = new ScheduleIdGenerator();
        $this->definitions = new ScheduleDefinitionFactory($scheduleFactory, $payloadFactory);
    }

    public function register(): void
    {
        if (!\defined('DISABLE_WP_CRON')) {
            \define('DISABLE_WP_CRON', true); // @codeCoverageIgnore
        }

        add_filter('pre_schedule_event', [$this, 'onPreScheduleEvent'], 10, 3);
        add_filter('pre_reschedule_event', [$this, 'onPreRescheduleEvent'], 10, 3);
        add_filter('pre_unschedule_event', [$this, 'onPreUnscheduleEvent'], 10, 4);
        add_filter('pre_clear_scheduled_hook', [$this, 'onPreClearScheduledHook'], 10, 3);
        add_filter('pre_unschedule_hook', [$this, 'onPreUnscheduleHook'], 10, 2);
        add_filter('pre_get_scheduled_event', [$this, 'onPreGetScheduledEvent'], 10, 4);
        add_filter('pre_get_ready_cron_jobs', [$this, 'onPreGetReadyCronJobs'], 10, 1);
    }

    public function unregister(): void
    {
        remove_filter('pre_schedule_event', [$this, 'onPreScheduleEvent'], 10);
        remove_filter('pre_reschedule_event', [$this, 'onPreRescheduleEvent'], 10);
        remove_filter('pre_unschedule_event', [$this, 'onPreUnscheduleEvent'], 10);
        remove_filter('pre_clear_scheduled_hook', [$this, 'onPreClearScheduledHook'], 10);
        remove_filter('pre_unschedule_hook', [$this, 'onPreUnscheduleHook'], 10);
        remove_filter('pre_get_scheduled_event', [$this, 'onPreGetScheduledEvent'], 10);
        remove_filter('pre_get_ready_cron_jobs', [$this, 'onPreGetReadyCronJobs'], 10);
    }

    /**
     * Intercept wp_schedule_event() / wp_schedule_single_event().
     *
     * Creates an EventBridge schedule and writes to local cron array for admin visibility.
     *
     * @param null|bool|\WP_Error $pre     Short-circuit value from prior filters
     * @param \stdClass           $event   WP-Cron event object {hook, args, timestamp, schedule, interval?}
     * @param bool                $wpError Whether to return a WP_Error on failure
     */
    public function onPreScheduleEvent(null|bool|\WP_Error $pre, \stdClass $event, bool $wpError = false): null|bool|\WP_Error
    {
        if ($pre !== null) {
            return $pre;
        }

        // WordPress takes anything, but cannot run a hook with it
        if (!\is_array($event->args)) {
            return $pre;
        }

        // WordPress leaves both to a filter that replaces it
        if (($event->schedule ?? false) === false && $this->isScheduled($event)) {
            return $wpError ? new \WP_Error('duplicate_event', __('A duplicate event already exists.')) : false;
        }

        $event = apply_filters('schedule_event', $event);
        if (!$event instanceof \stdClass) {
            return $wpError ? new \WP_Error('schedule_event_false', __('A plugin disallowed this event.')) : false;
        }

        $hook = $event->hook;
        /** @var array<mixed> $args */
        $args = $event->args;
        $timestamp = (int) $event->timestamp;
        /** @var string|false $schedule */
        $schedule = $event->schedule ?? false;
        $interval = (int) ($event->interval ?? 0);

        // DB first — always persist
        if (!CronArrayHelper::addEntry($timestamp, $hook, $args, $schedule, $interval)) {
            return $wpError ? new \WP_Error('could_not_set', __('The cron event list could not be saved.')) : false;
        }

        // EventBridge — best-effort
        try {
            $definition = $this->definitions->forWpCronEvent($hook, $args, $schedule, $timestamp, $interval);
            $this->scheduler->createScheduleRaw($definition->id, $definition->expression, $definition->payload, $definition->autoDelete, $definition->startDate);
        } catch (\Throwable $e) {
            $this->logFailure('Failed to create EventBridge schedule for WP-Cron event "{hook}": {error}', $hook, $e);
        }

        return true;
    }

    /**
     * Whether the same single event is there within ten minutes: WordPress
     * does not schedule it again then.
     */
    private function isScheduled(\stdClass $event): bool
    {
        $margin = 10 * MINUTE_IN_SECONDS;
        $now = time();
        $from = $event->timestamp < $now + $margin ? 0 : $event->timestamp - $margin;
        $to = max((int) $event->timestamp, $now) + $margin;
        $key = CronArrayHelper::key($event->args);

        foreach ($this->pending($event->hook, $key) as $timestamp => $pending) {
            if ($timestamp >= $from && $timestamp <= $to) {
                return true;
            }
        }

        return false;
    }

    /**
     * Intercept wp_get_scheduled_event() and wp_next_scheduled().
     *
     * A one-time event that has failed stays in the list for SQS to retry.
     * WordPress would have taken it off: it must not keep a plugin from
     * scheduling the event again.
     *
     * @param mixed $args      Hook arguments
     * @param mixed $timestamp null for the next event
     */
    public function onPreGetScheduledEvent(mixed $pre, string $hook, mixed $args, mixed $timestamp): mixed
    {
        if ($pre !== null || $timestamp || !\is_array($args)) {
            return $pre;
        }

        foreach ($this->pending($hook, CronArrayHelper::key($args)) as $next => $event) {
            $found = ['hook' => $hook, 'timestamp' => $next, 'schedule' => $event['schedule'], 'args' => $args];

            return (object) (isset($event['interval']) ? $found + ['interval' => $event['interval']] : $found);
        }

        return false;
    }

    /**
     * The events with their times, without those that have failed.
     *
     * @return iterable<int, Event>
     */
    private function pending(string $hook, string $key): iterable
    {
        /** @var Events $crons */
        $crons = _get_cron_array();

        foreach ($crons as $timestamp => $hooks) {
            $event = $hooks[$hook][$key] ?? null;
            if ($event !== null && !isset($event['failed'])) {
                yield $timestamp => $event;
            }
        }
    }

    /**
     * Intercept wp_reschedule_event().
     *
     * For recurring events, EventBridge rate() handles repetition automatically.
     * Only updates the local cron array, with the next time as WordPress
     * calculates it.
     *
     * @param null|bool|\WP_Error $pre     Short-circuit value
     * @param \stdClass           $event   WP-Cron event object {hook, args, timestamp, schedule, interval}
     * @param bool                $wpError Whether to return a WP_Error on failure
     */
    public function onPreRescheduleEvent(null|bool|\WP_Error $pre, \stdClass $event, bool $wpError = false): null|bool|\WP_Error
    {
        if ($pre !== null || !\is_array($event->args)) {
            return $pre;
        }

        $interval = (int) ($event->interval ?? 0);
        if ($interval <= 0) {
            return $wpError ? new \WP_Error('invalid_schedule', __('Event schedule does not exist.')) : false;
        }

        $now = time();
        $timestamp = $event->timestamp >= $now ? $now + $interval : $now + $interval - ($now - $event->timestamp) % $interval;

        return CronArrayHelper::addEntry($timestamp, $event->hook, $event->args, $event->schedule ?? false, $interval);
    }

    /**
     * Intercept wp_unschedule_event().
     *
     * Deletes the EventBridge schedule and removes from local cron array.
     *
     * @param null|bool|\WP_Error $pre       Short-circuit value
     * @param int                 $timestamp Event timestamp
     * @param string              $hook      Hook name
     * @param mixed               $args      Hook arguments
     */
    public function onPreUnscheduleEvent(null|bool|\WP_Error $pre, int $timestamp, string $hook, mixed $args): null|bool|\WP_Error
    {
        if ($pre !== null || !\is_array($args)) {
            return $pre;
        }

        $key = CronArrayHelper::key($args);
        $schedule = false;
        $remains = false;

        // DB first — always persist
        $isSaved = CronArrayHelper::update(static function (array $crons) use ($timestamp, $hook, $key, &$schedule, &$remains): array {
            $schedule = $crons[$timestamp][$hook][$key]['schedule'] ?? false;
            $crons = CronArrayHelper::without($crons, $timestamp, $hook, $key);
            // `wp cron event run` first adds the next run, then removes this one
            $remains = $schedule !== false && CronArrayHelper::findRecurring($crons, $hook, $key) !== null;

            return $crons;
        });

        if (!$remains) {
            $this->deleteSchedule($hook, $args, $schedule, $timestamp);
        }

        return $isSaved;
    }

    /**
     * Intercept wp_clear_scheduled_hook().
     *
     * Removes all schedules matching hook+args from EventBridge and local cron array.
     *
     * @param null|int     $pre  Short-circuit value
     * @param string   $hook Hook name
     * @param mixed    $args Hook arguments
     *
     * @return int|null Number of unscheduled events
     */
    public function onPreClearScheduledHook(null|int $pre, string $hook, mixed $args): ?int
    {
        return $pre ?? (\is_array($args) ? $this->clear($hook, CronArrayHelper::key($args)) : null);
    }

    /**
     * Intercept wp_unschedule_hook().
     *
     * Removes ALL schedules for a hook (regardless of args) from EventBridge and local cron.
     *
     * @param null|int $pre  Short-circuit value
     * @param string   $hook Hook name
     *
     * @return int Number of unscheduled events
     */
    public function onPreUnscheduleHook(null|int $pre, string $hook): int
    {
        return $pre ?? $this->clear($hook, null);
    }

    /**
     * @param string|null $key null for all events of the hook
     */
    private function clear(string $hook, ?string $key): int
    {
        /** @var list<array{mixed, string|false, int}> $removed */
        $removed = [];

        CronArrayHelper::update(static function (array $crons) use ($hook, $key, &$removed): array {
            $removed = [];
            foreach ($crons as $timestamp => $hooks) {
                foreach ($hooks[$hook] ?? [] as $eventKey => $event) {
                    if ($key === null || $key === (string) $eventKey) {
                        $removed[] = [$event['args'], $event['schedule'], (int) $timestamp];
                        $crons = CronArrayHelper::without($crons, (int) $timestamp, $hook, (string) $eventKey);
                    }
                }
            }

            return $crons;
        });

        $ids = [];
        foreach ($removed as [$args, $schedule, $timestamp]) {
            // Of another kind they have no schedule
            if (\is_array($args)) {
                $ids[] = $this->idGenerator->forWpCronEvent($hook, $args, $schedule, $timestamp);
            }
        }
        foreach ((new BulkRemoval($this->scheduler))->remove(array_values(array_unique($ids))) as $e) {
            $this->logFailure('Failed to delete EventBridge schedule for WP-Cron event "{hook}": {error}', $hook, $e);
        }

        return \count($removed);
    }

    /**
     * @param array<mixed> $args
     */
    private function deleteSchedule(string $hook, array $args, string|false $schedule, int $timestamp): void
    {
        try {
            $this->scheduler->unschedule($this->idGenerator->forWpCronEvent($hook, $args, $schedule, $timestamp));
        } catch (\Throwable $e) {
            $this->logFailure('Failed to delete EventBridge schedule for WP-Cron event "{hook}": {error}', $hook, $e);
        }
    }

    private function logFailure(string $message, string $hook, \Throwable $e): void
    {
        $this->logger?->error($message, ['hook' => $hook, 'error' => $e->getMessage(), 'exception' => $e]);
    }

    /**
     * Prevent local cron execution — EventBridge is the sole executor.
     *
     * @return array<empty> Empty array
     */
    public function onPreGetReadyCronJobs(mixed $pre): array
    {
        return [];
    }

}
