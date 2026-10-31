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

namespace WPPack\Plugin\SamlLoginPlugin\Tests\Admin;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use WPPack\Component\Admin\AbstractBootAdminPage;
use WPPack\Component\Admin\Tests\Fixtures\BootBuildFixtureTrait;
use WPPack\Plugin\SamlLoginPlugin\Admin\SamlLoginSettingsPage;

#[CoversClass(SamlLoginSettingsPage::class)]
final class SamlLoginSettingsPageTest extends TestCase
{
    use BootBuildFixtureTrait;

    protected function tearDown(): void
    {
        $this->resetBootAssets('wppack-saml-login');
        $this->cleanupBootBuild();
    }

    #[Test]
    public function rendersThroughBoot(): void
    {
        $page = new SamlLoginSettingsPage();

        self::assertInstanceOf(AbstractBootAdminPage::class, $page);
        self::assertSame('wppack-saml-login', $page->slug);
        self::assertStringContainsString('<div id="wppack-saml-login-app" class="boot-layout-container"></div>', $page());
    }

    #[Test]
    public function enqueueLoadsRoutesFromPluginBuild(): void
    {
        $build = $this->createBootBuild('wppack-saml-login', [
            ['name' => 'settings', 'path' => '/', 'page' => 'wppack-saml-login', 'content' => ['wp-components']],
        ]);

        $page = new SamlLoginSettingsPage();
        $page->setPluginFile(\dirname($build) . '/wppack-saml-login.php');
        (new \ReflectionMethod($page, 'enqueue'))->invoke($page);

        $modules = self::registeredScriptModules();
        self::assertArrayHasKey('wppack-saml-login/routes/settings/content', $modules);
        self::assertSame('wppack-saml-login', $modules['wppack-saml-login/routes/settings/content']['textdomain'] ?? null);
        self::assertContains('wppack-saml-login', self::queuedScriptModules());
    }

    #[Test]
    public function enqueuePreloadsSettings(): void
    {
        $build = $this->createBootBuild('wppack-saml-login', [
            ['name' => 'settings', 'path' => '/', 'page' => 'wppack-saml-login', 'content' => []],
        ]);

        $requested = [];
        $capture = static function (mixed $result, \WP_REST_Server $server, \WP_REST_Request $request) use (&$requested): \WP_REST_Response {
            $requested[] = $request->get_method() . ' ' . $request->get_route();

            return new \WP_REST_Response(['ok' => true]);
        };
        add_filter('rest_pre_dispatch', $capture, 10, 3);

        try {
            $page = new SamlLoginSettingsPage();
            $page->setPluginFile(\dirname($build) . '/wppack-saml-login.php');
            (new \ReflectionMethod($page, 'enqueue'))->invoke($page);
        } finally {
            remove_filter('rest_pre_dispatch', $capture, 10);
        }

        self::assertSame(['GET /wppack/v1/saml-login/settings'], $requested);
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
            ['name' => 'settings', 'path' => '/', 'page' => 'wppack-saml-login'],
        ], array_map(static fn(array $r): array => ['name' => $r['name'], 'path' => $r['path'], 'page' => $r['page']], $registry));
        self::assertFileExists($root . '/build/pages/wppack-saml-login/loader.js');
        self::assertFileExists($root . '/build/routes/settings/content.min.js');
        self::assertFileExists(sprintf('%s/languages/wppack-saml-login-ja-%s.json', $root, md5('build/routes/settings/content.js')));
    }
}
