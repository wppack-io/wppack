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

use WPPack\Component\Scheduler\Bridge\EventBridge\Collector\ActionSchedulerCollector;
use WPPack\Component\Scheduler\Bridge\EventBridge\EventBridgeScheduleFactory;
use WPPack\Component\Scheduler\Bridge\EventBridge\ScheduleIdGenerator;
use WPPack\Component\Scheduler\Bridge\EventBridge\SqsPayloadFactory;
use WPPack\Component\Scheduler\Exception\InvalidArgumentException;

/**
 * @phpstan-import-type Action from ActionSchedulerCollector
 */
final class ScheduleDefinitionFactory
{
    private readonly ScheduleIdGenerator $idGenerator;

    public function __construct(
        private readonly EventBridgeScheduleFactory $scheduleFactory,
        private readonly SqsPayloadFactory $payloadFactory,
    ) {
        $this->idGenerator = new ScheduleIdGenerator();
    }

    /**
     * @param array<mixed> $args
     */
    public function forWpCronEvent(string $hook, array $args, string|false $schedule, int $timestamp, int $interval): ScheduleDefinition
    {
        $isRate = $schedule !== false && $interval > 0;
        $startDate = $isRate ? $this->scheduleFactory->startDate($timestamp, $interval) : null;

        return new ScheduleDefinition(
            id: $this->idGenerator->forWpCronEvent($hook, $args, $schedule, $timestamp),
            hook: $hook,
            args: $args,
            expression: ($isRate ? $this->scheduleFactory->fromWpCronInterval($interval) : $this->scheduleFactory->fromTimestamp($timestamp))['expression'],
            // The time of a recurring event moves on, its message stays the same
            payload: $this->payloadFactory->createForWpCronEvent($hook, $args, $schedule, $schedule === false ? $timestamp : 0),
            autoDelete: !$isRate,
            startDate: $startDate,
            recurrence: $schedule === false ? null : $schedule,
            interval: $isRate ? $interval : null,
            nextRun: $startDate?->getTimestamp() ?? $timestamp,
        );
    }

    /**
     * @param Action $action
     *
     * @throws InvalidArgumentException when EventBridge cannot express its times
     */
    public function forAction(array $action): ScheduleDefinition
    {
        $time = $action['scheduledDate']?->getTimestamp();
        $type = $action['scheduleType'];
        $startDate = $time === null ? null : match ($type) {
            'interval' => $this->scheduleFactory->startDate($time, $action['interval']),
            // Keeps cron() from running before the first time that was asked for. The
            // schedule can begin after its start date, so that is the second before.
            'cron' => $time > time() + 1 ? new \DateTimeImmutable('@' . ($time - 1)) : null,
            default => null,
        };

        return new ScheduleDefinition(
            id: $this->idGenerator->forActionScheduler($action['hook'], $action['args'], $action['actionId']),
            hook: $action['hook'],
            args: $action['args'],
            expression: (match ($type) {
                'cron' => $this->scheduleFactory->fromCronExpression($action['cronExpression']),
                'interval' => $this->scheduleFactory->fromWpCronInterval($action['interval']),
                // Without a time it is to run at once
                default => $this->scheduleFactory->fromTimestamp($time ?? time()),
            })['expression'],
            payload: $this->payloadFactory->createForActionSchedulerAction($action['hook'], $action['args'], $action['group'], $action['actionId']),
            autoDelete: !\in_array($type, ['cron', 'interval'], true),
            startDate: $startDate,
            recurrence: match ($type) {
                'cron' => $action['cronExpression'],
                'interval' => \sprintf('every %d seconds', $action['interval']),
                default => null,
            },
            interval: $type === 'interval' ? $action['interval'] : null,
            nextRun: $type === 'interval' ? $startDate?->getTimestamp() : $action['nextRun'],
        );
    }
}
