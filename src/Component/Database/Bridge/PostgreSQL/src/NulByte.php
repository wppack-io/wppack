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
 * NUL bytes in text, which PostgreSQL cannot hold and MySQL can. PHP writes
 * them into a serialized object, around the names of its private and protected
 * properties, and cannot read the object without them.
 *
 * A NUL byte is stored as U+FDD0 and "0". Unicode reserves U+FDD0 for use
 * inside a program, but a visitor can still send it: it is stored as U+FDD0
 * and "1", so that every text is read as it was written.
 *
 * @internal
 */
final class NulByte
{
    private const STORED = ["\0" => "\u{FDD0}0", "\u{FDD0}" => "\u{FDD0}1"];
    private const READ = ["\u{FDD0}0" => "\0", "\u{FDD0}1" => "\u{FDD0}"];

    public static function encode(string $value): string
    {
        return strtr($value, self::STORED);
    }

    public static function decode(string $value): string
    {
        return strtr($value, self::READ);
    }
}
