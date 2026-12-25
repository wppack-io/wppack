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

use WPPack\Component\Admin\AdminPageRegistry;
use WPPack\Component\Console\CommandRegistry;
use WPPack\Component\Console\DependencyInjection\RegisterCommandsPass;
use WPPack\Component\DependencyInjection\Container;
use WPPack\Component\DependencyInjection\ContainerBuilder;
use WPPack\Component\Kernel\AbstractPlugin;
use WPPack\Component\Kernel\Attribute\TextDomain;
use WPPack\Component\Messenger\DependencyInjection\RegisterMessageHandlersPass;
use WPPack\Component\Rest\RestRegistry;
use WPPack\Component\Scheduler\Bridge\EventBridge\EventBridgeScheduleFactory;
use WPPack\Component\Scheduler\Bridge\EventBridge\Interceptor\ActionSchedulerInterceptor;
use WPPack\Component\Scheduler\Bridge\EventBridge\Interceptor\WpCronInterceptor;
use WPPack\Component\Scheduler\Bridge\EventBridge\SqsPayloadFactory;
use WPPack\Plugin\EventBridgeSchedulerPlugin\Admin\ScheduledEventsController;
use WPPack\Plugin\EventBridgeSchedulerPlugin\Admin\ScheduledEventsPage;
use WPPack\Plugin\EventBridgeSchedulerPlugin\Admin\SchedulerSettingsController;
use WPPack\Plugin\EventBridgeSchedulerPlugin\Admin\SchedulerSettingsPage;
use WPPack\Plugin\EventBridgeSchedulerPlugin\Configuration\Installation;
use WPPack\Plugin\EventBridgeSchedulerPlugin\Configuration\SchedulerConfiguration;
use WPPack\Plugin\EventBridgeSchedulerPlugin\DependencyInjection\EventBridgeSchedulerPluginServiceProvider;

#[TextDomain(domain: 'wppack-scheduler')]
final class EventBridgeSchedulerPlugin extends AbstractPlugin
{
    private readonly ?SchedulerConfiguration $config;
    private readonly EventBridgeSchedulerPluginServiceProvider $serviceProvider;

    public function __construct(string $pluginFile)
    {
        parent::__construct($pluginFile);
        $config = SchedulerConfiguration::load();
        // On a copy of the site, WordPress runs the events of the copy itself
        $this->config = $config !== null && !Installation::isCopy() ? $config : null;
        $this->serviceProvider = new EventBridgeSchedulerPluginServiceProvider();
    }

    /**
     * Hands the events over to EventBridge from now on.
     */
    public function intercept(): void
    {
        if ($this->config === null) {
            return;
        }

        Installation::record();

        $arguments = [
            SchedulerFactory::createScheduler($this->config),
            new EventBridgeScheduleFactory(),
            new SqsPayloadFactory(),
            SchedulerFactory::createLogger(),
        ];

        $interceptors = array_filter([
            $this->config->wpCron ? new WpCronInterceptor(...$arguments) : null,
            $this->config->actionScheduler ? new ActionSchedulerInterceptor(...$arguments) : null,
        ]);
        foreach ($interceptors as $interceptor) {
            $interceptor->register();
        }

        if (is_multisite() && !$this->isNetworkActivated()) {
            $this->followSite(array_values($interceptors));
        }
    }

    /**
     * After switch_to_blog() to a site without the plugin, WordPress runs what
     * is scheduled there: nothing would handle the messages.
     *
     * @param list<WpCronInterceptor|ActionSchedulerInterceptor> $interceptors
     */
    private function followSite(array $interceptors): void
    {
        $isActive = [get_current_blog_id() => true];

        add_action('switch_blog', function (int $site) use ($interceptors, &$isActive): void {
            $isActive[$site] ??= \in_array($this->getBasename(), (array) get_option('active_plugins', []), true);
            foreach ($interceptors as $interceptor) {
                $isActive[$site] ? $interceptor->register() : $interceptor->unregister();
            }
        });
    }

    public function register(ContainerBuilder $builder): void
    {
        $this->serviceProvider->registerAdmin($builder);

        if ($this->config !== null) {
            $this->serviceProvider->register($builder);
        }
    }

    public function getCompilerPasses(): array
    {
        return [
            new RegisterMessageHandlersPass(),
            new RegisterCommandsPass(),
        ];
    }

    public function boot(Container $container): void
    {
        /** @var AdminPageRegistry $pages */
        $pages = $container->get(AdminPageRegistry::class);
        /** @var RestRegistry $rest */
        $rest = $container->get(RestRegistry::class);

        /** @var SchedulerSettingsPage $settingsPage */
        $settingsPage = $container->get(SchedulerSettingsPage::class);
        $settingsPage->setPluginFile($this->getFile());
        // The settings are the network's: on a network they are changed in the
        // network admin, however the plugin is activated.
        $pages->register($settingsPage, is_multisite());
        $rest->register($container->get(SchedulerSettingsController::class));

        if (!$container->has(SynchronizationTask::class)) {
            return;
        }

        /** @var ScheduledEventsPage $eventsPage */
        $eventsPage = $container->get(ScheduledEventsPage::class);
        $eventsPage->setPluginFile($this->getFile());
        $pages->register($eventsPage);
        $rest->register($container->get(ScheduledEventsController::class));

        /** @var SynchronizationTask $task */
        $task = $container->get(SynchronizationTask::class);
        $task->register();
        if (is_multisite()) {
            /** @var ScheduleRemoval $removal */
            $removal = $container->get(ScheduleRemoval::class);
            $removal->register();
        }

        // Creating it adds the commands to WP-CLI
        $container->get(CommandRegistry::class);
    }

    /**
     * WordPress runs the events itself again.
     *
     * The schedules of a network are left alone. WordPress only marks the
     * plugin as inactive after this, so it could not be deactivated if all the
     * sites took longer than a request may.
     */
    public function onDeactivate(): void
    {
        if ($this->config !== null && !$this->isNetworkActivated()) {
            wp_clear_scheduled_hook(SynchronizationTask::HOOK);
            (new ScheduleRemoval(SchedulerFactory::createScheduler($this->config), $this->config, SchedulerFactory::createLogger()))->removeFromCurrentSite();
        }
    }
}
