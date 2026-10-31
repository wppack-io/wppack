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

namespace WPPack\Plugin\ScimPlugin\Tests\Admin;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use WPPack\Component\Admin\AbstractBootAdminPage;
use WPPack\Component\Admin\Tests\Fixtures\BootBuildFixtureTrait;
use WPPack\Plugin\ScimPlugin\Admin\ScimSettingsPage;

#[CoversClass(ScimSettingsPage::class)]
final class ScimSettingsPageTest extends TestCase
{
    use BootBuildFixtureTrait;

    protected function tearDown(): void
    {
        $this->resetBootAssets('wppack-scim');
        $this->cleanupBootBuild();
    }

    #[Test]
    public function rendersThroughBoot(): void
    {
        $page = new ScimSettingsPage();

        self::assertInstanceOf(AbstractBootAdminPage::class, $page);
        self::assertSame('wppack-scim', $page->slug);
        self::assertStringContainsString('<div id="wppack-scim-app" class="boot-layout-container"></div>', $page());
    }

    #[Test]
    public function enqueueLoadsRoutesFromPluginBuild(): void
    {
        $build = $this->createBootBuild('wppack-scim', [
            ['name' => 'settings', 'path' => '/', 'page' => 'wppack-scim', 'content' => ['wp-components']],
        ]);

        $page = new ScimSettingsPage();
        $page->setPluginFile(\dirname($build) . '/wppack-scim.php');
        (new \ReflectionMethod($page, 'enqueue'))->invoke($page);

        $modules = self::registeredScriptModules();
        self::assertArrayHasKey('wppack-scim/routes/settings/content', $modules);
        self::assertSame('wppack-scim', $modules['wppack-scim/routes/settings/content']['textdomain'] ?? null);
        self::assertContains('wppack-scim', self::queuedScriptModules());
    }

    #[Test]
    public function enqueuePreloadsSettings(): void
    {
        $build = $this->createBootBuild('wppack-scim', [
            ['name' => 'settings', 'path' => '/', 'page' => 'wppack-scim', 'content' => []],
        ]);

        $requested = [];
        $capture = static function (mixed $result, \WP_REST_Server $server, \WP_REST_Request $request) use (&$requested): \WP_REST_Response {
            $requested[] = $request->get_method() . ' ' . $request->get_route();

            return new \WP_REST_Response(['ok' => true]);
        };
        add_filter('rest_pre_dispatch', $capture, 10, 3);

        try {
            $page = new ScimSettingsPage();
            $page->setPluginFile(\dirname($build) . '/wppack-scim.php');
            (new \ReflectionMethod($page, 'enqueue'))->invoke($page);
        } finally {
            remove_filter('rest_pre_dispatch', $capture, 10);
        }

        self::assertSame(['GET /wppack/v1/scim/settings'], $requested);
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
            ['name' => 'settings', 'path' => '/', 'page' => 'wppack-scim'],
        ], array_map(static fn(array $r): array => ['name' => $r['name'], 'path' => $r['path'], 'page' => $r['page']], $registry));
        self::assertFileExists($root . '/build/pages/wppack-scim/loader.js');
        self::assertFileExists($root . '/build/routes/settings/content.min.js');
        self::assertFileExists(sprintf('%s/languages/wppack-scim-ja-%s.json', $root, md5('build/routes/settings/content.js')));
    }
}
