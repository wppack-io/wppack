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

namespace WPPack\Plugin\SamlLoginPlugin\Configuration;

use WPPack\Component\Env\Env;
use WPPack\Component\Security\Authentication\ExistingUserLinking;

final readonly class SamlLoginConfiguration
{
    private const NAMEID_FORMAT_MAP = [
        'emailAddress' => 'urn:oasis:names:tc:SAML:1.1:nameid-format:emailAddress',
        'persistent' => 'urn:oasis:names:tc:SAML:2.0:nameid-format:persistent',
        'transient' => 'urn:oasis:names:tc:SAML:2.0:nameid-format:transient',
        'unspecified' => 'urn:oasis:names:tc:SAML:1.1:nameid-format:unspecified',
    ];

    public function __construct(
        public string $idpEntityId,
        public string $idpSsoUrl,
        #[\SensitiveParameter]
        public string $idpX509Cert,
        public ?string $idpSloUrl = null,
        public string $spEntityId = '',
        public string $spNameIdFormat = 'urn:oasis:names:tc:SAML:1.1:nameid-format:unspecified',
        public bool $wantAssertionsSigned = true,
        public bool $autoProvision = false,
        public ExistingUserLinking $linkExistingUsers = ExistingUserLinking::Never,
        public string $emailAttribute = 'email',
        public ?string $firstNameAttribute = 'firstName',
        public ?string $lastNameAttribute = 'lastName',
        public ?string $displayNameAttribute = 'displayName',
        public bool $ssoOnly = false,
        public string $metadataPath = '/saml/metadata',
        public string $acsPath = '/saml/acs',
        public string $sloPath = '/saml/slo',
    ) {}

    private const OPTION_NAME = 'wppack_saml_login';

    /**
     * Map of constructor parameter names to environment variable names.
     *
     * @var array<string, string>
     */
    public const ENV_MAP = [
        'idpEntityId' => 'SAML_IDP_ENTITY_ID',
        'idpSsoUrl' => 'SAML_IDP_SSO_URL',
        'idpX509Cert' => 'SAML_IDP_X509_CERT',
        'idpSloUrl' => 'SAML_IDP_SLO_URL',
        'spEntityId' => 'SAML_SP_ENTITY_ID',
        'spNameIdFormat' => 'SAML_SP_NAMEID_FORMAT',
        'wantAssertionsSigned' => 'SAML_WANT_ASSERTIONS_SIGNED',
        'autoProvision' => 'SAML_AUTO_PROVISION',
        'linkExistingUsers' => 'SAML_LINK_EXISTING_USERS',
        'emailAttribute' => 'SAML_EMAIL_ATTRIBUTE',
        'firstNameAttribute' => 'SAML_FIRST_NAME_ATTRIBUTE',
        'lastNameAttribute' => 'SAML_LAST_NAME_ATTRIBUTE',
        'displayNameAttribute' => 'SAML_DISPLAY_NAME_ATTRIBUTE',
        'ssoOnly' => 'SAML_SSO_ONLY',
        'metadataPath' => 'SAML_METADATA_PATH',
        'acsPath' => 'SAML_ACS_PATH',
        'sloPath' => 'SAML_SLO_PATH',
    ];

    /**
     * SAML logins need at least the IdP's entity ID and SSO URL.
     */
    public function isConfigured(): bool
    {
        return $this->idpEntityId !== '' && $this->idpSsoUrl !== '';
    }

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
            idpEntityId: self::resolveString('SAML_IDP_ENTITY_ID', $options, ''),
            idpSsoUrl: self::resolveString('SAML_IDP_SSO_URL', $options, ''),
            idpX509Cert: str_replace('\\n', "\n", self::resolveString('SAML_IDP_X509_CERT', $options, '')) ?: self::loadCertificateOrEmpty(),
            idpSloUrl: self::resolveString('SAML_IDP_SLO_URL', $options, '') ?: null,
            spEntityId: self::resolveString('SAML_SP_ENTITY_ID', $options, ''),
            spNameIdFormat: self::resolveNameIdFormat(self::resolveString('SAML_SP_NAMEID_FORMAT', $options, 'unspecified')),
            wantAssertionsSigned: self::resolveBool('SAML_WANT_ASSERTIONS_SIGNED', $options, true),
            autoProvision: self::resolveBool('SAML_AUTO_PROVISION', $options, false),
            linkExistingUsers: self::parseLinking(
                Env::source('SAML_LINK_EXISTING_USERS') !== null ? Env::string('SAML_LINK_EXISTING_USERS') : $options['linkExistingUsers'] ?? null,
            ),
            emailAttribute: self::resolveString('SAML_EMAIL_ATTRIBUTE', $options, 'email'),
            firstNameAttribute: self::resolveString('SAML_FIRST_NAME_ATTRIBUTE', $options, 'firstName'),
            lastNameAttribute: self::resolveString('SAML_LAST_NAME_ATTRIBUTE', $options, 'lastName'),
            displayNameAttribute: self::resolveString('SAML_DISPLAY_NAME_ATTRIBUTE', $options, 'displayName'),
            ssoOnly: self::resolveBool('SAML_SSO_ONLY', $options, false),
            metadataPath: self::resolveString('SAML_METADATA_PATH', $options, '/saml/metadata'),
            acsPath: self::resolveString('SAML_ACS_PATH', $options, '/saml/acs'),
            sloPath: self::resolveString('SAML_SLO_PATH', $options, '/saml/slo'),
        );
    }

    public static function fromEnvironment(): self
    {
        return new self(
            idpEntityId: self::required('SAML_IDP_ENTITY_ID'),
            idpSsoUrl: self::required('SAML_IDP_SSO_URL'),
            idpX509Cert: self::loadCertificate(),
            idpSloUrl: Env::string('SAML_IDP_SLO_URL'),
            spEntityId: Env::string('SAML_SP_ENTITY_ID') ?? '',
            spNameIdFormat: self::resolveNameIdFormat(Env::string('SAML_SP_NAMEID_FORMAT') ?? 'unspecified'),
            wantAssertionsSigned: Env::bool('SAML_WANT_ASSERTIONS_SIGNED') ?? true,
            autoProvision: Env::bool('SAML_AUTO_PROVISION') ?? false,
            linkExistingUsers: self::parseLinking(
                Env::string('SAML_LINK_EXISTING_USERS'),
            ),
            emailAttribute: Env::string('SAML_EMAIL_ATTRIBUTE') ?? 'email',
            firstNameAttribute: Env::string('SAML_FIRST_NAME_ATTRIBUTE') ?? 'firstName',
            lastNameAttribute: Env::string('SAML_LAST_NAME_ATTRIBUTE') ?? 'lastName',
            displayNameAttribute: Env::string('SAML_DISPLAY_NAME_ATTRIBUTE') ?? 'displayName',
            ssoOnly: Env::bool('SAML_SSO_ONLY') ?? false,
            metadataPath: Env::string('SAML_METADATA_PATH') ?? '/saml/metadata',
            acsPath: Env::string('SAML_ACS_PATH') ?? '/saml/acs',
            sloPath: Env::string('SAML_SLO_PATH') ?? '/saml/slo',
        );
    }

    private static function loadCertificate(): string
    {
        // File path takes priority (recommended for production)
        $certFile = Env::string('SAML_IDP_X509_CERT_FILE');

        if ($certFile !== null) {
            if (!file_exists($certFile) || !is_readable($certFile)) {
                throw new \RuntimeException(\sprintf(
                    'Certificate file "%s" does not exist or is not readable.',
                    $certFile,
                ));
            }

            $content = file_get_contents($certFile);

            if ($content === false) {
                // @codeCoverageIgnoreStart
                throw new \RuntimeException(\sprintf('Failed to read certificate file "%s".', $certFile));
                // @codeCoverageIgnoreEnd
            }

            return $content;
        }

        // Direct certificate value (convert literal \n to newlines)
        $cert = self::required('SAML_IDP_X509_CERT');

        return str_replace('\\n', "\n", $cert);
    }

    private static function required(string $name): string
    {
        return Env::string($name) ?? throw new \RuntimeException(\sprintf('Required environment variable "%s" is not set.', $name));
    }

    private static function resolveNameIdFormat(string $format): string
    {
        return self::NAMEID_FORMAT_MAP[$format] ?? $format;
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
     * 'email' links a login to an existing user found by email (a login
     * that matches never links);
     * anything else does not. SAML has no verified-email flag, so
     * 'verified_email' never links. true stands for 'email'.
     */
    private static function parseLinking(mixed $value): ExistingUserLinking
    {
        if ($value === true || $value === 'email' || $value === '1' || $value === 'true') {
            return ExistingUserLinking::Email;
        }

        return ExistingUserLinking::Never;
    }

    private static function loadCertificateOrEmpty(): string
    {
        try {
            return self::loadCertificate();
        } catch (\RuntimeException) {
            return '';
        }
    }

    /**
     * Convert environment variable name to parameter name.
     * e.g., SAML_IDP_ENTITY_ID → idpEntityId
     */
    private static function envToParam(string $envName): string
    {
        static $flipped = null;
        $flipped ??= array_flip(self::ENV_MAP);

        return $flipped[$envName] ?? $envName;
    }
}
