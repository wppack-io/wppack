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

namespace WPPack\Component\Database\Tests\Compatibility;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use WPPack\Component\Database\Compatibility\PluginCompatibility;

#[CoversClass(PluginCompatibility::class)]
final class PluginCompatibilityTest extends TestCase
{
    private const HOOKS = ['muplugins_loaded', 'activate_plugin', 'query', 'wppack_db_server_info', 'wppack_db_retry_query'];

    /** A statement that is rewritten for Matomo. */
    private const MATOMO_QUERY = 'SELECT IF((@secondunderscore := a) < 0, 1, @secondunderscore)';

    /** @var array<string, \WP_Hook> */
    private array $hooks;

    protected function setUp(): void
    {
        $this->hooks = $GLOBALS['wp_filter'];
        array_map(remove_all_filters(...), self::HOOKS);
        PluginCompatibility::register();
    }

    protected function tearDown(): void
    {
        $GLOBALS['wp_filter'] = $this->hooks;
        remove_all_filters('pre_option_active_plugins');
        remove_all_filters('pre_site_option_active_sitewide_plugins');
    }

    #[Test]
    public function nothingIsAddedForPluginsThatAreNotActive(): void
    {
        add_filter('pre_option_active_plugins', static fn(): array => ['hello.php', 'akismet/akismet.php']);
        do_action('muplugins_loaded');

        // wpdb has a filter of its own on this hook
        self::assertSame(self::MATOMO_QUERY, apply_filters('query', self::MATOMO_QUERY));
        self::assertFalse(has_filter('wppack_db_server_info'));
        self::assertFalse(has_filter('wppack_db_retry_query'));
    }

    #[Test]
    public function onlyTheActivePluginIsLoaded(): void
    {
        add_filter('pre_option_active_plugins', static fn(): array => ['matomo/matomo.php']);
        do_action('muplugins_loaded');

        self::assertNotSame(self::MATOMO_QUERY, apply_filters('query', self::MATOMO_QUERY));
        self::assertFalse(has_filter('wppack_db_server_info'));
        self::assertFalse(has_filter('wppack_db_retry_query'));
    }

    #[Test]
    public function aPluginOfTheNetworkIsLoaded(): void
    {
        if (!is_multisite()) {
            self::markTestSkipped('Requires a multisite.');
        }

        add_filter('pre_site_option_active_sitewide_plugins', static fn(): array => ['mailpoet/mailpoet.php' => 1]);
        do_action('muplugins_loaded');

        self::assertTrue(has_filter('wppack_db_server_info'));
    }

    #[Test]
    public function aPluginIsLoadedWhileItIsActivated(): void
    {
        do_action('activate_plugin', 'wp-security-audit-log/wp-security-audit-log.php', false);

        self::assertTrue(has_filter('wppack_db_retry_query'));
    }
}
