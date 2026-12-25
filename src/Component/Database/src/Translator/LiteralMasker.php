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
 * Hides the strings, quoted names and comments of a MySQL query from a rewrite
 * that reads the query with regular expressions, so that the rewrite cannot
 * change them or be misled by them.
 *
 * Each one becomes a name in the same quotes, `'__wppack_q0__'`, so that a
 * pattern that steps over a string still does; a comment becomes a block
 * comment.
 */
final class LiteralMasker
{
    /**
     * @return array{string, array<string, string>} the query, and what each
     *                                              name stands for
     */
    public static function mask(string $sql): array
    {
        $prefix = '__wppack_q';
        while (str_contains($sql, $prefix)) {
            $prefix .= 'q';
        }

        $masks = [];
        $masked = preg_replace_callback(
            "~/\\*.*?\\*/|--(?:\\s|$)[^\\n]*|#[^\\n]*|'(?:[^'\\\\]++|''|\\\\.)*+'|\"(?:[^\"\\\\]++|\"\"|\\\\.)*+\"|`(?:[^`]++|``)*+`~s",
            static function (array $m) use (&$masks, $prefix): string {
                $name = $prefix . \count($masks) . '__';
                $text = $m[0];
                $quote = $text[0];
                if ($quote === "'" || $quote === '"' || $quote === '`') {
                    $masks[$quote . $name . $quote] = $text;

                    return $quote . $name . $quote;
                }

                // A comment to the end of the line keeps its end when a
                // rewrite puts SQL after it.
                $masks['/*' . $name . '*/'] = $text[0] === '/' ? $text : $text . "\n";

                return '/*' . $name . '*/';
            },
            $sql,
        );

        // Beyond what a pattern can read, the query is left as it is
        return $masked === null ? [$sql, []] : [$masked, $masks];
    }

    /**
     * @param array<string, string> $masks
     */
    public static function unmask(string $sql, array $masks): string
    {
        return $masks === [] ? $sql : strtr($sql, $masks);
    }

    /**
     * Applies a rewrite to the query with its strings, names and comments
     * hidden. The query comes back as it was when the rewrite leaves it.
     *
     * @param callable(string, array<string, string>): string $rewrite
     */
    public static function apply(string $sql, callable $rewrite): string
    {
        [$masked, $masks] = self::mask($sql);
        $rewritten = $rewrite($masked, $masks);

        return $rewritten === $masked ? $sql : self::unmask($rewritten, $masks);
    }
}
