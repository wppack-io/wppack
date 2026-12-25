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

namespace WSAL\Entities;

/**
 * What WP Activity Log makes its table with.
 */
final class Occurrences_Entity
{
    public static int $calls = 0;

    public static function create_table(): bool
    {
        global $wpdb;
        ++self::$calls;

        return $wpdb->query("CREATE TABLE {$wpdb->prefix}wsal_occurrences (id bigint NOT NULL AUTO_INCREMENT, alert_id bigint NOT NULL, PRIMARY KEY (id))") !== false;
    }
}
