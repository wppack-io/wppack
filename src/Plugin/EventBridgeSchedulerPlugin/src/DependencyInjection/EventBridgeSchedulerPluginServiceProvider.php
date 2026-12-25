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

namespace WPPack\Plugin\EventBridgeSchedulerPlugin\DependencyInjection;

use Psr\Log\LoggerInterface;
use WPPack\Component\Admin\AdminPageRegistry;
use WPPack\Component\Console\CommandRegistry;
use WPPack\Component\Console\DependencyInjection\CommandServiceProvider;
use WPPack\Component\DependencyInjection\ContainerBuilder;
use WPPack\Component\DependencyInjection\Reference;
use WPPack\Component\DependencyInjection\ServiceProviderInterface;
use WPPack\Component\HttpFoundation\Request;
use WPPack\Component\Logger\DependencyInjection\LoggerServiceProvider;
use WPPack\Component\Messenger\Handler\HandlerLocator;
use WPPack\Component\Messenger\MessageBus;
use WPPack\Component\Messenger\MessageBusInterface;
use WPPack\Component\Messenger\Middleware\HandleMessageMiddleware;
use WPPack\Component\Rest\RestRegistry;
use WPPack\Component\Scheduler\Bridge\EventBridge\EventBridgeScheduler;
use WPPack\Component\Scheduler\Bridge\EventBridge\Handler\ActionSchedulerMessageHandler;
use WPPack\Component\Scheduler\Bridge\EventBridge\Handler\WpCronMessageHandler;
use WPPack\Component\Scheduler\Bridge\EventBridge\Synchronization\ScheduleSynchronizer;
use WPPack\Component\Scheduler\Scheduler\SchedulerInterface;
use WPPack\Plugin\EventBridgeSchedulerPlugin\Admin\ScheduledEventsController;
use WPPack\Plugin\EventBridgeSchedulerPlugin\Admin\ScheduledEventsPage;
use WPPack\Plugin\EventBridgeSchedulerPlugin\Admin\SchedulerSettingsController;
use WPPack\Plugin\EventBridgeSchedulerPlugin\Admin\SchedulerSettingsPage;
use WPPack\Plugin\EventBridgeSchedulerPlugin\Command\ListCommand;
use WPPack\Plugin\EventBridgeSchedulerPlugin\Command\SynchronizeCommand;
use WPPack\Plugin\EventBridgeSchedulerPlugin\Configuration\SchedulerConfiguration;
use WPPack\Plugin\EventBridgeSchedulerPlugin\ScheduleRemoval;
use WPPack\Plugin\EventBridgeSchedulerPlugin\SchedulerFactory;
use WPPack\Plugin\EventBridgeSchedulerPlugin\SynchronizationTask;

final class EventBridgeSchedulerPluginServiceProvider implements ServiceProviderInterface
{
    public function registerAdmin(ContainerBuilder $builder): void
    {
        if (!$builder->hasDefinition(AdminPageRegistry::class)) {
            $builder->register(AdminPageRegistry::class);
        }

        if (!$builder->hasDefinition(RestRegistry::class)) {
            $builder->register(RestRegistry::class)
                ->addArgument(new Reference(Request::class));
        }

        $builder->register(SchedulerSettingsPage::class);
        $builder->register(SchedulerSettingsController::class);
    }

    public function register(ContainerBuilder $builder): void
    {
        if (!$builder->hasDefinition(MessageBusInterface::class)) {
            $builder->register(HandlerLocator::class);

            $builder->register(HandleMessageMiddleware::class)
                ->addArgument(new Reference(HandlerLocator::class));

            $builder->register(MessageBus::class)
                ->addArgument([new Reference(HandleMessageMiddleware::class)]);

            $builder->setAlias(MessageBusInterface::class, MessageBus::class);
        }

        if (!$builder->hasDefinition(LoggerInterface::class)) {
            (new LoggerServiceProvider())->register($builder);
        }

        if (!$builder->hasDefinition(CommandRegistry::class)) {
            (new CommandServiceProvider())->register($builder);
        }

        $builder->register(SchedulerConfiguration::class)
            ->setFactory([SchedulerConfiguration::class, 'load']);

        $builder->register(EventBridgeScheduler::class)
            ->setFactory([SchedulerFactory::class, 'createScheduler'])
            ->addArgument(new Reference(SchedulerConfiguration::class));

        // For messages that your own code schedules
        if (!$builder->hasDefinition(SchedulerInterface::class)) {
            $builder->setAlias(SchedulerInterface::class, EventBridgeScheduler::class);
        }

        $builder->register(ScheduleSynchronizer::class)
            ->setFactory([SchedulerFactory::class, 'createSynchronizer'])
            ->addArgument(new Reference(EventBridgeScheduler::class))
            ->addArgument(new Reference(SchedulerConfiguration::class))
            ->addArgument(new Reference(LoggerInterface::class));

        foreach ([WpCronMessageHandler::class, ActionSchedulerMessageHandler::class] as $handler) {
            $builder->register($handler)
                ->addArgument(new Reference(LoggerInterface::class))
                ->addArgument(new Reference(EventBridgeScheduler::class));
        }

        $builder->register(ScheduleRemoval::class)
            ->addArgument(new Reference(EventBridgeScheduler::class))
            ->addArgument(new Reference(SchedulerConfiguration::class))
            ->addArgument(new Reference(LoggerInterface::class));

        $builder->register(ScheduledEventsPage::class);

        foreach ([SynchronizationTask::class, ListCommand::class, SynchronizeCommand::class] as $service) {
            $builder->register($service)
                ->addArgument(new Reference(ScheduleSynchronizer::class));
        }

        $builder->register(ScheduledEventsController::class)
            ->addArgument(new Reference(ScheduleSynchronizer::class))
            ->addArgument(new Reference(LoggerInterface::class));
    }
}
