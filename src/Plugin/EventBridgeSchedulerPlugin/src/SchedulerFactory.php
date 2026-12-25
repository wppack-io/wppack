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

use AsyncAws\Core\HttpClient\AwsRetryStrategy;
use AsyncAws\Scheduler\SchedulerClient;
use Psr\Log\LoggerInterface;
use Symfony\Component\HttpClient\HttpClient;
use Symfony\Component\HttpClient\RetryableHttpClient;
use Symfony\Contracts\HttpClient\HttpClientInterface;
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
            schedulerClient: static fn(): SchedulerClient => new SchedulerClient(['region' => $config->region()], null, self::createHttpClient()),
            scheduleFactory: new EventBridgeScheduleFactory(),
            payloadFactory: new SqsPayloadFactory(),
            groupResolver: new MultisiteScheduleGroupResolver(prefix: $config->group),
            targetArn: $config->queueArn,
            roleArn: $config->roleArn,
        );
    }

    /**
     * Events are scheduled while a page is loaded. When EventBridge does not
     * answer, that must not take minutes, as it would by default.
     */
    private static function createHttpClient(): HttpClientInterface
    {
        $isBackground = \PHP_SAPI === 'cli' || wp_doing_cron();

        return new RetryableHttpClient(
            HttpClient::create(['timeout' => 5, 'max_duration' => 15]),
            new AwsRetryStrategy(),
            $isBackground ? 3 : 1,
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
