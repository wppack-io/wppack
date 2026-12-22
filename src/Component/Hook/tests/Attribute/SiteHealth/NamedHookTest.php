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

namespace WPPack\Component\Hook\Tests\Attribute\SiteHealth;

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use WPPack\Component\Hook\Attribute\Action;
use WPPack\Component\Hook\Attribute\Filter;
use WPPack\Component\Hook\Attribute\SiteHealth\Action\SiteHealthScheduledCheckAction;
use WPPack\Component\Hook\Attribute\SiteHealth\Filter\SiteHealthDebugInfoFilter;
use WPPack\Component\Hook\Attribute\SiteHealth\Filter\SiteHealthNavigationTabsFilter;
use WPPack\Component\Hook\Attribute\SiteHealth\Filter\SiteHealthTestsFilter;
use WPPack\Component\Hook\Hook;
use WPPack\Component\Hook\HookType;

final class NamedHookTest extends TestCase
{
    #[Test]
    public function siteHealthScheduledCheckActionHasCorrectHookName(): void
    {
        $action = new SiteHealthScheduledCheckAction();

        self::assertSame('wp_site_health_scheduled_check', $action->hook);
    }

    #[Test]
    public function siteHealthDebugInfoFilterHasCorrectHookName(): void
    {
        $filter = new SiteHealthDebugInfoFilter();

        self::assertSame('debug_information', $filter->hook);
    }

    #[Test]
    public function siteHealthNavigationTabsFilterHasCorrectHookName(): void
    {
        $filter = new SiteHealthNavigationTabsFilter();

        self::assertSame('site_health_navigation_tabs', $filter->hook);
    }

    #[Test]
    public function siteHealthTestsFilterHasCorrectHookName(): void
    {
        $filter = new SiteHealthTestsFilter();

        self::assertSame('site_status_tests', $filter->hook);
    }

    #[Test]
    public function allActionsExtendAction(): void
    {
        self::assertInstanceOf(Action::class, new SiteHealthScheduledCheckAction());
    }

    #[Test]
    public function allFiltersExtendFilter(): void
    {
        self::assertInstanceOf(Filter::class, new SiteHealthDebugInfoFilter());
        self::assertInstanceOf(Filter::class, new SiteHealthNavigationTabsFilter());
        self::assertInstanceOf(Filter::class, new SiteHealthTestsFilter());
    }

    #[Test]
    public function namedHooksAreDetectedByIsInstanceof(): void
    {
        $class = new class {
            #[SiteHealthScheduledCheckAction]
            public function onCheckComplete(): void {}

            #[SiteHealthTestsFilter(priority: 5)]
            public function onTests(): void {}
        };

        $actionMethod = new \ReflectionMethod($class, 'onCheckComplete');
        $attributes = $actionMethod->getAttributes(Hook::class, \ReflectionAttribute::IS_INSTANCEOF);
        self::assertCount(1, $attributes);
        self::assertSame('wp_site_health_scheduled_check', $attributes[0]->newInstance()->hook);

        $filterMethod = new \ReflectionMethod($class, 'onTests');
        $attributes = $filterMethod->getAttributes(Hook::class, \ReflectionAttribute::IS_INSTANCEOF);
        self::assertCount(1, $attributes);
        self::assertSame('site_status_tests', $attributes[0]->newInstance()->hook);
        self::assertSame(5, $attributes[0]->newInstance()->priority);
    }
}
