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

namespace WPPack\Component\Database\Compatibility;

/**
 * Loads what single plugins need to run on an engine other than MySQL, and
 * only for the plugins that are active.
 *
 * @internal
 */
final class PluginCompatibility
{
    /** The class of each plugin, by the directory of the plugin. It adds its own hooks. */
    private const PLUGINS = [
        'all-in-one-wp-migration' => AllInOneMigration::class,
        'mailpoet' => MailPoet::class,
        'matomo' => Matomo::class,
        'wp-security-audit-log' => ActivityLog::class,
        'wp-security-audit-log-premium' => ActivityLog::class,
    ];

    /**
     * Called by db.php, before WordPress knows its plugins.
     */
    public static function register(): void
    {
        // Before the first plugin is loaded
        add_action('muplugins_loaded', self::loadActive(...));
        // A plugin that is being activated is not among the active ones yet
        add_action('activate_plugin', self::load(...));
    }

    private static function loadActive(): void
    {
        if (wp_installing()) {
            return;
        }

        $plugins = (array) get_option('active_plugins', []);
        if (is_multisite()) {
            $plugins = [...$plugins, ...array_keys((array) get_site_option('active_sitewide_plugins', []))];
        }

        array_map(self::load(...), $plugins);
    }

    /**
     * @param string $plugin the file of the plugin, from the directory of the plugins
     */
    private static function load(string $plugin): void
    {
        $class = self::PLUGINS[\dirname($plugin)] ?? null;
        if ($class !== null) {
            $class::register();
        }
    }
}
