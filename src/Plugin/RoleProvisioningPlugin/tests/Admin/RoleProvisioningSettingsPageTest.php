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

namespace WPPack\Plugin\RoleProvisioningPlugin\Tests\Admin;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use WPPack\Component\Admin\AbstractBootAdminPage;
use WPPack\Component\Admin\Tests\Fixtures\BootBuildFixtureTrait;
use WPPack\Plugin\RoleProvisioningPlugin\Admin\RoleProvisioningSettingsPage;

#[CoversClass(RoleProvisioningSettingsPage::class)]
final class RoleProvisioningSettingsPageTest extends TestCase
{
    use BootBuildFixtureTrait;

    protected function tearDown(): void
    {
        $this->resetBootAssets('wppack-role-provisioning');
        $this->cleanupBootBuild();
    }

    #[Test]
    public function rendersThroughBoot(): void
    {
        $page = new RoleProvisioningSettingsPage();

        self::assertInstanceOf(AbstractBootAdminPage::class, $page);
        self::assertSame('wppack-role-provisioning', $page->slug);
        self::assertStringContainsString('<div id="wppack-role-provisioning-app" class="boot-layout-container"></div>', $page());
    }

    #[Test]
    public function enqueueLoadsRoutesFromPluginBuild(): void
    {
        $build = $this->createBootBuild('wppack-role-provisioning', [
            ['name' => 'settings', 'path' => '/', 'page' => 'wppack-role-provisioning', 'content' => ['wp-components']],
        ]);

        $page = new RoleProvisioningSettingsPage();
        $page->setPluginFile(\dirname($build) . '/wppack-role-provisioning.php');
        (new \ReflectionMethod($page, 'enqueue'))->invoke($page);

        $modules = self::registeredScriptModules();
        self::assertArrayHasKey('wppack-role-provisioning/routes/settings/content', $modules);
        self::assertSame('wppack-role-provisioning', $modules['wppack-role-provisioning/routes/settings/content']['textdomain'] ?? null);
        self::assertContains('wppack-role-provisioning', self::queuedScriptModules());
    }

    #[Test]
    public function enqueuePreloadsSettings(): void
    {
        $build = $this->createBootBuild('wppack-role-provisioning', [
            ['name' => 'settings', 'path' => '/', 'page' => 'wppack-role-provisioning', 'content' => []],
        ]);

        $requested = [];
        $capture = static function (mixed $result, \WP_REST_Server $server, \WP_REST_Request $request) use (&$requested): \WP_REST_Response {
            $requested[] = $request->get_method() . ' ' . $request->get_route();

            return new \WP_REST_Response(['ok' => true]);
        };
        add_filter('rest_pre_dispatch', $capture, 10, 3);

        try {
            $page = new RoleProvisioningSettingsPage();
            $page->setPluginFile(\dirname($build) . '/wppack-role-provisioning.php');
            (new \ReflectionMethod($page, 'enqueue'))->invoke($page);
        } finally {
            remove_filter('rest_pre_dispatch', $capture, 10);
        }

        self::assertSame(['GET /wppack/v1/role-provisioning/settings'], $requested);
    }

    #[Test]
    public function shippedBuildMatchesPage(): void
    {
        // Guards the committed wp-build output: route pages must match
        // #[AsAdminPage], and WordPress looks translations up by the md5
        // of the unminified bundle path.
        $root = \dirname(__DIR__, 2);
        /** @var list<array{name: string, path: string, page: string}> $registry */
        $registry = require $root . '/build/routes/registry.php';

        self::assertEqualsCanonicalizing([
            ['name' => 'settings', 'path' => '/', 'page' => 'wppack-role-provisioning'],
        ], array_map(static fn(array $r): array => ['name' => $r['name'], 'path' => $r['path'], 'page' => $r['page']], $registry));
        self::assertFileExists($root . '/build/pages/wppack-role-provisioning/loader.js');
        self::assertFileExists($root . '/build/routes/settings/content.min.js');
        self::assertFileExists(sprintf('%s/languages/wppack-role-provisioning-ja-%s.json', $root, md5('build/routes/settings/content.js')));
    }
}
