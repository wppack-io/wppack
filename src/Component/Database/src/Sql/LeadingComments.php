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
 * Removes the comments and the white space that a statement begins with, so
 * that a check of its first keyword finds COMMIT after a comment that names
 * the caller, for example.
 */
final class LeadingComments
{
    public static function strip(string $sql): string
    {
        return (string) preg_replace('~^(?:\s+|/\*.*?\*/|(?:--|#)[^\n]*(?:\n|$))*~s', '', $sql);
    }
}
