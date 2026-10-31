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

namespace WPPack\Plugin\RoleProvisioningPlugin\Admin;

use WPPack\Component\Admin\AbstractBootAdminPage;
use WPPack\Component\Admin\Attribute\AdminScope;
use WPPack\Component\Admin\Attribute\AsAdminPage;
use WPPack\Component\Role\Attribute\IsGranted;

#[AsAdminPage(
    slug: 'wppack-role-provisioning',
    label: 'Role Provisioning Settings',
    menuLabel: 'Role Provisioning',
    parent: 'options-general.php',
    position: 301,
    scope: AdminScope::Auto,
    textDomain: 'wppack-role-provisioning',
)]
#[IsGranted('manage_options')]
final class RoleProvisioningSettingsPage extends AbstractBootAdminPage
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
        return ['/wppack/v1/role-provisioning/settings'];
    }
}
