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

namespace WPPack\Plugin\MonitoringPlugin\Tests\Admin;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use WPPack\Component\Admin\AbstractBootAdminPage;
use WPPack\Component\Admin\Tests\Fixtures\BootBuildFixtureTrait;
use WPPack\Component\Monitoring\MonitoringCollector;
use WPPack\Component\Monitoring\MonitoringRegistry;
use WPPack\Component\Transient\TransientManager;
use WPPack\Plugin\MonitoringPlugin\Admin\MonitoringDashboardPage;

#[CoversClass(MonitoringDashboardPage::class)]
final class MonitoringDashboardPageTest extends TestCase
{
    use BootBuildFixtureTrait;

    protected function tearDown(): void
    {
        $this->resetBootAssets('wppack-monitoring');
        $this->cleanupBootBuild();
    }

    private function collector(): MonitoringCollector
    {
        return new MonitoringCollector(new MonitoringRegistry(), [], new TransientManager());
    }

    #[Test]
    public function rendersThroughBoot(): void
    {
        $page = new MonitoringDashboardPage();

        self::assertInstanceOf(AbstractBootAdminPage::class, $page);
        self::assertSame('wppack-monitoring', $page->slug);
        self::assertStringContainsString('<div id="wppack-monitoring-app" class="boot-layout-container"></div>', $page());
    }

    #[Test]
    public function enqueueLoadsRoutesFromPluginBuild(): void
    {
        $build = $this->createBootBuild('wppack-monitoring', [
            ['name' => 'dashboard', 'path' => '/', 'page' => 'wppack-monitoring', 'content' => ['wp-components']],
            ['name' => 'settings', 'path' => '/settings', 'page' => 'wppack-monitoring', 'content' => ['wp-components']],
        ]);

        $page = new MonitoringDashboardPage();
        $page->setPluginFile(\dirname($build) . '/wppack-monitoring.php');
        $page->setCollector($this->collector());
        (new \ReflectionMethod($page, 'enqueue'))->invoke($page);

        $modules = self::registeredScriptModules();
        self::assertArrayHasKey('wppack-monitoring/routes/dashboard/content', $modules);
        self::assertArrayHasKey('wppack-monitoring/routes/settings/content', $modules);
        self::assertSame('wppack-monitoring', $modules['wppack-monitoring/routes/dashboard/content']['textdomain'] ?? null);
        self::assertContains('wppack-monitoring', self::queuedScriptModules());
    }

    #[Test]
    public function enqueueExposesScriptData(): void
    {
        $build = $this->createBootBuild('wppack-monitoring', [
            ['name' => 'dashboard', 'path' => '/', 'page' => 'wppack-monitoring', 'content' => []],
        ]);

        $page = new MonitoringDashboardPage();
        $page->setPluginFile(\dirname($build) . '/wppack-monitoring.php');
        $page->setCollector($this->collector());
        (new \ReflectionMethod($page, 'enqueue'))->invoke($page);

        $data = apply_filters('script_module_data_wppack-monitoring', []);
        self::assertIsArray($data);
        self::assertArrayHasKey('bridges', $data);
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
            ['name' => 'dashboard', 'path' => '/', 'page' => 'wppack-monitoring'],
            ['name' => 'settings', 'path' => '/settings', 'page' => 'wppack-monitoring'],
        ], array_map(static fn(array $r): array => ['name' => $r['name'], 'path' => $r['path'], 'page' => $r['page']], $registry));
        self::assertFileExists($root . '/build/pages/wppack-monitoring/loader.js');
        self::assertFileExists($root . '/build/routes/dashboard/content.min.js');
        self::assertFileExists(sprintf('%s/languages/wppack-monitoring-ja-%s.json', $root, md5('build/routes/dashboard/content.js')));
        self::assertFileExists($root . '/build/routes/settings/content.min.js');
        self::assertFileExists(sprintf('%s/languages/wppack-monitoring-ja-%s.json', $root, md5('build/routes/settings/content.js')));
    }
}
