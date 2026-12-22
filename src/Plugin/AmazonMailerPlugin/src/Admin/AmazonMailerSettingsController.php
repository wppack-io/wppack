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
use WPPack\Component\Rest\Attribute\Permission;
use WPPack\Component\Rest\Attribute\RestRoute;
use WPPack\Component\Rest\HttpMethod;
use WPPack\Component\Role\Attribute\IsGranted;
use WPPack\Component\Site\BlogContext;
use WPPack\Component\Site\BlogContextInterface;
use WPPack\Plugin\AmazonMailerPlugin\Configuration\AmazonMailerConfiguration;
use WPPack\Plugin\AmazonMailerPlugin\SuppressionList;

#[RestRoute(namespace: 'wppack/v1/mailer')]
#[IsGranted('manage_options')]
#[Permission(callback: 'mayChangeNetworkSettings')]
final class AmazonMailerSettingsController extends AbstractRestController
{
    /** @var list<class-string<TransportFactoryInterface>> */
    private const FACTORIES = [
        SesTransportFactory::class,
        AzureTransportFactory::class,
        SendGridTransportFactory::class,
        NativeTransportFactory::class, // SMTP and native always last
    ];

    public function __construct(
        private readonly BlogContextInterface $blogContext = new BlogContext(),
        private readonly SuppressionList $suppressionList = new SuppressionList(),
    ) {}

    /**
     * Every site sends through the same account: on a multisite only a
     * network administrator may change it, not the administrator of one site.
     */
    public function mayChangeNetworkSettings(): bool
    {
        return !$this->blogContext->isMultisite() || current_user_can('manage_network_options');
    }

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

        $this->persistOptions($params);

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

    #[RestRoute(route: '/suppression/{email}', methods: HttpMethod::DELETE, requirements: ['email' => '[^/]+'])]
    public function removeSuppressedAddress(string $email): JsonResponse
    {
        $email = rawurldecode($email);

        if (!$this->suppressionList->remove($email)) {
            return $this->json(['error' => 'The address is not on the suppression list.'], 404);
        }

        return $this->json(['email' => $email]);
    }

    /**
     * @return array<string, mixed>
     */
    private function buildResponse(): array
    {
        $saved = AmazonMailerConfiguration::saved();

        $source = 'default';
        $dsn = '';

        if (\defined('MAILER_DSN')) {
            $source = 'constant';
            $dsn = AmazonMailerConfiguration::MASKED_VALUE;
        } elseif (isset($_ENV['MAILER_DSN']) || getenv('MAILER_DSN') !== false) {
            $source = 'constant';
            $dsn = AmazonMailerConfiguration::MASKED_VALUE;
        } elseif (isset($saved['dsn']) && \is_string($saved['dsn']) && $saved['dsn'] !== '') {
            $source = 'option';
            // Masked as a whole: secrets can be in the query string too
            $dsn = AmazonMailerConfiguration::MASKED_VALUE;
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
        $suppressionRaw = get_site_option(SuppressionList::OPTION_KEY, '[]');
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
            'fields' => $this->maskFields($saved['fields'] ?? [], $definitions[$provider]['fields'] ?? []),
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
     * Replaces the secrets among the field values, so that they never reach
     * the browser. persistOptions() puts the stored ones back.
     *
     * @param array<string, mixed>       $values
     * @param list<array<string, mixed>> $fields
     *
     * @return array<string, mixed>
     */
    private function maskFields(array $values, array $fields): array
    {
        foreach ($fields as $field) {
            $name = $field['name'];
            if ($field['type'] === 'password' && isset($values[$name]) && $values[$name] !== '') {
                $values[$name] = AmazonMailerConfiguration::MASKED_VALUE;
            }
        }

        return $values;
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

        if ($dsn !== '' && $dsn !== AmazonMailerConfiguration::MASKED_VALUE) {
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
     */
    private function persistOptions(array $input): void
    {
        if (\defined('MAILER_DSN')) {
            return;
        }

        $saved = AmazonMailerConfiguration::saved();

        $provider = isset($input['provider']) && \is_string($input['provider']) ? $input['provider'] : '';
        $fields = isset($input['fields']) && \is_array($input['fields']) ? $input['fields'] : [];

        if ($provider === 'dsn') {
            $dsn = isset($fields['dsn']) && \is_string($fields['dsn']) ? $fields['dsn'] : '';
            // Skip if masked
            if ($dsn !== AmazonMailerConfiguration::MASKED_VALUE) {
                $saved['dsn'] = $dsn;
            }
        } elseif ($provider !== '') {
            // Build DSN from definition + fields
            $definition = $this->findDefinition($provider);
            if ($definition !== null) {
                // Restore masked passwords from existing saved fields
                foreach ($definition->fields as $field) {
                    if ($field->type === 'password' && isset($fields[$field->name]) && $fields[$field->name] === AmazonMailerConfiguration::MASKED_VALUE) {
                        $fields[$field->name] = $saved['fields'][$field->name] ?? '';
                    }
                }

                /** @var array<string, string> $stringFields */
                $stringFields = [];
                foreach ($fields as $k => $v) {
                    if (\is_string($k) && \is_scalar($v)) {
                        $stringFields[$k] = (string) $v;
                    }
                }

                $saved['dsn'] = $definition->buildDsn($stringFields);
            }
        }

        $saved['provider'] = $provider;
        $saved['fields'] = $fields;

        update_site_option(AmazonMailerConfiguration::OPTION_NAME, $saved);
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
