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
 * `SELECT STRAIGHT_JOIN a FROM b`, an order to the optimizer of MySQL that
 * the parser takes for a join.
 *
 * @internal
 */
final class OptimizerModifier
{
    public static function remove(string $sql): string
    {
        if (stripos($sql, 'STRAIGHT_JOIN') === false) {
            return $sql;
        }

        return LiteralMasker::apply($sql, static fn(string $masked): string => (string) preg_replace(
            '/\b(SELECT\s+(?:(?:DISTINCT|DISTINCTROW|ALL|HIGH_PRIORITY|SQL_\w+)\s+)*)STRAIGHT_JOIN\s+/i',
            '$1',
            $masked,
        ));
    }
}
