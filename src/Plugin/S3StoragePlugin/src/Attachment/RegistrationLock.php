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

namespace WPPack\Plugin\S3StoragePlugin\Attachment;

/**
 * A lock across requests and workers, held as a row in the options table of
 * the current site, as WP_Upgrader::create_lock() does: INSERT IGNORE on the
 * unique option_name either inserts the row, and takes the lock, or does
 * nothing.
 *
 * It makes looking up and inserting an attachment one step, so that the
 * polling request and the scan result handler, registering the same file at
 * the same time, do not create two attachments.
 */
class RegistrationLock
{
    private const OPTION_PREFIX = 'wppack_storage_lock_';

    /**
     * @param int $expiresAfter seconds after which a lock left by a process that died is taken over
     * @param int $waitFor      milliseconds to wait for a lock held by another process
     */
    public function __construct(
        private readonly int $expiresAfter = 60,
        private readonly int $waitFor = 10_000,
    ) {}

    /**
     * Runs $callback while holding the lock $name.
     *
     * @template T
     *
     * @param callable(): T $callback
     *
     * @return T
     *
     * @throws RegistrationLockTimeoutException if another process holds the lock for longer than the wait
     */
    public function run(string $name, callable $callback): mixed
    {
        $option = self::OPTION_PREFIX . md5($name);
        $deadline = microtime(true) + $this->waitFor / 1000;

        while (($held = $this->acquire($option)) === null) {
            if (microtime(true) >= $deadline) {
                throw new RegistrationLockTimeoutException(sprintf('Timed out waiting for the lock "%s".', $name));
            }

            usleep(50_000);
        }

        try {
            return $callback();
        } finally {
            // Only the lock this process holds: when it outlived its expiry,
            // another process may hold it now.
            $this->wpdb()->delete($this->wpdb()->options, ['option_name' => $option, 'option_value' => $held]);
        }
    }

    /**
     * @return string|null the value of the lock row this process now holds,
     *                     `{time}:{token}`; null when another process holds it
     */
    private function acquire(string $option): ?string
    {
        $wpdb = $this->wpdb();
        $now = time();
        $value = $now . ':' . bin2hex(random_bytes(8));

        $inserted = $wpdb->query($this->prepare(
            "INSERT IGNORE INTO `{$wpdb->options}` (`option_name`, `option_value`, `autoload`) VALUES (%s, %s, 'off')",
            $option,
            $value,
        ));

        if ($inserted === 1) {
            return $value;
        }

        $current = $wpdb->get_var($this->prepare(
            "SELECT `option_value` FROM `{$wpdb->options}` WHERE `option_name` = %s",
            $option,
        ));

        if (!\is_string($current) || preg_match('/^(\d+)(?::|$)/', $current, $m) !== 1 || (int) $m[1] > $now - $this->expiresAfter) {
            return null;
        }

        // Expired: only one of the processes that saw the same value takes it over.
        $taken = $wpdb->query($this->prepare(
            "UPDATE `{$wpdb->options}` SET `option_value` = %s WHERE `option_name` = %s AND `option_value` = %s",
            $value,
            $option,
            $current,
        ));

        return $taken === 1 ? $value : null;
    }

    private function prepare(string $query, string ...$args): string
    {
        $prepared = $this->wpdb()->prepare($query, ...$args);

        if ($prepared === null) {
            throw new \LogicException(sprintf('Could not prepare the query "%s".', $query));
        }

        return $prepared;
    }

    private function wpdb(): \wpdb
    {
        global $wpdb;

        if (!$wpdb instanceof \wpdb) {
            throw new \LogicException('The WordPress database is not loaded.');
        }

        return $wpdb;
    }
}
