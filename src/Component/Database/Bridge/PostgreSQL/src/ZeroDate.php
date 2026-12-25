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

namespace WPPack\Component\Database\Bridge\PostgreSQL;

/**
 * The zero date of MySQL, which PostgreSQL does not have. It is stored as the
 * earliest date of the years that both have, in columns of text as well: the
 * value of a placeholder does not tell what column it is for.
 *
 * @internal
 */
final class ZeroDate
{
    public static function encode(string $value): string
    {
        return match ($value) {
            '0000-00-00 00:00:00' => '0001-01-01 00:00:00',
            '0000-00-00' => '0001-01-01',
            default => $value,
        };
    }

    public static function decode(string $value): string
    {
        return match ($value) {
            '0001-01-01 00:00:00' => '0000-00-00 00:00:00',
            '0001-01-01' => '0000-00-00',
            default => $value,
        };
    }
}
