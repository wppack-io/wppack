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
 * MailPoet hands $wpdb->db_server_info() to Doctrine as the version of the
 * server, and stops the site when it is none.
 *
 * @internal
 */
final class MailPoet
{
    private const CALLER = 'MailPoet\Doctrine\WPDB\\';

    public static function register(): void
    {
        add_filter('wppack_db_server_info', self::serverInfo(...), 10, 2);
    }

    /**
     * Gives MailPoet the version of MySQL that the engine stands in for. Other
     * callers of $wpdb->db_server_info() get the engine.
     */
    private static function serverInfo(string $info, \wpdb $wpdb): string
    {
        $frames = debug_backtrace(\DEBUG_BACKTRACE_IGNORE_ARGS, 10);
        $caller = array_search('db_server_info', array_column($frames, 'function'), true);

        return $caller !== false && str_starts_with($frames[$caller + 1]['class'] ?? '', self::CALLER)
            ? (string) $wpdb->db_version()
            : $info;
    }
}
