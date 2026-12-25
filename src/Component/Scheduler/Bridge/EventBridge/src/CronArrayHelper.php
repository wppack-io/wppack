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

namespace WPPack\Component\Scheduler\Bridge\EventBridge;

/**
 * Changes the events of WP-Cron, which WordPress keeps in one option.
 *
 * WordPress and any number of Lambda functions change it at the same time, and
 * each has a copy of its own in memory. A change is made to what is stored, and
 * made again when something else was faster.
 *
 * @phpstan-type Event array{schedule: string|false, args: array<mixed>, interval?: int<0, max>, failed?: int}
 * @phpstan-type Events array<int, array<string, array<string, Event>>>
 */
final class CronArrayHelper
{
    private const ATTEMPTS = 50;

    /**
     * What tells the events of a hook apart.
     *
     * @param array<mixed> $args
     */
    public static function key(array $args): string
    {
        return md5(serialize($args));
    }

    /**
     * The events as they are in the database, not as this process has them in
     * its cache.
     *
     * @return Events
     */
    public static function stored(): array
    {
        global $wpdb;

        $stored = $wpdb->get_var("SELECT option_value FROM {$wpdb->options} WHERE option_name = 'cron'");
        if ($stored === null && $wpdb->last_error !== '') {
            throw new \RuntimeException('The events of WP-Cron could not be read: ' . $wpdb->last_error);
        }

        $crons = \is_string($stored) ? maybe_unserialize($stored) : null;
        if (!\is_array($crons) || !isset($crons['version'])) {
            return _get_cron_array();
        }
        unset($crons['version']);

        return $crons;
    }

    /**
     * @param callable(Events): Events $change may be called more than once
     *
     * @return bool false when it could not be saved
     */
    public static function update(callable $change): bool
    {
        global $wpdb;

        for ($attempt = 0; $attempt < self::ATTEMPTS; ++$attempt) {
            $stored = $wpdb->get_var("SELECT option_value FROM {$wpdb->options} WHERE option_name = 'cron'");
            $crons = \is_string($stored) ? maybe_unserialize($stored) : null;
            if (!\is_array($crons) || !isset($crons['version'])) {
                // Not there yet, or of an old version, which WordPress updates
                self::forget();

                return _set_cron_array(self::sorted($change(_get_cron_array()))) === true;
            }

            unset($crons['version']);
            $changed = $change($crons);
            if ($changed === $crons) {
                return true;
            }

            $value = serialize(self::sorted($changed) + ['version' => 2]);
            $rows = $wpdb->query($wpdb->prepare(
                "UPDATE {$wpdb->options} SET option_value = %s WHERE option_name = 'cron' AND option_value = %s",
                $value,
                $stored,
            ));
            if ($rows === false) {
                return false;
            }
            if ($rows > 0) {
                self::forget();

                return true;
            }

            usleep(random_int(1000, 20000));
        }

        return false;
    }

    /**
     * @param array<mixed> $args
     */
    public static function addEntry(int $timestamp, string $hook, array $args, string|false $schedule, int $interval): bool
    {
        $entry = ['schedule' => $schedule, 'args' => $args];
        if ($schedule !== false && $interval > 0) {
            $entry['interval'] = $interval;
        }

        return self::update(static function (array $crons) use ($timestamp, $hook, $args, $entry): array {
            $crons[$timestamp][$hook][self::key($args)] = $entry;

            return $crons;
        });
    }

    /**
     * @param array<mixed> $args
     */
    public static function removeEntry(int $timestamp, string $hook, array $args): bool
    {
        return self::update(static fn(array $crons): array => self::without($crons, $timestamp, $hook, self::key($args)));
    }

    /**
     * @param Events $crons
     *
     * @return Events
     */
    public static function without(array $crons, int $timestamp, string $hook, string $key): array
    {
        unset($crons[$timestamp][$hook][$key]);
        if (($crons[$timestamp][$hook] ?? null) === []) {
            unset($crons[$timestamp][$hook]);
        }
        if (($crons[$timestamp] ?? null) === []) {
            unset($crons[$timestamp]);
        }

        return $crons;
    }

    /**
     * @param Events $crons
     *
     * @return int|null the time that a recurring event is next to run
     */
    public static function findRecurring(array $crons, string $hook, string $key): ?int
    {
        foreach ($crons as $timestamp => $hooks) {
            if (($hooks[$hook][$key]['schedule'] ?? false) !== false) {
                return $timestamp;
            }
        }

        return null;
    }

    /**
     * Look up the schedule name for a specific event in the cron array.
     *
     * @param array<mixed> $args
     */
    public static function getScheduleName(int $timestamp, string $hook, array $args): string|false
    {
        return _get_cron_array()[$timestamp][$hook][self::key($args)]['schedule'] ?? false;
    }

    /**
     * @param Events $crons
     *
     * @return Events
     */
    private static function sorted(array $crons): array
    {
        ksort($crons, \SORT_NUMERIC);

        return $crons;
    }

    /**
     * The option was not changed by update_option(), which would do this.
     */
    private static function forget(): void
    {
        wp_cache_delete('cron', 'options');
        wp_cache_delete('alloptions', 'options');
    }
}
