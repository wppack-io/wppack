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

namespace WPPack\Component\Env;

/**
 * Reads a setting from the constant of its name, or else from the environment
 * variable of that name.
 *
 * An empty string counts as not set. Every method returns null for a setting
 * that is not set, or whose value is not of the type.
 */
final class Env
{
    public const CONSTANT = 'constant';
    public const VARIABLE = 'env';

    /**
     * A constant that is false is not set, as one from getenv() of a missing
     * variable is.
     */
    public static function string(string $name): ?string
    {
        $value = self::constant($name);
        $value = $value === null || $value === false ? self::variable($name) : $value;

        return \is_scalar($value) ? (string) $value : null;
    }

    /**
     * "1", "true", "yes" and "on" are true, and any other text is false.
     */
    public static function bool(string $name): ?bool
    {
        $value = self::read($name);

        return match (true) {
            \is_string($value) => \in_array(strtolower($value), ['1', 'true', 'yes', 'on'], true),
            \is_scalar($value) => (bool) $value,
            default => null,
        };
    }

    public static function int(string $name): ?int
    {
        $value = self::read($name);

        return is_numeric($value) ? (int) $value : null;
    }

    /**
     * An array given as a constant, or as JSON in either place.
     *
     * @return array<mixed>|null
     */
    public static function json(string $name): ?array
    {
        $value = self::read($name);
        if (\is_string($value)) {
            $value = json_decode($value, true);
        } elseif ($value === null) {
            return null;
        }

        if (!\is_array($value)) {
            trigger_error(\sprintf('%s has to be an array, or JSON of one. It is ignored.', $name), \E_USER_WARNING);

            return null;
        }

        return $value;
    }

    /**
     * Where the setting is set, or null when it is set in neither place.
     *
     * @return self::CONSTANT|self::VARIABLE|null
     */
    public static function source(string $name): ?string
    {
        return match (true) {
            self::constant($name) !== null => self::CONSTANT,
            self::variable($name) !== null => self::VARIABLE,
            default => null,
        };
    }

    private static function read(string $name): mixed
    {
        return self::constant($name) ?? self::variable($name);
    }

    private static function constant(string $name): mixed
    {
        $value = \defined($name) ? \constant($name) : null;

        return $value === '' ? null : $value;
    }

    private static function variable(string $name): ?string
    {
        $value = $_ENV[$name] ?? getenv($name);

        return \is_scalar($value) && !\is_bool($value) && (string) $value !== '' ? (string) $value : null;
    }
}
