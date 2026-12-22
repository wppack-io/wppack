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

namespace WPPack\Component\Database\Sql;

/**
 * String literals as MySQL reads and writes them. SQL is written in this form
 * whatever the engine is, and a translator turns it into that of the engine.
 */
final class MySQLStringLiteral
{
    private const ESCAPES = [
        '0' => "\0", 'b' => "\x08", 'n' => "\n", 'r' => "\r", 't' => "\t", 'Z' => "\x1a",
        // Both stay as they are, for LIKE.
        '%' => '\\%', '_' => '\\_',
    ];

    /**
     * The value of a literal, given with its quotes.
     */
    public static function decode(string $literal): string
    {
        $quote = $literal[0] ?? "'";

        return (string) preg_replace_callback(
            '/\\\\(.)|' . $quote . $quote . '/s',
            static fn(array $m): string => isset($m[1]) ? self::ESCAPES[$m[1]] ?? $m[1] : $quote,
            substr($literal, 1, -1),
        );
    }

    /**
     * Escapes a value for use between quotes of either kind, as
     * mysqli_real_escape_string() does.
     */
    public static function escape(string $value): string
    {
        return strtr($value, ['\\' => '\\\\', "'" => "\\'", '"' => '\\"', "\0" => '\\0', "\n" => '\\n', "\r" => '\\r', "\x1a" => '\\Z']);
    }
}
