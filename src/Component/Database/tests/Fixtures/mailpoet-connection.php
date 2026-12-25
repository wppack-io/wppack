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

namespace MailPoet\Doctrine\WPDB;

/**
 * As the class of MailPoet that reads the version.
 */
final class Connection
{
    public static function getServerVersion(\wpdb $wpdb): string
    {
        return $wpdb->db_server_info();
    }
}
