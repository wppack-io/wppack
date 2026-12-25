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

/**
 * Stands in for the classes of All-in-One WP Migration that the client needs.
 */
abstract class Ai1wm_Database
{
    /** @var \wpdb */
    protected $wpdb;

    public function __construct(\wpdb $wpdb)
    {
        $this->wpdb = $wpdb;
    }

    /**
     * @param string $table_name
     *
     * @return string|null
     */
    protected function get_create_table($table_name)
    {
        $result = $this->query("SHOW CREATE TABLE `$table_name`");

        return $this->fetch_row($result)[1] ?? null;
    }

    /**
     * @param string $table_name
     *
     * @return bool
     */
    abstract public function has_auto_increment($table_name);

    /**
     * @param string $input
     *
     * @return mixed
     */
    abstract public function query($input);

    /**
     * @param string $input
     *
     * @return string
     */
    public function escape($input)
    {
        return $input;
    }

    /**
     * @param mixed $result
     *
     * @return mixed
     */
    abstract public function fetch_row(&$result);
}

final class Ai1wm_Database_Utility
{
    /** @var Ai1wm_Database|null */
    public static $client;

    /**
     * @param Ai1wm_Database $client
     *
     * @return void
     */
    public static function set_client($client)
    {
        self::$client = $client;
    }
}
