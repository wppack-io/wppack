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

namespace WPPack\Component\Admin\Tests;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use WPPack\Component\Admin\AbstractBootAdminPage;
use WPPack\Component\Admin\Attribute\AsAdminPage;
use WPPack\Component\Admin\Tests\Fixtures\BootBuildFixtureTrait;

#[CoversClass(AbstractBootAdminPage::class)]
final class AbstractBootAdminPageTest extends TestCase
{
    use BootBuildFixtureTrait;

    private const SLUG = 'boot-test-page';

    protected function tearDown(): void
    {
        $this->resetBootAssets(self::SLUG);
        $this->cleanupBootBuild();
    }

    #[Test]
    public function invokeRendersBootMountPoint(): void
    {
        $html = (new BootTestAdminPage(''))();

        self::assertStringContainsString('<div id="boot-test-page-app" class="boot-layout-container"></div>', $html);
        // Notices outside the app are hidden, the app itself is not.
        self::assertStringContainsString('#wpbody-content > div:not(#boot-test-page-app)', $html);
    }

    #[Test]
    public function mountIdDerivesFromSlug(): void
    {
        self::assertSame('boot-test-page-app', (new BootTestAdminPage(''))->getMountId());
    }

    #[Test]
    public function enqueueRegistersRoutesAndStartsBoot(): void
    {
        $build = $this->createBootBuild(self::SLUG, [
            ['name' => 'home', 'path' => '/', 'page' => self::SLUG, 'content' => ['wp-components', 'wp-api-fetch']],
            ['name' => 'detail', 'path' => '/detail', 'page' => self::SLUG, 'content' => ['wp-date'], 'route' => true],
        ]);

        $this->enqueue(new BootTestAdminPage($build));

        $modules = self::registeredScriptModules();
        self::assertArrayHasKey('boot-test-page/routes/home/content', $modules);
        self::assertArrayHasKey('boot-test-page/routes/detail/content', $modules);
        self::assertArrayHasKey('boot-test-page/routes/detail/route', $modules);
        self::assertStringEndsWith('routes/home/content.min.js', $modules['boot-test-page/routes/home/content']['src']);
        self::assertSame('content-home', $modules['boot-test-page/routes/home/content']['version']);

        // The loader pulls boot and route hooks in statically, content lazily.
        self::assertSame([
            ['id' => '@wordpress/boot', 'import' => 'static'],
            ['id' => 'boot-test-page/routes/home/content', 'import' => 'dynamic'],
            ['id' => 'boot-test-page/routes/detail/content', 'import' => 'dynamic'],
            ['id' => 'boot-test-page/routes/detail/route', 'import' => 'static'],
        ], array_map(
            static fn(array $dep): array => ['id' => $dep['id'], 'import' => $dep['import']],
            $modules[self::SLUG]['dependencies'],
        ));
        self::assertStringEndsWith('pages/boot-test-page/loader.js', $modules[self::SLUG]['src']);
        self::assertContains(self::SLUG, self::queuedScriptModules());

        self::assertTrue(wp_script_is('boot-test-page-boot', 'enqueued'));
        self::assertTrue(wp_style_is('boot-test-page-boot', 'enqueued'));

        $script = wp_scripts()->query('boot-test-page-boot');
        self::assertInstanceOf(\_WP_Dependency::class, $script);
        // Classic globals the route bundles need are loaded before boot.
        foreach (['wp-components', 'wp-api-fetch', 'wp-date', 'wp-theme'] as $handle) {
            self::assertContains($handle, $script->deps);
        }

        $inline = implode("\n", $script->extra['after'] ?? []);
        self::assertStringContainsString('initSinglePage', $inline);
        self::assertStringContainsString('"boot-test-page-app"', $inline);
        self::assertStringContainsString('{"path":"/","content_module":"boot-test-page/routes/home/content"}', $inline);
        self::assertStringContainsString(
            '{"path":"/detail","content_module":"boot-test-page/routes/detail/content","route_module":"boot-test-page/routes/detail/route"}',
            $inline,
        );
    }

    #[Test]
    public function enqueueSkipsRoutesOfOtherPages(): void
    {
        $build = $this->createBootBuild(self::SLUG, [
            ['name' => 'home', 'path' => '/', 'page' => self::SLUG, 'content' => []],
            ['name' => 'foreign', 'path' => '/', 'page' => 'another-page', 'content' => []],
        ]);

        $this->enqueue(new BootTestAdminPage($build));

        self::assertArrayHasKey('boot-test-page/routes/home/content', self::registeredScriptModules());
        self::assertArrayNotHasKey('boot-test-page/routes/foreign/content', self::registeredScriptModules());
    }

    #[Test]
    public function enqueueSetsScriptModuleTranslations(): void
    {
        $build = $this->createBootBuild(self::SLUG, [
            ['name' => 'home', 'path' => '/', 'page' => self::SLUG, 'content' => []],
        ]);

        $this->enqueue(new BootTestAdminPage($build));

        $module = self::registeredScriptModules()['boot-test-page/routes/home/content'];
        self::assertSame('boot-test', $module['textdomain'] ?? null);
        self::assertSame(\dirname($build) . '/languages', $module['translations_path'] ?? null);
    }

    #[Test]
    public function enqueueDoesNothingWithoutBuild(): void
    {
        $this->enqueue(new BootTestAdminPage(sys_get_temp_dir() . '/wppack-boot-missing-' . uniqid()));

        self::assertFalse(wp_script_is('boot-test-page-boot', 'registered'));
        self::assertNotContains(self::SLUG, self::queuedScriptModules());
    }

    #[Test]
    public function enqueueDoesNothingWhenNoRouteBelongsToPage(): void
    {
        $build = $this->createBootBuild(self::SLUG, [
            ['name' => 'foreign', 'path' => '/', 'page' => 'another-page', 'content' => []],
        ]);

        $this->enqueue(new BootTestAdminPage($build));

        self::assertFalse(wp_script_is('boot-test-page-boot', 'registered'));
        self::assertNotContains(self::SLUG, self::queuedScriptModules());
    }

    #[Test]
    public function scriptDataIsExposedOnLoaderModule(): void
    {
        $build = $this->createBootBuild(self::SLUG, [
            ['name' => 'home', 'path' => '/', 'page' => self::SLUG, 'content' => []],
        ]);

        $page = new BootTestAdminPage($build);
        $page->scriptData = ['bridges' => ['cloudwatch']];
        $this->enqueue($page);

        self::assertSame(['bridges' => ['cloudwatch']], apply_filters('script_module_data_' . self::SLUG, []));
    }

    #[Test]
    public function emptyScriptDataAddsNoFilter(): void
    {
        $build = $this->createBootBuild(self::SLUG, [
            ['name' => 'home', 'path' => '/', 'page' => self::SLUG, 'content' => []],
        ]);

        $this->enqueue(new BootTestAdminPage($build));

        self::assertFalse(has_filter('script_module_data_' . self::SLUG));
    }

    #[Test]
    public function preloadPathsAreEmbeddedInApiFetch(): void
    {
        $build = $this->createBootBuild(self::SLUG, [
            ['name' => 'home', 'path' => '/', 'page' => self::SLUG, 'content' => []],
        ]);

        $page = new BootTestAdminPage($build);
        $page->preloadPaths = ['/'];
        $this->enqueue($page);

        $apiFetch = wp_scripts()->query('wp-api-fetch');
        self::assertInstanceOf(\_WP_Dependency::class, $apiFetch);
        $inline = implode("\n", $apiFetch->extra['after'] ?? []);
        self::assertStringContainsString('createPreloadingMiddleware', $inline);
        self::assertStringContainsString('"/"', $inline);
    }

    #[Test]
    public function noPreloadPathsLeavesApiFetchUntouched(): void
    {
        $build = $this->createBootBuild(self::SLUG, [
            ['name' => 'home', 'path' => '/', 'page' => self::SLUG, 'content' => []],
        ]);

        $this->enqueue(new BootTestAdminPage($build));

        $apiFetch = wp_scripts()->query('wp-api-fetch');
        self::assertInstanceOf(\_WP_Dependency::class, $apiFetch);
        self::assertStringNotContainsString('createPreloadingMiddleware', implode("\n", $apiFetch->extra['after'] ?? []));
    }

    #[Test]
    public function enqueueAddsTheDataViewsTranslationsOfCore(): void
    {
        $translate = static fn(mixed $translations, string|false $file, string $handle): mixed => $handle === 'wp-edit-site'
            ? '{"locale_data":{"messages":{"":{},"No results":["Nichts gefunden"]}}}'
            : $translations;
        add_filter('pre_load_script_translations', $translate, 10, 3);

        try {
            $this->enqueue(new BootTestAdminPage($this->createBootBuild(self::SLUG, [
                ['name' => 'home', 'path' => '/', 'page' => self::SLUG, 'content' => []],
            ])));
        } finally {
            remove_filter('pre_load_script_translations', $translate);
        }

        $inline = $this->bootInlineScript();
        self::assertStringContainsString('"Nichts gefunden"', $inline);
        // Before the screen starts: it reads the texts as it renders
        self::assertLessThan(strpos($inline, 'initSinglePage'), strpos($inline, 'setLocaleData'));
    }

    #[Test]
    public function enqueueAddsNoTranslationsWithoutThoseOfCore(): void
    {
        $this->enqueue(new BootTestAdminPage($this->createBootBuild(self::SLUG, [
            ['name' => 'home', 'path' => '/', 'page' => self::SLUG, 'content' => []],
        ])));

        self::assertStringNotContainsString('setLocaleData', $this->bootInlineScript());
    }

    private function bootInlineScript(): string
    {
        $script = wp_scripts()->query(self::SLUG . '-boot');
        self::assertInstanceOf(\_WP_Dependency::class, $script);

        return implode("\n", array_filter($script->extra['after'] ?? [], is_string(...)));
    }

    #[Test]
    public function registersEnqueueHookThroughRegistry(): void
    {
        self::assertTrue((new BootTestAdminPage(''))->hasEnqueueOverride());
    }

    private function enqueue(AbstractBootAdminPage $page): void
    {
        (new \ReflectionMethod($page, 'enqueue'))->invoke($page);
    }
}

#[AsAdminPage(slug: 'boot-test-page', label: 'Boot Test', textDomain: 'boot-test')]
final class BootTestAdminPage extends AbstractBootAdminPage
{
    /** @var array<string, mixed> */
    public array $scriptData = [];

    /** @var list<string|array{0: string, 1: string}> */
    public array $preloadPaths = [];

    public function __construct(private readonly string $buildDirectory)
    {
        parent::__construct();
    }

    protected function getBuildDirectory(): string
    {
        return $this->buildDirectory;
    }

    protected function getScriptData(): array
    {
        return $this->scriptData;
    }

    protected function getPreloadPaths(): array
    {
        return $this->preloadPaths;
    }
}
