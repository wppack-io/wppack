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

namespace WPPack\Plugin\EventBridgeSchedulerPlugin\Tests\Admin;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use WPPack\Component\Admin\Tests\Fixtures\BootBuildFixtureTrait;
use WPPack\Plugin\EventBridgeSchedulerPlugin\Admin\ScheduledEventsPage;
use WPPack\Plugin\EventBridgeSchedulerPlugin\Admin\SchedulerSettingsPage;

#[CoversClass(ScheduledEventsPage::class)]
#[CoversClass(SchedulerSettingsPage::class)]
final class SchedulerPagesTest extends TestCase
{
    use BootBuildFixtureTrait;

    private const PAGES = ['settings' => SchedulerSettingsPage::class, 'events' => ScheduledEventsPage::class];

    protected function tearDown(): void
    {
        $this->resetBootAssets('wppack-scheduler');
        $this->resetBootAssets('wppack-scheduled-events');
        $this->cleanupBootBuild();
    }

    #[Test]
    public function pagesLoadTheirRoute(): void
    {
        foreach (self::PAGES as $route => $class) {
            $page = new $class();
            self::assertStringContainsString("<div id=\"{$page->slug}-app\"", $page());

            $build = $this->createBootBuild($page->slug, [['name' => $route, 'path' => '/', 'page' => $page->slug, 'content' => []]]);
            $page->setPluginFile(\dirname($build) . '/wppack-eventbridge-scheduler.php');
            (new \ReflectionMethod($page, 'enqueue'))->invoke($page);

            self::assertArrayHasKey("{$page->slug}/routes/{$route}/content", self::registeredScriptModules());
        }
    }

    #[Test]
    public function shippedBuildMatchesThePages(): void
    {
        $root = \dirname(__DIR__, 2);
        /** @var list<array{name: string, path: string, page: string}> $registry */
        $registry = require $root . '/build/routes/registry.php';

        self::assertEqualsCanonicalizing(
            [['settings', '/', 'wppack-scheduler'], ['events', '/', 'wppack-scheduled-events']],
            array_map(static fn(array $route): array => [$route['name'], $route['path'], $route['page']], $registry),
        );
        foreach (self::PAGES as $route => $class) {
            self::assertFileExists($root . '/build/pages/' . (new $class())->slug . '/loader.js');
            self::assertFileExists("{$root}/build/routes/{$route}/content.min.js");
            self::assertFileExists(\sprintf('%s/languages/wppack-scheduler-ja-%s.json', $root, md5("build/routes/{$route}/content.js")));
        }
    }
}
