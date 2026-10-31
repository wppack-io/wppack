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

namespace WPPack\Plugin\ScimPlugin\Admin;

use WPPack\Component\Admin\AbstractBootAdminPage;
use WPPack\Component\Admin\Attribute\AdminScope;
use WPPack\Component\Admin\Attribute\AsAdminPage;
use WPPack\Component\Role\Attribute\IsGranted;

#[AsAdminPage(
    slug: 'wppack-scim',
    label: 'SCIM Settings',
    menuLabel: 'SCIM',
    parent: 'options-general.php',
    position: 300,
    scope: AdminScope::Network,
    textDomain: 'wppack-scim',
)]
#[IsGranted('manage_options')]
final class ScimSettingsPage extends AbstractBootAdminPage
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
        return ['/wppack/v1/scim/settings'];
    }
}
