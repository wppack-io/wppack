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

namespace WPPack\Plugin\RedisCachePlugin\Admin;

use WPPack\Component\Admin\AbstractBootAdminPage;
use WPPack\Component\Admin\Attribute\AdminScope;
use WPPack\Component\Admin\Attribute\AsAdminPage;
use WPPack\Component\Role\Attribute\IsGranted;

#[AsAdminPage(
    slug: 'wppack-cache',
    label: 'Cache Settings',
    menuLabel: 'Cache',
    parent: 'options-general.php',
    position: 101,
    scope: AdminScope::Auto,
    textDomain: 'wppack-cache',
)]
#[IsGranted('manage_options')]
final class RedisCacheSettingsPage extends AbstractBootAdminPage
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
        return ['/wppack/v1/cache/settings'];
    }
}
