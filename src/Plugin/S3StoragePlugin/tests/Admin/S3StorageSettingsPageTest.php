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

namespace WPPack\Plugin\S3StoragePlugin\Tests\Admin;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use WPPack\Component\Admin\AbstractBootAdminPage;
use WPPack\Component\Admin\Tests\Fixtures\BootBuildFixtureTrait;
use WPPack\Plugin\S3StoragePlugin\Admin\S3StorageSettingsPage;

#[CoversClass(S3StorageSettingsPage::class)]
final class S3StorageSettingsPageTest extends TestCase
{
    use BootBuildFixtureTrait;

    protected function tearDown(): void
    {
        $this->resetBootAssets('wppack-storage');
        $this->cleanupBootBuild();
    }

    #[Test]
    public function rendersThroughBoot(): void
    {
        $page = new S3StorageSettingsPage();

        self::assertInstanceOf(AbstractBootAdminPage::class, $page);
        self::assertSame('wppack-storage', $page->slug);
        self::assertStringContainsString('<div id="wppack-storage-app" class="boot-layout-container"></div>', $page());
    }

    #[Test]
    public function enqueueLoadsRoutesFromPluginBuild(): void
    {
        $build = $this->createBootBuild('wppack-storage', [
            ['name' => 'settings', 'path' => '/', 'page' => 'wppack-storage', 'content' => ['wp-components']],
        ]);

        $page = new S3StorageSettingsPage();
        $page->setPluginFile(\dirname($build) . '/wppack-s3-storage.php');
        (new \ReflectionMethod($page, 'enqueue'))->invoke($page);

        $modules = self::registeredScriptModules();
        self::assertArrayHasKey('wppack-storage/routes/settings/content', $modules);
        self::assertSame('wppack-storage', $modules['wppack-storage/routes/settings/content']['textdomain'] ?? null);
        self::assertContains('wppack-storage', self::queuedScriptModules());
    }

    #[Test]
    public function enqueuePreloadsSettings(): void
    {
        $build = $this->createBootBuild('wppack-storage', [
            ['name' => 'settings', 'path' => '/', 'page' => 'wppack-storage', 'content' => []],
        ]);

        $requested = [];
        $capture = static function (mixed $result, \WP_REST_Server $server, \WP_REST_Request $request) use (&$requested): \WP_REST_Response {
            $requested[] = $request->get_method() . ' ' . $request->get_route();

            return new \WP_REST_Response(['ok' => true]);
        };
        add_filter('rest_pre_dispatch', $capture, 10, 3);

        try {
            $page = new S3StorageSettingsPage();
            $page->setPluginFile(\dirname($build) . '/wppack-s3-storage.php');
            (new \ReflectionMethod($page, 'enqueue'))->invoke($page);
        } finally {
            remove_filter('rest_pre_dispatch', $capture, 10);
        }

        self::assertSame(['GET /wppack/v1/storage/settings'], $requested);
    }

    #[Test]
    public function enqueueExposesScriptData(): void
    {
        $build = $this->createBootBuild('wppack-storage', [
            ['name' => 'settings', 'path' => '/', 'page' => 'wppack-storage', 'content' => []],
        ]);

        $page = new S3StorageSettingsPage();
        $page->setPluginFile(\dirname($build) . '/wppack-s3-storage.php');
        (new \ReflectionMethod($page, 'enqueue'))->invoke($page);

        $data = apply_filters('script_module_data_wppack-storage', []);
        self::assertIsArray($data);
        self::assertArrayHasKey('awsRegions', $data);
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
            ['name' => 'settings', 'path' => '/', 'page' => 'wppack-storage'],
        ], array_map(static fn(array $r): array => ['name' => $r['name'], 'path' => $r['path'], 'page' => $r['page']], $registry));
        self::assertFileExists($root . '/build/pages/wppack-storage/loader.js');
        self::assertFileExists($root . '/build/routes/settings/content.min.js');
        self::assertFileExists(sprintf('%s/languages/wppack-storage-ja-%s.json', $root, md5('build/routes/settings/content.js')));
    }
}
