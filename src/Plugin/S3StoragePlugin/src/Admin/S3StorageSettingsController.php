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

namespace WPPack\Plugin\S3StoragePlugin\Admin;

use WPPack\Component\Dsn\Dsn;
use WPPack\Component\Dsn\Exception\InvalidDsnException;
use WPPack\Component\HttpFoundation\JsonResponse;
use WPPack\Component\Rest\AbstractRestController;
use WPPack\Component\Rest\Attribute\RestRoute;
use WPPack\Component\Rest\HttpMethod;
use WPPack\Component\Role\Attribute\IsGranted;
use WPPack\Component\Secret\Exception\DecryptionFailedException;
use WPPack\Component\Secret\SecretSettings;
use WPPack\Component\Storage\Adapter\LocalStorageAdapterFactory;
use WPPack\Component\Storage\Adapter\StorageAdapterDefinition;
use WPPack\Component\Storage\Adapter\StorageAdapterFactoryInterface;
use WPPack\Component\Storage\Adapter\StorageAdapterField;
use WPPack\Component\Storage\Bridge\Azure\AzureStorageAdapterFactory;
use WPPack\Component\Storage\Bridge\Gcs\GcsStorageAdapterFactory;
use WPPack\Component\Storage\Bridge\S3\S3StorageAdapterFactory;
use WPPack\Plugin\S3StoragePlugin\Configuration\S3StorageConfiguration;

#[RestRoute(namespace: 'wppack/v1/storage')]
#[IsGranted('manage_options')]
final class S3StorageSettingsController extends AbstractRestController
{
    /** @var list<class-string<StorageAdapterFactoryInterface>> */
    private const FACTORIES = [
        S3StorageAdapterFactory::class,
        AzureStorageAdapterFactory::class,
        GcsStorageAdapterFactory::class,
        LocalStorageAdapterFactory::class,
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

        try {
            $this->persistOptions($params);
        } catch (\InvalidArgumentException|DecryptionFailedException $e) {
            return $this->json(['error' => $e->getMessage()], 400);
        }

        return $this->json($this->buildResponse());
    }

    /**
     * @return array<string, mixed>
     */
    private function buildResponse(): array
    {
        $raw = get_option(S3StorageConfiguration::OPTION_NAME, []);
        $saved = \is_array($raw) ? $raw : [];

        // One that cannot be decrypted is reported, and left out.
        $storages = $this->readStorages($saved, $this->secrets()->read(...));
        $primary = $saved['primary'] ?? '';
        $uploadsPath = $saved['uploadsPath'] ?? 'wp-content/uploads';
        $source = $storages === [] ? 'default' : 'option';
        $constantUploadsPath = null;

        $constantDsn = $this->getConstantDsn();
        if ($constantDsn !== null) {
            $source = 'constant';
            $constantUri = $this->buildUri($constantDsn);
            $storages[$constantUri] = ['dsn' => $constantDsn, 'cdnUrl' => null, 'readonly' => true];

            if ($primary === '') {
                $primary = $constantUri;
            }

            $constantUploadsPath = $this->getConstantUploadsPath();
        }

        $items = [];
        foreach ($storages as $uri => $storage) {
            $items[] = $this->serializeStorage((string) $uri, $storage, $uri === $primary);
        }

        return [
            'storages' => $items,
            'uploadsPath' => $constantUploadsPath ?? $uploadsPath,
            'uploadsPathReadonly' => $constantUploadsPath !== null,
            'source' => $source,
            'definitions' => array_map($this->serializeDefinition(...), $this->getDefinitions()),
        ];
    }

    /**
     * @return array<string, StorageAdapterDefinition>
     */
    private function getDefinitions(): array
    {
        $definitions = [];

        foreach (self::FACTORIES as $factory) {
            if (!class_exists($factory)) {
                continue;
            }

            foreach ($factory::definitions() as $definition) {
                $definitions[$definition->scheme] = $definition;
            }
        }

        return $definitions;
    }

    /**
     * @return array<string, mixed>
     */
    private function serializeDefinition(StorageAdapterDefinition $definition): array
    {
        return [
            'scheme' => $definition->scheme,
            'label' => $definition->label,
            'fields' => array_map(fn(StorageAdapterField $field): array => [
                'name' => $field->name,
                'label' => $field->label,
                'type' => $field->type,
                'required' => $field->required,
                'default' => $field->default,
                'help' => $field->help,
                'options' => $field->options,
                'conditional' => $field->conditional,
                'isIdentifier' => $this->isIdentifier($field),
            ], $definition->fields),
        ];
    }

    /**
     * Whether a field is part of the URI that identifies a storage.
     */
    private function isIdentifier(StorageAdapterField $field): bool
    {
        return \in_array($field->dsnPart, ['host', 'port', 'path'], true);
    }

    /**
     * @param array{dsn: string, cdnUrl: ?string, readonly: bool} $storage
     *
     * @return array<string, mixed>
     */
    private function serializeStorage(string $uri, array $storage, bool $isPrimary): array
    {
        $definition = $this->findDefinition($storage['dsn']);
        $fields = $definition?->parseDsn(Dsn::fromString($storage['dsn'])) ?? [];

        $secrets = array_filter($definition->fields ?? [], static fn(StorageAdapterField $field): bool => $field->type === 'password');
        $fields = SecretSettings::mask($fields, array_column($secrets, 'name'));

        return [
            'uri' => $uri,
            'isPrimary' => $isPrimary,
            'provider' => $definition->scheme ?? '',
            'fields' => $fields,
            'cdnUrl' => $storage['cdnUrl'],
            'readonly' => $storage['readonly'],
        ];
    }

    private function findDefinition(#[\SensitiveParameter] string $dsn): ?StorageAdapterDefinition
    {
        try {
            return $this->getDefinitions()[Dsn::fromString($dsn)->getScheme()] ?? null;
        } catch (InvalidDsnException) {
            return null;
        }
    }

    /**
     * The DSN without credentials and options, e.g. "s3://my-bucket".
     */
    private function buildUri(#[\SensitiveParameter] string $dsn): string
    {
        try {
            $parsed = Dsn::fromString($dsn);
        } catch (InvalidDsnException) {
            throw new \InvalidArgumentException('Invalid DSN format.');
        }

        $port = $parsed->getPort();

        return $parsed->getScheme() . '://' . $parsed->getHost() . ($port !== null ? ':' . $port : '') . $parsed->getPath();
    }

    private function secrets(): SecretSettings
    {
        return SecretSettings::fromEnvironment(S3StorageConfiguration::OPTION_NAME);
    }

    /**
     * @param array<string, mixed>             $saved
     * @param \Closure(string, string): string $decrypt
     *
     * @return array<string, array{dsn: string, cdnUrl: ?string, readonly: bool}>
     */
    private function readStorages(array $saved, \Closure $decrypt): array
    {
        $storages = [];

        foreach (\is_array($saved['storages'] ?? null) ? $saved['storages'] : [] as $uri => $storage) {
            if (!\is_array($storage) || !\is_string($storage['dsn'] ?? null)) {
                continue;
            }

            $dsn = $decrypt($storage['dsn'], S3StorageConfiguration::dsnPath((string) $uri));
            if ($dsn === '') {
                continue;
            }

            $cdnUrl = $storage['cdnUrl'] ?? null;
            $storages[(string) $uri] = [
                'dsn' => $dsn,
                'cdnUrl' => \is_string($cdnUrl) && $cdnUrl !== '' ? $cdnUrl : null,
                'readonly' => false,
            ];
        }

        return $storages;
    }

    /**
     * Get DSN from STORAGE_DSN constant or environment variable.
     */
    private function getConstantDsn(): ?string
    {
        if (\defined('STORAGE_DSN')) {
            $value = \constant('STORAGE_DSN');

            if (\is_string($value) && $value !== '') {
                return $value;
            }
        }

        return $this->getEnvValue('STORAGE_DSN');
    }

    /**
     * Get uploads path from WPPACK_STORAGE_UPLOADS_PATH constant or environment variable.
     */
    private function getConstantUploadsPath(): ?string
    {
        if (\defined('WPPACK_STORAGE_UPLOADS_PATH')) {
            $value = \constant('WPPACK_STORAGE_UPLOADS_PATH');

            if (\is_string($value) && $value !== '') {
                return $value;
            }
        }

        return $this->getEnvValue('WPPACK_STORAGE_UPLOADS_PATH');
    }

    /**
     * @param array<string, mixed> $input
     *
     * @throws \InvalidArgumentException if a storage is incomplete
     * @throws DecryptionFailedException if a stored DSN cannot be read, which saving would lose
     */
    private function persistOptions(array $input): void
    {
        $raw = get_option(S3StorageConfiguration::OPTION_NAME, []);
        $saved = \is_array($raw) ? $raw : [];
        $secrets = $this->secrets();
        $existing = $this->readStorages($saved, $secrets->decrypt(...));

        $storages = [];
        $primary = '';
        foreach (\is_array($input['storages'] ?? null) ? $input['storages'] : [] as $storage) {
            if (!\is_array($storage)) {
                continue;
            }

            $uri = \is_string($storage['uri'] ?? null) ? $storage['uri'] : '';
            $isPrimary = !empty($storage['isPrimary']);

            // The storage of STORAGE_DSN is not saved.
            if (!empty($storage['readonly'])) {
                $primary = $isPrimary ? $uri : $primary;
                continue;
            }

            $dsn = $this->buildStorageDsn($storage, $existing[$uri]['dsn'] ?? null);
            $storageUri = $this->buildUri($dsn);
            $cdnUrl = $storage['cdnUrl'] ?? null;

            $storages[$storageUri] = [
                'dsn' => $secrets->encrypt($dsn, S3StorageConfiguration::dsnPath($storageUri)),
                'cdnUrl' => \is_string($cdnUrl) && $cdnUrl !== '' ? $cdnUrl : null,
                'readonly' => false,
                'uri' => $storageUri,
            ];
            $primary = $isPrimary ? $storageUri : $primary;
        }

        $saved['storages'] = $storages;
        $saved['primary'] = $primary !== '' ? $primary : (string) array_key_first($storages);
        if ($this->getConstantUploadsPath() === null) {
            $saved['uploadsPath'] = \is_string($input['uploadsPath'] ?? null) ? $input['uploadsPath'] : 'wp-content/uploads';
        }

        update_option(S3StorageConfiguration::OPTION_NAME, $saved);
    }

    /**
     * Builds the DSN of a submitted storage, with the stored secrets in place
     * of the masked ones.
     *
     * @param array<string, mixed> $storage
     */
    private function buildStorageDsn(array $storage, #[\SensitiveParameter] ?string $currentDsn): string
    {
        $provider = \is_string($storage['provider'] ?? null) ? $storage['provider'] : '';
        $definition = $this->getDefinitions()[$provider] ?? null;
        if ($definition === null) {
            throw new \InvalidArgumentException(sprintf('Unknown storage provider "%s".', $provider));
        }

        $current = $currentDsn !== null ? $definition->parseDsn(Dsn::fromString($currentDsn)) : [];
        $submitted = \is_array($storage['fields'] ?? null) ? $storage['fields'] : [];

        $values = [];
        foreach ($definition->fields as $field) {
            $value = $submitted[$field->name] ?? '';
            $value = \is_scalar($value) ? (string) $value : '';

            if ($value === SecretSettings::MASK) {
                $value = $current[$field->name] ?? '';
            }

            if ($value !== '') {
                $values[$field->name] = $value;
            }
        }

        // An unchanged DSN is kept as it is: one saved by other means can
        // have options no field describes.
        if ($currentDsn !== null && $values === $current) {
            return $currentDsn;
        }

        foreach ($definition->fields as $field) {
            if ($field->required && !isset($values[$field->name])) {
                throw new \InvalidArgumentException(sprintf('%s is required.', $field->label));
            }
        }

        return $definition->buildDsn($values);
    }

    private function getEnvValue(string $name): ?string
    {
        $value = $_ENV[$name] ?? false;

        if ($value !== false && $value !== '') {
            return (string) $value;
        }

        $value = getenv($name);

        return ($value !== false && $value !== '') ? $value : null;
    }
}
