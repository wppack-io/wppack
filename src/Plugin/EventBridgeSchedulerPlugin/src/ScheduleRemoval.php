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

use Psr\Log\LoggerInterface;
use WPPack\Component\Scheduler\Bridge\EventBridge\EventBridgeScheduler;
use WPPack\Plugin\EventBridgeSchedulerPlugin\Configuration\SchedulerConfiguration;

/**
 * Deletes the schedules of a site whose events are not to run any more: they
 * would go on sending messages that nothing can handle.
 */
final class ScheduleRemoval
{
    public function __construct(
        private readonly EventBridgeScheduler $scheduler,
        private readonly SchedulerConfiguration $config,
        private readonly LoggerInterface $logger,
    ) {}

    /**
     * WordPress does not load a site that is archived, spam or deleted. Once
     * it is back, SynchronizationTask finds its event overdue.
     */
    public function register(): void
    {
        foreach (['archive_blog', 'make_spam_blog', 'make_delete_blog'] as $action) {
            add_action($action, $this->onSiteClosed(...));
        }
        add_action('wp_uninitialize_site', fn(\WP_Site $site) => $this->onSiteClosed((int) $site->id));
    }

    /**
     * The events stay in the database.
     */
    public function removeFromCurrentSite(): void
    {
        $nothing = new SchedulerConfiguration($this->config->queueArn, $this->config->roleArn, $this->config->group, wpCron: false, actionScheduler: false);

        try {
            SchedulerFactory::createSynchronizer($this->scheduler, $nothing, $this->logger)->synchronize();
        } catch (\Throwable $e) {
            // Neither this nor deactivating the plugin needs access to AWS
            $this->logger->error('Failed to delete the EventBridge schedules of site {site}: {error}', [
                'site' => (string) get_current_blog_id(),
                'error' => $e->getMessage(),
            ]);
        }
    }

    private function onSiteClosed(int|string $site): void
    {
        switch_to_blog((int) $site);

        try {
            $this->removeFromCurrentSite();
        } finally {
            restore_current_blog();
        }
    }
}
