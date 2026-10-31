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

namespace WPPack\Plugin\MonitoringPlugin\Admin;

use WPPack\Component\Admin\AbstractBootAdminPage;
use WPPack\Component\Admin\Attribute\AdminScope;
use WPPack\Component\Admin\Attribute\AsAdminPage;
use WPPack\Component\Monitoring\MonitoringCollector;
use WPPack\Component\Role\Attribute\IsGranted;

#[AsAdminPage(
    slug: 'wppack-monitoring',
    label: 'Infrastructure Monitoring',
    menuLabel: 'Monitoring',
    icon: 'dashicons-chart-area',
    position: 90,
    scope: AdminScope::Auto,
    textDomain: 'wppack-monitoring',
)]
#[IsGranted('manage_options')]
final class MonitoringDashboardPage extends AbstractBootAdminPage
{
    private string $pluginFile;
    private MonitoringCollector $collector;

    public function setPluginFile(string $pluginFile): void
    {
        $this->pluginFile = $pluginFile;
    }

    public function setCollector(MonitoringCollector $collector): void
    {
        $this->collector = $collector;
    }

    protected function getBuildDirectory(): string
    {
        return \dirname($this->pluginFile) . '/build';
    }

    protected function getScriptData(): array
    {
        return ['bridges' => $this->collector->getBridgeMetadata()];
    }
}
