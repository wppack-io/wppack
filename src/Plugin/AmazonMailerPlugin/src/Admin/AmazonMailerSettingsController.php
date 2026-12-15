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

namespace WPPack\Plugin\AmazonMailerPlugin\Admin;

use WPPack\Component\Dsn\Dsn;
use WPPack\Component\Dsn\Exception\InvalidDsnException;
use WPPack\Component\HttpFoundation\JsonResponse;
use WPPack\Component\Mailer\Bridge\Amazon\Transport\SesTransportFactory;
use WPPack\Component\Mailer\Bridge\Azure\Transport\AzureTransportFactory;
use WPPack\Component\Mailer\Bridge\SendGrid\Transport\SendGridTransportFactory;
use WPPack\Component\Mailer\Transport\NativeTransportFactory;
use WPPack\Component\Mailer\Transport\TransportDefinition;
use WPPack\Component\Mailer\Transport\TransportFactoryInterface;
use WPPack\Component\Rest\AbstractRestController;
use WPPack\Component\Rest\Attribute\RestRoute;
use WPPack\Component\Rest\HttpMethod;
use WPPack\Component\Role\Attribute\IsGranted;
use WPPack\Component\Secret\Exception\DecryptionFailedException;
use WPPack\Component\Secret\SecretSettings;
use WPPack\Plugin\AmazonMailerPlugin\Configuration\AmazonMailerConfiguration;

#[RestRoute(namespace: 'wppack/v1/mailer')]
#[IsGranted('manage_options')]
final class AmazonMailerSettingsController extends AbstractRestController
{
    /** @var list<class-string<TransportFactoryInterface>> */
    private const FACTORIES = [
        SesTransportFactory::class,
        AzureTransportFactory::class,
        SendGridTransportFactory::class,
        NativeTransportFactory::class, // SMTP and native always last
    ];

    #[RestRoute(route: '/settings', methods: HttpMethod::GET)]
    public function getSettings(): JsonResponse
    {
        return $this->json($this->buildResponse());
    }

    #[RestRoute(route: '/settings', methods: HttpMethod::POST)]
    public function saveSettings(\WP_REST_Request $request): JsonResponse
    {
        /** @var array<string, mixed> $params */
        $params = $request->get_json_params();

        $error = $this->validateDsn($params);
        if ($error !== null) {
            return $this->json(['error' => $error], 400);
        }

        try {
            $this->persistOptions($params);
        } catch (DecryptionFailedException $e) {
            return $this->json(['error' => $e->getMessage()], 400);
        }

        delete_option('rewrite_rules');

        return $this->json($this->buildResponse());
    }

    #[RestRoute(route: '/test', methods: HttpMethod::POST)]
    public function sendTestEmail(): JsonResponse
    {
        $to = get_option('admin_email');

        $result = wp_mail(
            $to,
            'WPPack Mailer Test',
            'This is a test email sent from WPPack Mailer settings.',
        );

        return $this->json(['success' => $result, 'to' => $to]);
    }

    /**
     * @return array<string, mixed>
     */
    private function buildResponse(): array
    {
        $raw = get_option(AmazonMailerConfiguration::OPTION_NAME, []);
        $saved = \is_array($raw) ? $raw : [];

        $source = 'default';
        $dsn = '';

        if (\defined('MAILER_DSN')) {
            $source = 'constant';
            $dsn = SecretSettings::MASK;
        } elseif (isset($_ENV['MAILER_DSN']) || getenv('MAILER_DSN') !== false) {
            $source = 'constant';
            $dsn = SecretSettings::MASK;
        } elseif (isset($saved['dsn']) && \is_string($saved['dsn']) && $saved['dsn'] !== '') {
            $source = 'option';
            $dsn = SecretSettings::MASK;
        }

        // Collect available transport definitions
        $definitions = [];
        foreach (self::FACTORIES as $factoryClass) {
            if (!class_exists($factoryClass)) {
                continue;
            }
            foreach ($factoryClass::definitions() as $def) {
                $definitions[$def->scheme] = $this->serializeDefinition($def);
            }
        }

        // Add DSN direct input option
        $definitions['dsn'] = [
            'scheme' => 'dsn',
            'label' => 'DSN (Direct Input)',
            'fields' => [
                ['name' => 'dsn', 'label' => 'DSN', 'type' => 'password', 'required' => true, 'default' => null, 'help' => 'e.g., ses+api://KEY:SECRET@default?region=us-east-1'],
            ],
        ];

        // Suppression list
        $suppressionRaw = get_option('wppack_ses_suppression_list', '[]');
        $suppression = json_decode(\is_string($suppressionRaw) ? $suppressionRaw : '[]', true);

        // Detect AWS region from environment
        $awsRegion = \defined('AWS_DEFAULT_REGION') ? (string) \constant('AWS_DEFAULT_REGION') : '';
        if ($awsRegion === '') {
            $awsRegion = getenv('AWS_DEFAULT_REGION') ?: (getenv('AWS_REGION') ?: '');
        }

        $provider = $saved['provider'] ?? '';

        return [
            'dsn' => $dsn,
            'provider' => $provider,
            'fields' => SecretSettings::mask($saved['fields'] ?? [], $this->secretNames($definitions[$provider]['fields'] ?? [])),
            'source' => $source,
            'readonly' => $source === 'constant',
            'definitions' => $definitions,
            'suppression' => \is_array($suppression) ? $suppression : [],
            'awsRegion' => $awsRegion,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function serializeDefinition(TransportDefinition $def): array
    {
        $fields = [];
        foreach ($def->fields as $field) {
            $f = [
                'name' => $field->name,
                'label' => $field->label,
                'type' => $field->type,
                'required' => $field->required,
                'default' => $field->default,
                'help' => $field->help,
            ];
            if ($field->options !== null) {
                $f['options'] = $field->options;
            }
            if ($field->maxWidth !== null) {
                $f['maxWidth'] = $field->maxWidth;
            }
            $fields[] = $f;
        }

        $result = [
            'scheme' => $def->scheme,
            'label' => $def->label,
            'fields' => $fields,
        ];

        if ($def->capabilities !== []) {
            $result['capabilities'] = $def->capabilities;
        }

        return $result;
    }

    /**
     * @param list<array<string, mixed>> $fields
     *
     * @return list<string>
     */
    private function secretNames(array $fields): array
    {
        return array_column(array_filter($fields, static fn(array $field): bool => $field['type'] === 'password'), 'name');
    }

    /**
     * @param array<string, mixed> $input
     */
    private function validateDsn(array $input): ?string
    {
        $provider = isset($input['provider']) && \is_string($input['provider']) ? $input['provider'] : '';
        if ($provider !== 'dsn') {
            return null;
        }

        $fields = isset($input['fields']) && \is_array($input['fields']) ? $input['fields'] : [];
        $dsn = isset($fields['dsn']) && \is_string($fields['dsn']) ? $fields['dsn'] : '';

        if ($dsn !== '' && $dsn !== SecretSettings::MASK) {
            try {
                Dsn::fromString($dsn);
            } catch (InvalidDsnException) {
                return 'Invalid DSN format.';
            }
        }

        return null;
    }

    /**
     * @param array<string, mixed> $input
     *
     * @throws DecryptionFailedException if a stored secret is to be kept, but cannot be read
     */
    private function persistOptions(array $input): void
    {
        if (\defined('MAILER_DSN')) {
            return;
        }

        $raw = get_option(AmazonMailerConfiguration::OPTION_NAME, []);
        $saved = \is_array($raw) ? $raw : [];

        $provider = isset($input['provider']) && \is_string($input['provider']) ? $input['provider'] : '';
        $fields = isset($input['fields']) && \is_array($input['fields']) ? $input['fields'] : [];

        $secrets = SecretSettings::fromEnvironment(AmazonMailerConfiguration::OPTION_NAME);

        if ($provider === 'dsn') {
            $dsn = isset($fields['dsn']) && \is_string($fields['dsn']) ? $fields['dsn'] : '';
            if ($dsn !== SecretSettings::MASK) {
                $saved['dsn'] = $dsn;
            }
            // The DSN itself is not stored twice.
            $fields['dsn'] = $dsn === '' ? '' : SecretSettings::MASK;
        } elseif ($provider !== '') {
            // Build DSN from definition + fields
            $definition = $this->findDefinition($provider);
            if ($definition !== null) {
                $names = $this->secretNames($this->serializeDefinition($definition)['fields']);
                $fields = $secrets->decryptFields(SecretSettings::keep($fields, $saved['fields'] ?? [], $names), $names, 'fields');

                /** @var array<string, string> $stringFields */
                $stringFields = [];
                foreach ($fields as $k => $v) {
                    if (\is_scalar($v)) {
                        $stringFields[$k] = (string) $v;
                    }
                }

                $saved['dsn'] = $definition->buildDsn($stringFields);
                $fields = $secrets->encryptFields($fields, $names, 'fields');
            }
        }

        if (\is_string($saved['dsn'] ?? null)) {
            $saved['dsn'] = $secrets->encrypt($saved['dsn'], 'dsn');
        }

        $saved['provider'] = $provider;
        $saved['fields'] = $fields;

        update_option(AmazonMailerConfiguration::OPTION_NAME, $saved);
    }

    private function findDefinition(string $scheme): ?TransportDefinition
    {
        foreach (self::FACTORIES as $factoryClass) {
            if (!class_exists($factoryClass)) {
                continue;
            }
            foreach ($factoryClass::definitions() as $def) {
                if ($def->scheme === $scheme) {
                    return $def;
                }
            }
        }

        return null;
    }
}
