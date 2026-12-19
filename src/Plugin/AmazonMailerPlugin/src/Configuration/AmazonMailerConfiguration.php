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

final readonly class AmazonMailerConfiguration
{
    public const OPTION_NAME = 'wppack_mailer';

    public const MASKED_VALUE = '********';

    public function __construct(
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

        $saved = self::saved();

        if (isset($saved['dsn']) && $saved['dsn'] !== '') {
            return new self(dsn: (string) $saved['dsn']);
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

        $saved = self::saved();

        return isset($saved['dsn']) && $saved['dsn'] !== '';
    }

    /**
     * The settings saved on the settings page. On a multisite they are the
     * network's: every site sends through the same account.
     *
     * @return array<string, mixed>
     */
    public static function saved(): array
    {
        $raw = get_site_option(self::OPTION_NAME, []);

        if (!\is_array($raw)) {
            return [];
        }

        /** @var array<string, mixed> $raw */
        return $raw;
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
