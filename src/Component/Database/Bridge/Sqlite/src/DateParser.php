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
 * STR_TO_DATE(text, format) as MySQL reads it.
 *
 * @internal
 */
final class DateParser
{
    /** The pattern of each part of a format, and what it gives. */
    private const PARTS = [
        'Y' => ['\d{4}', 'year'], 'y' => ['\d{1,2}', 'shortYear'], 'm' => ['\d{1,2}', 'month'], 'c' => ['\d{1,2}', 'month'], 'M' => ['[A-Za-z]+', 'monthName'],
        'b' => ['[A-Za-z]{3}', 'monthName'], 'd' => ['\d{1,2}', 'day'], 'e' => ['\d{1,2}', 'day'], 'D' => ['\d{1,2}(?:st|nd|rd|th)', 'day'],
        'H' => ['\d{1,2}', 'hour'], 'k' => ['\d{1,2}', 'hour'], 'h' => ['\d{1,2}', 'hour12'], 'I' => ['\d{1,2}', 'hour12'], 'l' => ['\d{1,2}', 'hour12'],
        'i' => ['\d{1,2}', 'minute'], 's' => ['\d{1,2}', 'second'], 'S' => ['\d{1,2}', 'second'], 'f' => ['\d{1,6}', 'fraction'], 'p' => ['[AaPp][Mm]', 'half'],
        'W' => ['[A-Za-z]+', 'weekday'], 'a' => ['[A-Za-z]{3}', 'weekday'],
    ];

    private const MONTHS = ['jan', 'feb', 'mar', 'apr', 'may', 'jun', 'jul', 'aug', 'sep', 'oct', 'nov', 'dec'];

    /**
     * @return string|null null when the text does not have the format, or is no time
     */
    public static function parse(?string $text, ?string $format): ?string
    {
        if ($text === null || $format === null) {
            return null;
        }

        $names = [];
        $format = strtr($format, ['%T' => '%H:%i:%s', '%r' => '%h:%i:%s %p']);
        $pattern = preg_replace_callback('/%(.)|(\s+)|([^%\s]+)/su', static function (array $m) use (&$names): string {
            if ($m[1] !== '') {
                [$part, $names[]] = self::PARTS[$m[1]] ?? [preg_quote($m[1], '/'), 'literal'];

                return '\s*(' . $part . ')';
            }

            return $m[2] !== '' ? '\s*' : '\s*' . preg_quote($m[3], '/');
        }, $format);
        if ($pattern === null || preg_match('/^' . $pattern . '/iu', $text, $m) !== 1) {
            return null;
        }

        $read = array_combine($names, \array_slice($m, 1));
        $year = isset($read['shortYear']) ? (int) $read['shortYear'] + ((int) $read['shortYear'] < 70 ? 2000 : 1900) : (int) ($read['year'] ?? 0);
        $name = isset($read['monthName']) ? array_search(strtolower(substr($read['monthName'], 0, 3)), self::MONTHS, true) : null;
        $month = $name !== null ? (int) $name + 1 : (int) ($read['month'] ?? 0);
        $day = (int) ($read['day'] ?? 0);
        $hour = isset($read['hour12']) ? (int) $read['hour12'] % 12 + (strcasecmp($read['half'] ?? 'AM', 'PM') === 0 ? 12 : 0) : (int) ($read['hour'] ?? 0);
        [$minute, $second] = [(int) ($read['minute'] ?? 0), (int) ($read['second'] ?? 0)];
        if ($name === false || $month > 12 || $day > 31 || $hour > 23 || $minute > 59 || $second > 59 || ($month > 0 && $day > 0 && !checkdate($month, $day, $year))) {
            return null;
        }

        $date = \sprintf('%04d-%02d-%02d', $year, $month, $day);
        $time = \sprintf('%02d:%02d:%02d', $hour, $minute, $second) . (isset($read['fraction']) ? '.' . str_pad($read['fraction'], 6, '0') : '');
        $hasTime = array_intersect_key($read, ['hour' => 1, 'hour12' => 1, 'minute' => 1, 'second' => 1, 'fraction' => 1]) !== [];
        $hasDate = array_intersect_key($read, ['year' => 1, 'shortYear' => 1, 'month' => 1, 'monthName' => 1, 'day' => 1]) !== [];

        return match (true) {
            $hasDate && $hasTime => $date . ' ' . $time,
            $hasTime => $time,
            default => $date,
        };
    }

    /**
     * TIMEDIFF(a, b), of two times or two dates with a time.
     */
    public static function difference(?string $to, ?string $from): ?string
    {
        $isTime = static fn(?string $time): bool => preg_match('/^-?\d{1,3}:/', (string) $time) === 1;
        $times = array_map(static fn(?string $time): int|false => match (true) {
            $time === null => false,
            $isTime($time) => self::secondsOf($time),
            default => strtotime($time . ' UTC'),
        }, [$to, $from]);
        // MySQL takes only two values of the same kind
        if (\in_array(false, $times, true) || $isTime($to) !== $isTime($from)) {
            return null;
        }

        $seconds = abs($times[0] - $times[1]);

        return \sprintf('%s%02d:%02d:%02d', $times[0] < $times[1] ? '-' : '', intdiv($seconds, 3600), intdiv($seconds, 60) % 60, $seconds % 60);
    }

    /**
     * A time of MySQL may be longer than a day, or negative.
     */
    private static function secondsOf(string $time): int
    {
        [$hours, $minutes, $seconds] = [...array_map(intval(...), explode(':', ltrim($time, '-'))), 0, 0];

        return (str_starts_with($time, '-') ? -1 : 1) * ($hours * 3600 + $minutes * 60 + $seconds);
    }
}
