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

namespace WPPack\Component\Monitoring\Bridge\CloudWatch;

/**
 * A setting of the service that is monitored: a constant, or an environment
 * variable of the same name.
 *
 * @internal
 */
final class ServiceSetting
{
    /**
     * @param string ...$names the first that has a value is taken, constants before environment variables
     */
    public static function get(string ...$names): string
    {
        foreach ($names as $name) {
            if (\defined($name) && \is_scalar(\constant($name)) && (string) \constant($name) !== '') {
                return (string) \constant($name);
            }
        }

        foreach ($names as $name) {
            $value = $_ENV[$name] ?? getenv($name);
            if (\is_string($value) && $value !== '') {
                return $value;
            }
        }

        return '';
    }
}
