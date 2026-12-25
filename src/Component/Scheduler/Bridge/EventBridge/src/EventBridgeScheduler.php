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

use AsyncAws\Scheduler\Enum\ActionAfterCompletion;
use AsyncAws\Scheduler\Enum\ScheduleState;
use AsyncAws\Scheduler\Exception\ConflictException;
use AsyncAws\Scheduler\Exception\ResourceNotFoundException;
use AsyncAws\Scheduler\Input\CreateScheduleGroupInput;
use AsyncAws\Scheduler\Input\CreateScheduleInput;
use AsyncAws\Scheduler\Input\DeleteScheduleInput;
use AsyncAws\Scheduler\Input\GetScheduleInput;
use AsyncAws\Scheduler\Input\ListSchedulesInput;
use AsyncAws\Scheduler\Input\UpdateScheduleInput;
use AsyncAws\Scheduler\Result\GetScheduleOutput;
use AsyncAws\Scheduler\SchedulerClient;
use WPPack\Component\Scheduler\Bridge\EventBridge\Exception\EventBridgeException;
use WPPack\Component\Scheduler\Bridge\EventBridge\Synchronization\ScheduleDefinition;
use WPPack\Component\Scheduler\Message\ScheduledMessage;
use WPPack\Component\Scheduler\Scheduler\SchedulerInterface;
use WPPack\Component\Scheduler\Trigger\IntervalTrigger;
use WPPack\Component\Scheduler\Trigger\JitterTrigger;

final class EventBridgeScheduler implements SchedulerInterface
{
    /** Schedules to read at the same time */
    private const CONCURRENCY = 50;

    /**
     * @param SchedulerClient|\Closure(): SchedulerClient $schedulerClient a closure is called for the first request to AWS,
     *                                                                     which most requests of a site never make
     */
    public function __construct(
        private SchedulerClient|\Closure $schedulerClient,
        private readonly EventBridgeScheduleFactory $scheduleFactory,
        private readonly SqsPayloadFactory $payloadFactory,
        private readonly ScheduleGroupResolverInterface $groupResolver,
        private readonly string $targetArn,
        private readonly string $roleArn,
    ) {}

    public function schedule(string $scheduleId, ScheduledMessage $message): void
    {
        $expression = $this->scheduleFactory->createExpression($message->getTrigger());
        $payload = $this->payloadFactory->create($message->getMessage());
        $trigger = $message->getTrigger();
        $trigger = $trigger instanceof JitterTrigger ? $trigger->getInnerTrigger() : $trigger;
        $from = $trigger instanceof IntervalTrigger ? $trigger->getFrom() : null;

        $this->createScheduleRaw(
            $scheduleId,
            $expression['expression'],
            $payload,
            $expression['type'] === 'at',
            $from !== null ? $this->scheduleFactory->startDate($from->getTimestamp(), $trigger->getIntervalInSeconds()) : null,
        );
    }

    public function unschedule(string $scheduleId): void
    {
        $error = $this->unscheduleAll([$scheduleId])[$scheduleId] ?? null;
        if ($error !== null) {
            throw $error;
        }
    }

    public function has(string $scheduleId): bool
    {
        try {
            $this->client()->getSchedule($this->getInput($scheduleId));

            return true;
        } catch (ResourceNotFoundException) {
            return false;
        } catch (\Throwable $e) {
            throw new EventBridgeException(
                sprintf('Failed to check schedule "%s": %s', $scheduleId, $e->getMessage()),
                previous: $e,
            );
        }
    }

    /**
     * EventBridge Scheduler API does not expose the next execution time.
     * Use the local wp_options.cron for this information instead.
     */
    public function getNextRunDate(string $scheduleId): ?\DateTimeImmutable
    {
        return null;
    }

    /**
     * Create or update an EventBridge schedule (upsert).
     *
     * Used by WpCronInterceptor to create schedules from raw WP-Cron parameters.
     * Falls back to UpdateScheduleInput on ConflictException for idempotent upsert.
     * Creates the schedule group if it does not exist.
     */
    public function createScheduleRaw(
        string $scheduleId,
        string $expression,
        string $payload,
        bool $autoDelete = false,
        ?\DateTimeImmutable $startDate = null,
    ): void {
        $input = [
            'Name' => $scheduleId,
            'GroupName' => $this->groupResolver->resolve(),
            'ScheduleExpression' => $expression,
            'ScheduleExpressionTimezone' => 'UTC',
            'FlexibleTimeWindow' => ['Mode' => 'OFF'],
            'Target' => [
                'Arn' => $this->targetArn,
                'RoleArn' => $this->roleArn,
                'Input' => $payload,
            ],
        ];

        // EventBridge ignores it for a one-time schedule
        if ($startDate !== null) {
            $input['StartDate'] = $startDate;
        }

        if ($autoDelete) {
            $input['ActionAfterCompletion'] = 'DELETE';
        }

        try {
            try {
                $this->client()->createSchedule(new CreateScheduleInput($input));
            } catch (ResourceNotFoundException) {
                // The first schedule of a site: its group does not exist yet
                $this->createGroup($input['GroupName']);
                $this->client()->createSchedule(new CreateScheduleInput($input));
            }
        } catch (ConflictException) {
            try {
                $current = $this->find([$scheduleId])[$scheduleId] ?? null;
                if ($current !== null) {
                    $this->assertOwn($current);
                }
                $this->client()->updateSchedule(new UpdateScheduleInput($input));
            } catch (\Throwable $e) {
                throw new EventBridgeException(
                    sprintf('Failed to update schedule "%s": %s', $scheduleId, $e->getMessage()),
                    previous: $e,
                );
            }
        } catch (\Throwable $e) {
            throw new EventBridgeException(
                sprintf('Failed to create schedule "%s": %s', $scheduleId, $e->getMessage()),
                previous: $e,
            );
        }
    }

    /**
     * The schedules of the current site that send to the queue. Another
     * installation with a queue of its own can have schedules in the same group.
     *
     * @return array<string, bool> whether each is enabled, by ID
     */
    public function all(): array
    {
        $schedules = [];

        try {
            $result = $this->client()->listSchedules(new ListSchedulesInput([
                'GroupName' => $this->groupResolver->resolve(),
                'MaxResults' => 100,
            ]));
            foreach ($result->getSchedules() as $schedule) {
                if ($schedule->getTarget()?->getArn() === $this->targetArn) {
                    $schedules[(string) $schedule->getName()] = $schedule->getState() !== ScheduleState::DISABLED;
                }
            }
        } catch (ResourceNotFoundException) {
            // The group is created with the first schedule
        } catch (\Throwable $e) {
            throw new EventBridgeException(sprintf('Failed to list the schedules: %s', $e->getMessage()), previous: $e);
        }

        return $schedules;
    }

    /**
     * @param list<string> $scheduleIds
     *
     * @return array<string, GetScheduleOutput> by ID, without those that do not exist
     */
    public function find(array $scheduleIds): array
    {
        $schedules = [];

        foreach (array_chunk($scheduleIds, self::CONCURRENCY) as $chunk) {
            $results = [];
            // The client sends them together, and waits when a result is read
            foreach ($chunk as $scheduleId) {
                $results[$scheduleId] = $this->client()->getSchedule($this->getInput($scheduleId));
            }

            foreach ($results as $scheduleId => $result) {
                try {
                    $result->resolve();
                    $schedules[$scheduleId] = $result;
                } catch (ResourceNotFoundException) {
                    // It has run or was deleted in the meantime
                } catch (\Throwable $e) {
                    throw new EventBridgeException(sprintf('Failed to read schedule "%s": %s', $scheduleId, $e->getMessage()), previous: $e);
                }
            }
        }

        return $schedules;
    }

    /**
     * Deletes many schedules, several at the same time. One that sends to
     * another queue is left alone, and an error.
     *
     * @param list<string> $scheduleIds
     *
     * @return array<string, EventBridgeException> the errors, by ID
     */
    public function unscheduleAll(array $scheduleIds): array
    {
        $errors = [];

        foreach (array_chunk($scheduleIds, self::CONCURRENCY) as $chunk) {
            $results = [];
            foreach ($chunk as $scheduleId) {
                $results[$scheduleId] = $this->client()->getSchedule($this->getInput($scheduleId));
            }

            $deletions = [];
            foreach ($results as $scheduleId => $result) {
                try {
                    $result->resolve();
                    $this->assertOwn($result);
                    $deletions[$scheduleId] = $this->client()->deleteSchedule(new DeleteScheduleInput([
                        'Name' => (string) $scheduleId,
                        'GroupName' => $this->groupResolver->resolve(),
                        // Optional by its documentation, but refused without one
                        'ClientToken' => bin2hex(random_bytes(16)),
                    ]));
                } catch (ResourceNotFoundException) {
                    // Already deleted — idempotent
                } catch (\Throwable $e) {
                    $errors[$scheduleId] = $this->deleteFailed((string) $scheduleId, $e);
                }
            }

            foreach ($deletions as $scheduleId => $deletion) {
                try {
                    $deletion->resolve();
                } catch (ResourceNotFoundException) {
                    // Deleted in the meantime
                } catch (\Throwable $e) {
                    $errors[$scheduleId] = $this->deleteFailed((string) $scheduleId, $e);
                }
            }
        }

        return $errors;
    }

    /**
     * Whether creating the schedule again would change nothing.
     */
    public function matches(GetScheduleOutput $schedule, ScheduleDefinition $definition): bool
    {
        $target = $schedule->getTarget();

        return $schedule->getState() !== ScheduleState::DISABLED
            && ($schedule->getScheduleExpressionTimezone() ?? 'UTC') === 'UTC'
            && ($schedule->getActionAfterCompletion() === ActionAfterCompletion::DELETE) === $definition->autoDelete
            && $target?->getArn() === $this->targetArn
            && $target->getRoleArn() === $this->roleArn
            && $target->getInput() === $definition->payload
            && $definition->runsLike((string) $schedule->getScheduleExpression(), $schedule->getStartDate());
    }

    private function getInput(string $scheduleId): GetScheduleInput
    {
        return new GetScheduleInput(['Name' => $scheduleId, 'GroupName' => $this->groupResolver->resolve()]);
    }

    /**
     * Installations can share a group by mistake: the events of WordPress
     * itself have the same schedule IDs in all of them.
     */
    private function assertOwn(GetScheduleOutput $schedule): void
    {
        $queue = $schedule->getTarget()?->getArn();
        if ($queue !== null && $queue !== $this->targetArn) {
            throw new EventBridgeException(sprintf('It sends to another queue, "%s". Use a schedule group of its own for each installation.', $queue));
        }
    }

    private function deleteFailed(string $scheduleId, \Throwable $e): EventBridgeException
    {
        return new EventBridgeException(sprintf('Failed to delete schedule "%s": %s', $scheduleId, $e->getMessage()), previous: $e);
    }

    private function client(): SchedulerClient
    {
        if ($this->schedulerClient instanceof \Closure) {
            $this->schedulerClient = ($this->schedulerClient)();
        }

        return $this->schedulerClient;
    }

    private function createGroup(string $name): void
    {
        try {
            $this->client()->createScheduleGroup(new CreateScheduleGroupInput(['Name' => $name]));
        } catch (ConflictException) {
            // Another request created it in the meantime
        }
    }
}
