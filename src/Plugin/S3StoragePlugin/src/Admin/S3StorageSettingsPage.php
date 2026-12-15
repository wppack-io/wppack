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

namespace WPPack\Plugin\S3StoragePlugin\Admin;

use WPPack\Component\Admin\AbstractBootAdminPage;
use WPPack\Component\Admin\Attribute\AdminScope;
use WPPack\Component\Admin\Attribute\AsAdminPage;
use WPPack\Component\Role\Attribute\IsGranted;

#[AsAdminPage(
    slug: 'wppack-storage',
    label: 'Storage Settings',
    menuLabel: 'Storage',
    parent: 'options-general.php',
    position: 102,
    scope: AdminScope::Auto,
    textDomain: 'wppack-storage',
)]
#[IsGranted('manage_options')]
final class S3StorageSettingsPage extends AbstractBootAdminPage
{
    private string $pluginFile;

    public function setPluginFile(string $pluginFile): void
    {
        $this->pluginFile = $pluginFile;
    }

    protected function getBuildDirectory(): string
    {
        return \dirname($this->pluginFile) . '/build';
    }

    protected function getPreloadPaths(): array
    {
        return ['/wppack/v1/storage/settings'];
    }
}
