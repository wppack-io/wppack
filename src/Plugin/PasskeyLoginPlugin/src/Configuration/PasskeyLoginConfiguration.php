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

namespace WPPack\Plugin\PasskeyLoginPlugin\Configuration;

use WPPack\Component\Env\Env;

final readonly class PasskeyLoginConfiguration
{
    public const OPTION_NAME = 'wppack_passkey_login';

    /**
     * Map of constructor parameter names to environment variable names.
     *
     * @var array<string, string>
     */
    public const ENV_MAP = [
        'enabled' => 'PASSKEY_ENABLED',
        'rpName' => 'PASSKEY_RP_NAME',
        'rpId' => 'PASSKEY_RP_ID',
        'allowSignup' => 'PASSKEY_ALLOW_SIGNUP',
        'requireUserVerification' => 'PASSKEY_REQUIRE_USER_VERIFICATION',
        'algorithms' => 'PASSKEY_ALGORITHMS',
        'attestation' => 'PASSKEY_ATTESTATION',
        'authenticatorAttachment' => 'PASSKEY_AUTHENTICATOR_ATTACHMENT',
        'timeout' => 'PASSKEY_TIMEOUT',
        'residentKey' => 'PASSKEY_RESIDENT_KEY',
        'buttonDisplay' => 'PASSKEY_BUTTON_DISPLAY',
        'maxCredentialsPerUser' => 'PASSKEY_MAX_CREDENTIALS_PER_USER',
    ];

    /**
     * @param list<int> $algorithms COSE algorithm identifiers
     */
    public function __construct(
        public bool $enabled = true,
        public string $rpName = '',
        public string $rpId = '',
        public bool $allowSignup = false,
        public string $requireUserVerification = 'preferred',
        public array $algorithms = [-7, -257],
        public string $attestation = 'none',
        public string $authenticatorAttachment = '',
        public int $timeout = 60000,
        public string $residentKey = 'required',
        public string $buttonDisplay = 'icon-text',
        public int $maxCredentialsPerUser = 3,
    ) {}

    /**
     * Create from environment variables/constants with wp_options fallback.
     *
     * Priority: constant > env > wp_options > default
     */
    public static function fromEnvironmentOrOptions(): self
    {
        // A network option: on a network the settings are the network's, which
        // a site's administrator may not change. A single site keeps them in
        // its options.
        $raw = get_site_option(self::OPTION_NAME, []);
        $options = \is_array($raw) ? $raw : [];

        return new self(
            enabled: self::resolveBool('PASSKEY_ENABLED', $options, true),
            rpName: self::resolveString('PASSKEY_RP_NAME', $options, ''),
            rpId: self::resolveString('PASSKEY_RP_ID', $options, ''),
            allowSignup: self::resolveBool('PASSKEY_ALLOW_SIGNUP', $options, false),
            requireUserVerification: self::resolveString('PASSKEY_REQUIRE_USER_VERIFICATION', $options, 'preferred'),
            algorithms: self::resolveAlgorithms('PASSKEY_ALGORITHMS', $options, [-7, -257]),
            attestation: self::resolveString('PASSKEY_ATTESTATION', $options, 'none'),
            authenticatorAttachment: self::resolveString('PASSKEY_AUTHENTICATOR_ATTACHMENT', $options, ''),
            timeout: self::resolveInt('PASSKEY_TIMEOUT', $options, 60000),
            residentKey: self::resolveString('PASSKEY_RESIDENT_KEY', $options, 'required'),
            buttonDisplay: self::resolveString('PASSKEY_BUTTON_DISPLAY', $options, 'icon-text'),
            maxCredentialsPerUser: self::resolveInt('PASSKEY_MAX_CREDENTIALS_PER_USER', $options, 3),
        );
    }

    /**
     * @param array<string, mixed> $options
     */
    private static function resolveString(string $envName, array $options, string $default): string
    {
        $saved = $options[self::envToParam($envName)] ?? null;

        return Env::string($envName) ?? (\is_string($saved) && $saved !== '' ? $saved : $default);
    }

    /**
     * @param array<string, mixed> $options
     */
    private static function resolveBool(string $envName, array $options, bool $default): bool
    {
        return Env::bool($envName) ?? (bool) ($options[self::envToParam($envName)] ?? $default);
    }

    /**
     * @param array<string, mixed> $options
     */
    private static function resolveInt(string $envName, array $options, int $default): int
    {
        $saved = $options[self::envToParam($envName)] ?? null;

        return Env::int($envName) ?? (is_numeric($saved) ? (int) $saved : $default);
    }

    /**
     * A constant or environment variable is a comma-separated string of COSE
     * IDs (e.g. "-7,-257,-8").
     *
     * @param array<string, mixed> $options
     * @param list<int>            $default
     *
     * @return list<int>
     */
    private static function resolveAlgorithms(string $envName, array $options, array $default): array
    {
        $value = Env::string($envName);
        if ($value !== null) {
            return self::parseAlgorithms($value);
        }

        $saved = $options[self::envToParam($envName)] ?? null;

        return \is_array($saved) ? array_values(array_map('intval', $saved)) : $default;
    }

    /**
     * Parse comma-separated COSE algorithm IDs.
     *
     * @return list<int>
     */
    private static function parseAlgorithms(string $value): array
    {
        $parts = array_filter(array_map('trim', explode(',', $value)), static fn(string $s): bool => $s !== '');

        return array_values(array_map('intval', $parts));
    }

    /**
     * Convert environment variable name to parameter name.
     * e.g., PASSKEY_RP_NAME -> rpName
     */
    private static function envToParam(string $envName): string
    {
        static $flipped = null;
        $flipped ??= array_flip(self::ENV_MAP);

        return $flipped[$envName] ?? $envName;
    }
}
