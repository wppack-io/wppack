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
 * All-in-One WP Migration reads and writes the database through the mysqli
 * connection of $wpdb. It takes another client, which goes through $wpdb.
 *
 * @internal
 */
final class AllInOneMigration
{
    public static function register(): void
    {
        // The plugin is loaded by then, also while it is being activated
        did_action('plugins_loaded') > 0 ? self::setClient() : add_action('plugins_loaded', self::setClient(...));
    }

    private static function setClient(): void
    {
        if (class_exists('Ai1wm_Database_Utility')) {
            \Ai1wm_Database_Utility::set_client(new AllInOneMigrationDatabase($GLOBALS['wpdb']));
        }
    }
}
