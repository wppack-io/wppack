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
 * The database client of All-in-One WP Migration, on $wpdb.
 *
 * A result is the list of its rows; statements that give none return false, as
 * those of mysqli do.
 *
 * @internal
 *
 * @property \wpdb $wpdb
 */
final class AllInOneMigrationDatabase extends \Ai1wm_Database
{
    public function has_auto_increment($table_name): bool
    {
        return stripos((string) $this->get_create_table($table_name), 'AUTO_INCREMENT') !== false;
    }

    /**
     * @return \ArrayIterator<int, array<mixed>>|false
     */
    public function query($input): \ArrayIterator|false
    {
        $isSelect = preg_match('/^\s*(?:SELECT|SHOW|DESCRIBE|EXPLAIN)\b/i', $input) === 1;
        $isDone = $this->wpdb->query($input) !== false;

        return $isSelect && $isDone
            ? new \ArrayIterator(array_map(get_object_vars(...), array_values($this->wpdb->last_result ?? [])))
            : false;
    }

    public function escape($input): string
    {
        return $this->wpdb->remove_placeholder_escape($this->wpdb->_real_escape($input));
    }

    /**
     * Tables are listed by patterns; with this, by ones that need no CAST in
     * SHOW TABLES.
     */
    protected function get_lower_case_table_names(): string
    {
        return '1';
    }

    /**
     * The plugin only looks for errors that are MySQL's own.
     */
    public function errno(): int
    {
        return 0;
    }

    public function error(): string
    {
        return $this->wpdb->last_error;
    }

    public function server_info(): string
    {
        return (string) $this->wpdb->db_version();
    }

    /**
     * @param \ArrayIterator<int, array<mixed>>|false $result
     *
     * @return array<mixed>|false
     */
    public function fetch_assoc(&$result): array|false
    {
        if ($result === false || !$result->valid()) {
            return false;
        }

        $row = $result->current();
        $result->next();

        return $row;
    }

    /**
     * @param \ArrayIterator<int, array<mixed>>|false $result
     *
     * @return list<mixed>|false
     */
    public function fetch_row(&$result): array|false
    {
        $row = $this->fetch_assoc($result);

        return $row === false ? false : array_values($row);
    }

    /**
     * @param \ArrayIterator<int, array<mixed>>|false $result
     */
    public function num_rows(&$result): int
    {
        return $result === false ? 0 : \count($result);
    }

    /**
     * @param \ArrayIterator<int, array<mixed>>|false $result
     *
     * @param-out false $result
     */
    public function free_result(&$result): bool
    {
        $result = false;

        return true;
    }
}
