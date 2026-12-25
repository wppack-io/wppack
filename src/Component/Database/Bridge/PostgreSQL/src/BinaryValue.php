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
 * Binary values of BYTEA columns. As text, PostgreSQL reads their
 * backslashes as escapes, and refuses bytes that are not UTF-8.
 *
 * @internal
 */
final class BinaryValue
{
    /**
     * @param array<int|string, mixed> $params
     *
     * @return array<int|string, mixed>
     */
    public static function encodeParameters(string $sql, array $params, ParameterTypes $types): array
    {
        if (!array_filter($params, self::isCandidate(...))) {
            return $params;
        }

        foreach ($types->of($sql) as $i => $type) {
            if ($type === 'bytea' && self::isCandidate($params[$i] ?? null)) {
                $params[$i] = '\x' . bin2hex((string) $params[$i]);
            }
        }

        return $params;
    }

    /**
     * Whether a value may need to be encoded, which takes the type of its column.
     */
    private static function isCandidate(mixed $value): bool
    {
        return \is_string($value) && (strpbrk($value, "\\\0") !== false || preg_match('//u', $value) !== 1);
    }
}
