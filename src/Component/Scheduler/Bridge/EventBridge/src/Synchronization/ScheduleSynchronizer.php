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

namespace WPPack\Component\Scheduler\Bridge\EventBridge\Synchronization;

use Psr\Log\LoggerInterface;
use WPPack\Component\Scheduler\Bridge\EventBridge\Collector\ActionSchedulerCollector;
use WPPack\Component\Scheduler\Bridge\EventBridge\Collector\WpCronCollector;
use WPPack\Component\Scheduler\Bridge\EventBridge\CronArrayHelper;
use WPPack\Component\Scheduler\Bridge\EventBridge\EventBridgeScheduleFactory;
use WPPack\Component\Scheduler\Bridge\EventBridge\EventBridgeScheduler;
use WPPack\Component\Scheduler\Bridge\EventBridge\ScheduleIdGenerator;
use WPPack\Component\Scheduler\Bridge\EventBridge\SqsPayloadFactory;
use WPPack\Component\Scheduler\Exception\InvalidArgumentException;

/**
 * Makes the schedules in EventBridge those that the events of the current
 * site need: creates what is missing, updates what differs and deletes what
 * has no event any more. What is right is left alone, so it can run any number
 * of times.
 *
 * Only schedules of the interceptors that send to the queue of the scheduler
 * are looked at, not those of messages scheduled by your own code.
 */
final class ScheduleSynchronizer
{
    /** Seconds; SQS keeps no message for longer than 14 days */
    private const KEEP_FAILURES = 14 * 86400;

    private readonly ScheduleDefinitionFactory $definitions;

    /**
     * @param bool $wpCron          whether EventBridge runs the events of WP-Cron. If not, their schedules are left over.
     * @param bool $actionScheduler the same for the actions of Action Scheduler
     */
    public function __construct(
        private readonly EventBridgeScheduler $scheduler,
        EventBridgeScheduleFactory $scheduleFactory,
        SqsPayloadFactory $payloadFactory,
        private readonly ?LoggerInterface $logger = null,
        private readonly bool $wpCron = true,
        private readonly bool $actionScheduler = true,
    ) {
        $this->definitions = new ScheduleDefinitionFactory($scheduleFactory, $payloadFactory);
    }

    public function synchronize(): SynchronizationResult
    {
        $counts = ['created' => 0, 'updated' => 0, 'deleted' => 0, 'unchanged' => 0, 'failed' => 0];
        $leftovers = [];

        self::readFromWriter();
        if ($this->wpCron) {
            self::forgetOldFailures();
        }

        foreach ($this->entries(compare: true) as $entry) {
            if ($entry->status === ScheduleStatus::Leftover) {
                $leftovers[] = $entry->id;

                continue;
            }

            $change = match ($entry->status) {
                ScheduleStatus::Missing => 'created',
                ScheduleStatus::Outdated => 'updated',
                default => 'unchanged',
            };

            try {
                if ($change !== 'unchanged' && $entry->definition !== null) {
                    $this->scheduler->createScheduleRaw(
                        $entry->id,
                        $entry->definition->expression,
                        $entry->definition->payload,
                        $entry->definition->autoDelete,
                        $entry->definition->startDate,
                    );
                }
                ++$counts[$change];
            } catch (\Throwable $e) {
                ++$counts['failed'];
                $this->logFailure($entry->id, $entry->hook, $e);
            }
        }

        // The changes above take time: an event may have been scheduled again
        $leftovers = $leftovers === [] ? [] : array_values(array_diff($leftovers, $this->neededIds()));
        $errors = $this->scheduler->unscheduleAll($leftovers);
        $counts['deleted'] = \count($leftovers) - \count($errors);
        $counts['failed'] += \count($errors);
        foreach ($errors as $id => $e) {
            $this->logFailure((string) $id, '', $e);
        }

        return new SynchronizationResult(...$counts);
    }

    /**
     * @param bool $compare whether to read each schedule, which takes a request for each. Without it,
     *                      "outdated" is only told of a schedule that is disabled.
     *
     * @return list<ScheduleEntry>
     */
    public function entries(bool $compare = false): array
    {
        // Before the events: the schedule of an event added in between is then
        // not taken for a leftover
        $schedules = $this->scheduler->all();
        $entries = [];

        foreach (ScheduleSource::cases() as $source) {
            $events = $this->eventsOf($source);
            if ($events === null) {
                continue;
            }

            $entries = [...$entries, ...$events['others']];
            $known = array_fill_keys(array_map(static fn(ScheduleEntry $entry): string => $entry->id, $events['others']), true);

            $definitions = $events['definitions'];
            $current = $compare ? $this->scheduler->find(array_keys(array_intersect_key($definitions, $schedules))) : [];
            foreach ($definitions as $id => $candidates) {
                $id = (string) $id;
                $status = match (true) {
                    !isset($schedules[$id]) || ($compare && !isset($current[$id])) => ScheduleStatus::Missing,
                    !$schedules[$id] => ScheduleStatus::Outdated,
                    !$compare => ScheduleStatus::Registered,
                    default => array_filter($candidates, fn(ScheduleDefinition $candidate): bool => $this->scheduler->matches($current[$id], $candidate)) !== []
                        ? ScheduleStatus::Registered
                        : ScheduleStatus::Outdated,
                };
                $entries[] = new ScheduleEntry($source, $status, $id, $candidates[0], $candidates[0]->hook);
            }

            foreach (array_keys(array_diff_key($schedules, $definitions, $known)) as $id) {
                if (ScheduleIdGenerator::sourceOf((string) $id) === $source && !\in_array(self::actionIdOf((string) $id), $events['unreadable'], true)) {
                    $entries[] = new ScheduleEntry($source, ScheduleStatus::Leftover, (string) $id);
                }
            }
        }

        return $entries;
    }

    /**
     * @return list<string>
     */
    private function neededIds(): array
    {
        $ids = [];
        foreach (ScheduleSource::cases() as $source) {
            $events = $this->eventsOf($source);
            array_push($ids, ...array_map('strval', array_keys($events['definitions'] ?? [])));
        }

        return $ids;
    }

    private static function actionIdOf(string $scheduleId): ?int
    {
        return preg_match('/^as_[0-9a-f]{16}_(\d+)$/', $scheduleId, $m) === 1 ? (int) $m[1] : null;
    }

    /**
     * A replica that is behind may not have an event whose schedule is there.
     */
    private static function readFromWriter(): void
    {
        global $wpdb;

        // WPPackWpdb, and HyperDB and its relatives
        foreach (['stickToWriter', 'send_reads_to_masters'] as $method) {
            if (method_exists($wpdb, $method)) {
                $wpdb->{$method}();
            }
        }
    }

    /**
     * WordPress would not have kept them at all.
     */
    private static function forgetOldFailures(): void
    {
        $limit = time() - self::KEEP_FAILURES;
        CronArrayHelper::update(static function (array $crons) use ($limit): array {
            foreach ($crons as $timestamp => $hooks) {
                foreach ($hooks as $hook => $events) {
                    foreach ($events as $key => $event) {
                        if (($event['failed'] ?? $limit) < $limit) {
                            $crons = CronArrayHelper::without($crons, (int) $timestamp, $hook, (string) $key);
                        }
                    }
                }
            }

            return $crons;
        });
    }

    private function logFailure(string $id, string $hook, \Throwable $e): void
    {
        $this->logger?->error('Failed to synchronize EventBridge schedule "{id}" of "{hook}": {error}', [
            'id' => $id,
            'hook' => $hook,
            'error' => $e->getMessage(),
            'exception' => $e,
        ]);
    }

    /**
     * Recurring events of a hook with the same arguments share a schedule, so
     * an ID can have several definitions.
     *
     * @return array{definitions: array<string, non-empty-list<ScheduleDefinition>>, others: list<ScheduleEntry>, unreadable: list<int>}|null null when the events cannot be read; unreadable
     *                                                                                                                 are the IDs of actions
     */
    private function eventsOf(ScheduleSource $source): ?array
    {
        $definitions = $others = [];

        if ($source === ScheduleSource::WpCron) {
            foreach ($this->wpCron ? (new WpCronCollector())->collect() : [] as $event) {
                try {
                    if (!\is_array($event['args'])) {
                        throw new InvalidArgumentException('The arguments are not an array.');
                    }
                    $definition = $this->definitions->forWpCronEvent($event['hook'], $event['args'], $event['schedule'], $event['timestamp'], $event['interval']);
                } catch (\JsonException|InvalidArgumentException $e) {
                    // It must not keep back the other events
                    $id = 'wpcron_' . md5($event['hook'] . serialize($event['args']) . $event['timestamp']);
                    $others[] = new ScheduleEntry($source, ScheduleStatus::Unsupported, $id, hook: $event['hook'], error: $e->getMessage());

                    continue;
                }

                if ($event['failed']) {
                    $others[] = new ScheduleEntry($source, ScheduleStatus::Failed, $definition->id, $definition, $event['hook']);
                } else {
                    $definitions[$definition->id][] = $definition;
                }
            }

            return ['definitions' => $definitions, 'others' => $others, 'unreadable' => []];
        }

        if ($this->actionScheduler && !class_exists(\ActionScheduler::class)) {
            // Its actions wait in the database for the plugin to be active again
            return null;
        }

        $unreadable = [];
        foreach ($this->actionScheduler ? (new ActionSchedulerCollector())->collect($unreadable) : [] as $action) {
            try {
                $definition = $this->definitions->forAction($action);
                $definitions[$definition->id][] = $definition;
            } catch (InvalidArgumentException $e) {
                $id = (new ScheduleIdGenerator())->forActionScheduler($action['hook'], $action['args'], $action['actionId']);
                $others[] = new ScheduleEntry($source, ScheduleStatus::Unsupported, $id, hook: $action['hook'], error: $e->getMessage());
            }
        }

        return ['definitions' => $definitions, 'others' => $others, 'unreadable' => $unreadable];
    }
}
