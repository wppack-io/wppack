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

namespace WPPack\Plugin\EventBridgeSchedulerPlugin\Configuration;

/**
 * Tells a copy of the site from the site itself.
 *
 * A copy of the database, for staging for example, has the settings too. It
 * would change and delete the schedules of the original. So the address of the
 * site is kept with them, and the plugin does nothing at another address.
 */
final class Installation
{
    public const OPTION_NAME = 'wppack_scheduler_site';

    private static bool $isConsumer = false;

    /**
     * The address does not matter where messages are consumed: they come from
     * the queue of this installation, and a site can take its address from
     * the request, which there is none of.
     */
    public static function consume(): void
    {
        self::$isConsumer = true;
    }

    public static function isCopy(): bool
    {
        $recorded = self::recorded();

        return !self::$isConsumer && $recorded !== null && $recorded !== self::current();
    }

    public static function record(bool $replace = false): void
    {
        if ($replace || (!self::$isConsumer && self::recorded() === null)) {
            update_site_option(self::OPTION_NAME, self::current());
        }
    }

    public static function recorded(): ?string
    {
        $recorded = get_site_option(self::OPTION_NAME);

        return \is_string($recorded) && $recorded !== '' ? $recorded : null;
    }

    /**
     * Without the scheme, and not from home_url(), which plugins filter by
     * the language of the request.
     */
    public static function current(): string
    {
        $network = is_multisite() ? get_network() : null;
        $address = $network !== null ? $network->domain . $network->path : (string) get_option('home');

        return strtolower(rtrim((string) preg_replace('#^https?://#i', '', $address), '/'));
    }
}
