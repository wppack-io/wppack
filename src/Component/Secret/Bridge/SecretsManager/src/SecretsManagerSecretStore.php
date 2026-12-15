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

namespace WPPack\Component\Secret\Bridge\SecretsManager;

use AsyncAws\Core\Exception\Exception as AwsException;
use AsyncAws\SecretsManager\Exception\InvalidRequestException;
use AsyncAws\SecretsManager\Exception\ResourceNotFoundException;
use AsyncAws\SecretsManager\SecretsManagerClient;
use WPPack\Component\Secret\Exception\SecretStoreException;
use WPPack\Component\Secret\SecretStoreInterface;
use WPPack\Component\Secret\SecretValue;

/**
 * Keeps secrets in AWS Secrets Manager.
 */
final readonly class SecretsManagerSecretStore implements SecretStoreInterface
{
    /**
     * @param string      $prefix   Put in front of each name, e.g. "my-site/"
     * @param string|null $kmsKeyId Key for the secrets created here; null is the default key of the service
     */
    public function __construct(
        private SecretsManagerClient $client,
        private string $prefix = '',
        private ?string $kmsKeyId = null,
    ) {}

    public function get(string $name): ?SecretValue
    {
        try {
            $result = $this->client->getSecretValue(['SecretId' => $this->prefix . $name]);

            return new SecretValue($result->getSecretString() ?? $result->getSecretBinary() ?? '');
        } catch (ResourceNotFoundException) {
            return null;
        } catch (InvalidRequestException $e) {
            // A deleted secret stays for the recovery window.
            if (str_contains($e->getMessage(), 'marked for deletion')) {
                return null;
            }

            throw $this->failure('read', $name, $e);
        } catch (AwsException $e) {
            throw $this->failure('read', $name, $e);
        }
    }

    public function set(string $name, SecretValue $value): void
    {
        $id = $this->prefix . $name;

        try {
            try {
                $this->client->putSecretValue(['SecretId' => $id, 'SecretString' => $value->reveal()])->resolve();
            } catch (ResourceNotFoundException) {
                $this->client->createSecret(array_filter([
                    'Name' => $id,
                    'SecretString' => $value->reveal(),
                    'KmsKeyId' => $this->kmsKeyId,
                ], static fn(?string $argument): bool => $argument !== null))->resolve();
            }
        } catch (AwsException $e) {
            throw $this->failure('saved', $name, $e);
        }
    }

    /**
     * The secret can be restored in AWS for 30 days. Until then, its name
     * cannot be used for a new one.
     */
    public function delete(string $name): void
    {
        try {
            $this->client->deleteSecret(['SecretId' => $this->prefix . $name])->resolve();
        } catch (ResourceNotFoundException) {
            return;
        } catch (AwsException $e) {
            throw $this->failure('deleted', $name, $e);
        }
    }

    private function failure(string $action, string $name, AwsException $previous): SecretStoreException
    {
        return new SecretStoreException(
            \sprintf('The secret "%s" could not be %s in AWS Secrets Manager: %s', $this->prefix . $name, $action, $previous->getMessage()),
            previous: $previous,
        );
    }
}
