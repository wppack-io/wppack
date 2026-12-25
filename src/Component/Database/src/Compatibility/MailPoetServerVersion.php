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
final class MailPoetServerVersion
{
    private const CALLER = 'MailPoet\Doctrine\WPDB\\';

    /**
     * @param string $version the version of MySQL that the other engines stand in for
     *
     * @return string|null null when the caller of $wpdb->db_server_info() is not MailPoet
     */
    public static function get(string $version): ?string
    {
        // This method, db_server_info() and its caller
        $caller = debug_backtrace(\DEBUG_BACKTRACE_IGNORE_ARGS, 3)[2]['class'] ?? '';

        return str_starts_with($caller, self::CALLER) ? $version : null;
    }
}
