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

namespace Piwik;

/**
 * Stands in for the configuration of Matomo.
 */
final class Config
{
    /** @var array<string, int> */
    public array $General = ['enable_segments_cache' => 1, 'other' => 2];

    private static ?self $instance = null;

    public static function getInstance(): self
    {
        return self::$instance ??= new self();
    }
}
