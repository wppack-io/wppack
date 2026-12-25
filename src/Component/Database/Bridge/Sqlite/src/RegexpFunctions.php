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
 * REGEXP_REPLACE(), REGEXP_SUBSTR(), REGEXP_INSTR() and REGEXP_LIKE() of
 * MySQL 8, which SQLite does not have.
 *
 * The case is ignored, as by the _ci collations of WordPress's tables, unless
 * the match type says otherwise.
 *
 * @internal
 */
final class RegexpFunctions
{
    public static function register(\Pdo\Sqlite $pdo): void
    {
        $functions = [
            'REGEXP_REPLACE' => [self::replace(...), 3],
            'REGEXP_SUBSTR' => [self::substr(...), 2],
            'REGEXP_INSTR' => [self::instr(...), 2],
            'REGEXP_LIKE' => [self::like(...), 2],
        ];

        foreach ($functions as $name => [$function, $required]) {
            $pdo->createFunction($name, static function (mixed ...$args) use ($name, $function, $required): string|int|null {
                if (\count($args) < $required) {
                    throw new \InvalidArgumentException(\sprintf('Incorrect parameter count in the call to native function "%s".', $name));
                }

                return \in_array(null, $args, true) ? null : $function(...array_map(strval(...), $args));
            });
        }
    }

    private static function replace(string $text, string $pattern, string $replacement, string $position = '1', string $occurrence = '0', string $type = ''): string
    {
        $start = self::start($text, $position);
        $wanted = max(0, (int) $occurrence);
        $n = 0;

        return substr($text, 0, $start) . self::checked(@preg_replace_callback(
            self::pattern($pattern, $type),
            static function (array $match) use ($replacement, $wanted, &$n): string {
                return ++$n !== $wanted && $wanted !== 0
                    ? $match[0]
                    // $1 is a group, and a backslash takes what follows it as it is
                    : (string) preg_replace_callback('/\\\\(.)|\$(\d)/su', static fn(array $m): string => isset($m[2]) ? $match[(int) $m[2]] ?? '' : $m[1], $replacement);
            },
            substr($text, $start),
        ), $pattern);
    }

    private static function substr(string $text, string $pattern, string $position = '1', string $occurrence = '1', string $type = ''): ?string
    {
        return self::find($text, $pattern, $position, $occurrence, $type)[0] ?? null;
    }

    private static function instr(string $text, string $pattern, string $position = '1', string $occurrence = '1', string $end = '0', string $type = ''): int
    {
        $found = self::find($text, $pattern, $position, $occurrence, $type);

        return $found === null ? 0 : mb_strlen(substr($text, 0, $found[1] + ((int) $end === 1 ? \strlen($found[0]) : 0)), 'UTF-8') + 1;
    }

    private static function like(string $text, string $pattern, string $type = ''): int
    {
        return self::find($text, $pattern, '1', '1', $type) !== null ? 1 : 0;
    }

    /**
     * @return array{string, int}|null the text found, and the byte it starts at
     */
    private static function find(string $text, string $pattern, string $position, string $occurrence, string $type): ?array
    {
        self::checked(@preg_match_all(self::pattern($pattern, $type), $text, $matches, \PREG_OFFSET_CAPTURE, self::start($text, $position)), $pattern);

        return $matches[0][max(1, (int) $occurrence) - 1] ?? null;
    }

    /**
     * The byte at which the character of this number starts.
     */
    private static function start(string $text, string $position): int
    {
        return \strlen(mb_substr($text, 0, max(1, (int) $position) - 1, 'UTF-8'));
    }

    private static function pattern(string $pattern, string $type): string
    {
        $modifiers = 'u';
        // Of c and i the last one counts
        $modifiers .= (int) strrpos(' ' . $type, 'c') > (int) strrpos(' ' . $type, 'i') ? '' : 'i';
        $modifiers .= str_contains($type, 'm') ? 'm' : '';
        $modifiers .= str_contains($type, 'n') ? 's' : '';

        return "\x01" . $pattern . "\x01" . $modifiers;
    }

    /**
     * @template T
     *
     * @param T $result
     *
     * @return (T is false|null ? never : T)
     */
    private static function checked(mixed $result, string $pattern): mixed
    {
        if ($result === false || $result === null) {
            throw new \InvalidArgumentException(\sprintf('The regular expression "%s" could not be used: %s', $pattern, preg_last_error_msg()));
        }

        return $result;
    }
}
