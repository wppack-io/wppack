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

namespace WPPack\Plugin\EventBridgeSchedulerPlugin\Configuration;

use WPPack\Component\Env\Env;

final readonly class SchedulerConfiguration
{
    public const OPTION_NAME = 'wppack_scheduler';

    /** The constant or environment variable of each setting */
    public const NAMES = [
        'queueArn' => 'SCHEDULER_QUEUE_ARN',
        'roleArn' => 'SCHEDULER_ROLE_ARN',
        'group' => 'SCHEDULER_GROUP',
        'wpCron' => 'SCHEDULER_WP_CRON',
        'actionScheduler' => 'SCHEDULER_ACTION_SCHEDULER',
    ];

    private const DEFAULTS = [
        'queueArn' => '',
        'roleArn' => '',
        'group' => 'wppack',
        'wpCron' => true,
        'actionScheduler' => true,
    ];

    /** The group of a site is the prefix with "_" and its ID, in 64 characters */
    private const PATTERNS = [
        'queueArn' => '/^arn:aws[a-z-]*:sqs:[a-z0-9-]+:\d{12}:[A-Za-z0-9_-]{1,80}$/',
        'roleArn' => '#^arn:aws[a-z-]*:iam::\d{12}:role/[\w+=,.@/-]+$#',
        'group' => '/^[0-9A-Za-z_.-]{1,50}$/',
    ];

    public function __construct(
        public string $queueArn,
        public string $roleArn,
        public string $group = 'wppack',
        public bool $wpCron = true,
        public bool $actionScheduler = true,
    ) {}

    /**
     * @return self|null null while the queue or the role is missing or malformed
     */
    public static function load(): ?self
    {
        $values = array_map(static fn(array $setting): string|bool => $setting['value'], self::settings());

        foreach (self::PATTERNS as $name => $pattern) {
            if (preg_match($pattern, (string) $values[$name]) !== 1) {
                return null;
            }
        }

        return new self(
            (string) $values['queueArn'],
            (string) $values['roleArn'],
            (string) $values['group'],
            (bool) $values['wpCron'],
            (bool) $values['actionScheduler'],
        );
    }

    /**
     * Each setting with where it comes from, a constant and an environment
     * variable first. On a multisite the saved ones are the network's.
     *
     * @return array<string, array{value: string|bool, source: string, readonly: bool}>
     */
    public static function settings(): array
    {
        $saved = get_site_option(self::OPTION_NAME, []);
        $saved = \is_array($saved) ? $saved : [];
        $settings = [];

        foreach (self::DEFAULTS as $name => $default) {
            $fixed = \is_bool($default) ? Env::bool(self::NAMES[$name]) : Env::string(self::NAMES[$name]);
            $value = $fixed ?? $saved[$name] ?? null;

            $settings[$name] = [
                'value' => \is_bool($default) ? (bool) ($value ?? $default) : (\is_string($value) && $value !== '' ? $value : $default),
                'source' => match (true) {
                    $fixed !== null => (string) Env::source(self::NAMES[$name]),
                    isset($saved[$name]) => 'option',
                    default => 'default',
                },
                'readonly' => $fixed !== null,
            ];
        }

        return $settings;
    }

    /**
     * Saves the settings that are not set by a constant or an environment
     * variable.
     *
     * @param array<string, mixed> $input
     *
     * @return string|null the name of the first setting that is not valid; nothing is saved then
     */
    public static function save(array $input): ?string
    {
        $values = [];

        foreach (self::settings() as $name => $setting) {
            if ($setting['readonly'] || !\array_key_exists($name, $input)) {
                continue;
            }

            if (\is_bool(self::DEFAULTS[$name])) {
                $values[$name] = (bool) $input[$name];

                continue;
            }

            $value = \is_string($input[$name]) ? trim($input[$name]) : '';
            if ($value !== '' && preg_match(self::PATTERNS[$name], $value) !== 1) {
                return $name;
            }
            $values[$name] = $value;
        }

        $saved = get_site_option(self::OPTION_NAME, []);
        update_site_option(self::OPTION_NAME, $values + (\is_array($saved) ? $saved : []));

        return null;
    }

    /**
     * EventBridge sends to a queue of its own region.
     */
    public function region(): string
    {
        return explode(':', $this->queueArn)[3];
    }
}
