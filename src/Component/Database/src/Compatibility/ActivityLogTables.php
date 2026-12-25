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
 * WP Activity Log makes its tables when a statement fails with the error 1146
 * of MySQL, which it reads from the mysqli connection. Other engines have
 * neither, so its tables are made here.
 *
 * @internal
 */
final class ActivityLogTables
{
    /** What makes each table; the classes are only there while the plugin is active. */
    private const ENTITIES = [
        'wsal_occurrences' => 'WSAL\Entities\Occurrences_Entity',
        'wsal_metadata' => 'WSAL\Entities\Metadata_Entity',
    ];

    /**
     * @param string $error the message of the statement that failed
     *
     * @return bool whether the table that it lacked is there now
     */
    public static function create(string $error): bool
    {
        if (preg_match('/(?:no such table: |relation ")\w*(' . implode('|', array_keys(self::ENTITIES)) . ')\b/', $error, $m) !== 1) {
            return false;
        }

        $create = [self::ENTITIES[$m[1]], 'create_table'];

        return \is_callable($create) && $create() === true;
    }
}
