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

namespace WPPack\Component\Database\Bridge\Sqlite;

/**
 * The functions of a point, as plugins of maps use them. A point is stored
 * as its text, POINT(35.6 139.7).
 *
 * @internal
 */
final class PointFunctions
{
    /** Without the prefix that MySQL 8 has: ST_. */
    public const NAMES = ['GEOMFROMTEXT', 'POINTFROMTEXT', 'ASTEXT', 'X', 'Y'];

    private const POINT = '/^\s*POINT\s*\(\s*([-+]?[\d.]+(?:e[-+]?\d+)?)\s+([-+]?[\d.]+(?:e[-+]?\d+)?)\s*\)\s*$/i';

    public static function register(\Pdo\Sqlite $pdo): void
    {
        $functions = [
            'GEOMFROMTEXT' => self::read(...),
            'POINTFROMTEXT' => self::read(...),
            'ASTEXT' => static fn(?string $point): ?string => $point,
            'X' => static fn(?string $point): ?float => self::coordinate($point, 1),
            'Y' => static fn(?string $point): ?float => self::coordinate($point, 2),
        ];
        foreach ($functions as $name => $function) {
            $pdo->createFunction('ST_' . $name, $function, 1);
            $pdo->createFunction($name, $function, 1);
        }
    }

    private static function read(?string $text): ?string
    {
        return match (true) {
            $text === null => null,
            preg_match(self::POINT, $text, $m) === 1 => \sprintf('POINT(%s %s)', $m[1], $m[2]),
            default => throw new \InvalidArgumentException('Only points are supported on SQLite without the SpatiaLite extension.'),
        };
    }

    private static function coordinate(?string $point, int $number): ?float
    {
        return $point !== null && preg_match(self::POINT, $point, $m) === 1 ? (float) $m[$number] : null;
    }
}
