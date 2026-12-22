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

namespace WPPack\Component\Scim\Patch;

use WPPack\Component\Scim\Exception\InvalidPatchException;

final class PathParser
{
    private function __construct() {}

    /**
     * Parse a SCIM attribute path into segments.
     *
     * Examples:
     *   "userName" → ["userName"]
     *   "name.givenName" → ["name", "givenName"]
     *   "urn:...:enterprise:2.0:User:department" → ["urn:...:enterprise:2.0:User", "department"]
     *   "urn:...:core:2.0:User:userName" → ["userName"]
     *   "emails[type eq \"work\"].value" → ["emails", "value"] (filter ignored for simplicity)
     *
     * @return list<string>
     */
    public static function parse(string $path): array
    {
        if ($path === '') {
            throw new InvalidPatchException('Empty attribute path.', 'invalidPath');
        }

        // Strip value filter expressions like [type eq "work"]
        $cleaned = preg_replace('/\[.*?\]/', '', $path);
        if ($cleaned === null || $cleaned === '') {
            throw new InvalidPatchException(sprintf('Invalid attribute path: "%s".', $path), 'invalidPath');
        }

        // The name of a schema holds dots itself, and ends with its resource type
        $schema = [];
        if (preg_match('/^(urn:.+:\d+\.\d+:[^:.]+)(?:[:.](.+))?$/i', $cleaned, $matches) === 1) {
            $cleaned = $matches[2] ?? '';

            if ($cleaned === '') {
                return [$matches[1]];
            }

            // The attributes of the core schemas are the resource's own
            $schema = str_contains(strtolower($matches[1]), ':schemas:core:') ? [] : [$matches[1]];
        }

        $segments = array_values(array_filter(explode('.', $cleaned), static fn(string $s): bool => $s !== ''));

        if ($segments === []) {
            throw new InvalidPatchException(sprintf('Invalid attribute path: "%s".', $path), 'invalidPath');
        }

        return [...$schema, ...$segments];
    }

    /**
     * The value at the given path, or null.
     *
     * @param array<string, mixed> $data
     * @param list<string> $segments
     */
    public static function getValueAtPath(array $data, array $segments): mixed
    {
        foreach ($segments as $segment) {
            if (!\is_array($data) || !isset($data[$segment])) {
                return null;
            }

            $data = $data[$segment];
        }

        return $data;
    }

    /**
     * Set a value at the given path in an associative array.
     *
     * @param array<string, mixed> $data
     * @param list<string> $segments
     *
     * @return array<string, mixed>
     */
    public static function setValueAtPath(array $data, array $segments, mixed $value): array
    {
        if ($segments === []) {
            return $data;
        }

        $key = $segments[0];

        if (\count($segments) === 1) {
            $data[$key] = $value;

            return $data;
        }

        $nested = $data[$key] ?? [];
        if (!\is_array($nested)) {
            $nested = [];
        }

        $data[$key] = self::setValueAtPath($nested, \array_slice($segments, 1), $value);

        return $data;
    }

    /**
     * Remove a value at the given path in an associative array.
     *
     * @param array<string, mixed> $data
     * @param list<string> $segments
     *
     * @return array<string, mixed>
     */
    public static function removeValueAtPath(array $data, array $segments): array
    {
        if ($segments === []) {
            return $data;
        }

        $key = $segments[0];

        if (\count($segments) === 1) {
            unset($data[$key]);

            return $data;
        }

        if (isset($data[$key]) && \is_array($data[$key])) {
            $data[$key] = self::removeValueAtPath($data[$key], \array_slice($segments, 1));
        }

        return $data;
    }
}
