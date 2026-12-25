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

namespace WPPack\Component\Database\Translator;

/**
 * What a translator asks of its driver where one SQL statement cannot do it,
 * written as a statement: a translation is a list of these.
 *
 * @internal
 */
final class DriverInstruction
{
    private static ?string $marker = null;

    /**
     * @param array<array-key, mixed> $arguments
     * @param bool                    $hasParameters whether the driver needs the parameters of the statement,
     *                                               which are only passed along with one that has a "?"
     */
    public static function encode(string $type, array $arguments, bool $hasParameters = false): string
    {
        return self::prefix($type) . ($hasParameters ? '? ' : '') . json_encode($arguments, \JSON_THROW_ON_ERROR | \JSON_UNESCAPED_UNICODE);
    }

    /**
     * @return array<array-key, mixed>|null null for any other statement
     */
    public static function decode(string $type, string $sql): ?array
    {
        $prefix = self::prefix($type);

        return str_starts_with($sql, $prefix)
            ? json_decode(ltrim(substr($sql, \strlen($prefix)), '? '), true, flags: \JSON_THROW_ON_ERROR)
            : null;
    }

    /**
     * Random per process, so that no SQL from outside is taken for one.
     */
    private static function prefix(string $type): string
    {
        self::$marker ??= bin2hex(random_bytes(16));

        return '/* _wppack_' . $type . '_' . self::$marker . ' */ ';
    }
}
