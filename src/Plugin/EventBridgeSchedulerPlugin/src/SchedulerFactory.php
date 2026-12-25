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

namespace WPPack\Plugin\EventBridgeSchedulerPlugin;

use AsyncAws\Scheduler\SchedulerClient;
use Psr\Log\LoggerInterface;
use WPPack\Component\Logger\Handler\ErrorLogHandler;
use WPPack\Component\Logger\LoggerFactory;
use WPPack\Component\Scheduler\Bridge\EventBridge\EventBridgeScheduleFactory;
use WPPack\Component\Scheduler\Bridge\EventBridge\EventBridgeScheduler;
use WPPack\Component\Scheduler\Bridge\EventBridge\MultisiteScheduleGroupResolver;
use WPPack\Component\Scheduler\Bridge\EventBridge\SqsPayloadFactory;
use WPPack\Component\Scheduler\Bridge\EventBridge\Synchronization\ScheduleSynchronizer;
use WPPack\Plugin\EventBridgeSchedulerPlugin\Configuration\SchedulerConfiguration;

final class SchedulerFactory
{
    public static function createScheduler(SchedulerConfiguration $config): EventBridgeScheduler
    {
        return new EventBridgeScheduler(
            schedulerClient: static fn(): SchedulerClient => new SchedulerClient(['region' => $config->region()]),
            scheduleFactory: new EventBridgeScheduleFactory(),
            payloadFactory: new SqsPayloadFactory(),
            groupResolver: new MultisiteScheduleGroupResolver(prefix: $config->group),
            targetArn: $config->queueArn,
            roleArn: $config->roleArn,
        );
    }

    public static function createSynchronizer(EventBridgeScheduler $scheduler, SchedulerConfiguration $config, LoggerInterface $logger): ScheduleSynchronizer
    {
        return new ScheduleSynchronizer(
            $scheduler,
            new EventBridgeScheduleFactory(),
            new SqsPayloadFactory(),
            $logger,
            $config->wpCron,
            $config->actionScheduler,
        );
    }

    /**
     * For the time before the container is there.
     */
    public static function createLogger(): LoggerInterface
    {
        return (new LoggerFactory([new ErrorLogHandler('info')]))->create('scheduler');
    }
}
