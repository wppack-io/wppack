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

namespace WPPack\Plugin\AmazonMailerPlugin\Configuration;

use WPPack\Component\Secret\SecretSettings;

final readonly class AmazonMailerConfiguration
{
    public const OPTION_NAME = 'wppack_mailer';

    public function __construct(
        #[\SensitiveParameter]
        public string $dsn,
    ) {}

    public static function fromEnvironment(): self
    {
        if (\defined('MAILER_DSN')) {
            return new self(dsn: (string) \constant('MAILER_DSN'));
        }

        $dsn = self::getEnv('MAILER_DSN');

        if ($dsn === null) {
            throw new \RuntimeException('MAILER_DSN is not configured. Define it as a PHP constant in wp-config.php or as an environment variable.');
        }

        return new self(dsn: $dsn);
    }

    public static function fromEnvironmentOrOptions(): self
    {
        if (\defined('MAILER_DSN')) {
            return new self(dsn: (string) \constant('MAILER_DSN'));
        }

        $dsn = self::getEnv('MAILER_DSN');
        if ($dsn !== null) {
            return new self(dsn: $dsn);
        }

        $raw = get_option(self::OPTION_NAME, []);
        $saved = \is_array($raw) ? $raw : [];

        $dsn = self::savedDsn($saved);
        if ($dsn !== '') {
            return new self(dsn: $dsn);
        }

        throw new \RuntimeException('MAILER_DSN is not configured.');
    }

    public static function hasConfiguration(): bool
    {
        if (\defined('MAILER_DSN') && \constant('MAILER_DSN') !== '') {
            return true;
        }

        if (self::getEnv('MAILER_DSN') !== null) {
            return true;
        }

        $raw = get_option(self::OPTION_NAME, []);
        $saved = \is_array($raw) ? $raw : [];

        return self::savedDsn($saved) !== '';
    }

    /**
     * @param array<string, mixed> $saved
     */
    private static function savedDsn(array $saved): string
    {
        return SecretSettings::fromEnvironment(self::OPTION_NAME)->read($saved['dsn'] ?? '', 'dsn');
    }

    private static function getEnv(string $name): ?string
    {
        $value = $_ENV[$name] ?? false;

        if ($value !== false && $value !== '') {
            return $value;
        }

        $value = getenv($name);

        return ($value !== false && $value !== '') ? $value : null;
    }
}
