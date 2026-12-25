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
 * Text that is written to a column of numbers or times. MySQL stores '' as 0
 * or the zero date, and '2.000000' as 2 in an integer column; PostgreSQL
 * refuses them.
 *
 * @internal
 */
final class NumericText
{
    private const DECIMAL = '/^\s*([-+]?\d*)\.(\d*)\s*$/';

    /**
     * @param string $type      the type of the column, as PostgreSQL names it
     * @param bool   $isWritten false for a value the column is compared to, which is not rounded
     */
    public static function encode(string $value, string $type, bool $isWritten = true): string
    {
        if ($value === '' && (str_starts_with($type, 'timestamp') || $type === 'date')) {
            return ZeroDate::encode($type === 'date' ? '0000-00-00' : '0000-00-00 00:00:00');
        }

        $isInteger = \in_array($type, ['smallint', 'integer', 'bigint'], true);
        if (!$isInteger && preg_match('/^(?:numeric|real|double precision)\b/', $type) !== 1) {
            return $value;
        }

        if ($value === '') {
            return '0';
        }

        if (!$isInteger || !is_numeric($value) || preg_match(self::DECIMAL, $value, $m) !== 1) {
            return $value;
        }

        if (trim($m[2], '0') === '') {
            return \in_array($m[1], ['', '-', '+'], true) ? '0' : $m[1];
        }

        return $isWritten ? \sprintf('%.0f', round((float) $value)) : $value;
    }

    /**
     * The number that a text starts with, or else 0.
     */
    public static function read(string $value, string $type): string
    {
        preg_match('/^\s*[-+]?(?:\d+\.?\d*|\.\d+)/', $value, $m);

        return self::encode(trim($m[0] ?? '0'), $type);
    }

    /**
     * Whether a value may need encode(), which takes the type of its column.
     */
    public static function isCandidate(mixed $value): bool
    {
        return \is_string($value) && ($value === '' || preg_match(self::DECIMAL, $value) === 1);
    }

    /**
     * @param array<int|string, mixed> $params
     *
     * @return array<int|string, mixed>
     */
    public static function encodeParameters(string $sql, array $params, ParameterTypes $types): array
    {
        if (!preg_match('/^\s*(INSERT|UPDATE)\b/i', $sql, $m) || !array_filter($params, self::isCandidate(...))) {
            return $params;
        }

        // What follows WHERE is compared, not written
        $written = strcasecmp($m[1], 'INSERT') === 0
            ? \count($params)
            : substr_count(preg_split('/\bWHERE\b/i', $sql, 2)[0] ?? '', '?');

        foreach ($types->of($sql) as $i => $type) {
            if (self::isCandidate($params[$i] ?? null)) {
                $params[$i] = self::encode((string) $params[$i], $type, $i < $written);
            }
        }

        return $params;
    }
}
