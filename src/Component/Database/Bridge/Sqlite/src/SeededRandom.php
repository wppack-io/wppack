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
 * RAND(seed) with the numbers of MySQL: each statement starts its sequences
 * anew, and each call in it has one of its own.
 *
 * @internal
 */
final class SeededRandom
{
    private const MAX = 0x3FFFFFFF;

    /** @var array<string, array{int, int}> */
    private array $states = [];

    public function reset(): void
    {
        $this->states = [];
    }

    public function next(int $seed, int $call): float
    {
        $key = $call . ':' . $seed;
        $seed32 = $seed & 0xFFFFFFFF;
        [$a, $b] = $this->states[$key] ?? [
            (($seed32 * 0x10001 + 55555555) & 0xFFFFFFFF) % self::MAX,
            (($seed32 * 0x10000001) & 0xFFFFFFFF) % self::MAX,
        ];

        $a = ($a * 3 + $b) % self::MAX;
        $b = ($a + $b + 33) % self::MAX;
        $this->states[$key] = [$a, $b];

        return $a / self::MAX;
    }
}
