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

namespace WPPack\Component\Secret\Bridge\ParameterStore;

use AsyncAws\Core\Exception\Exception as AwsException;
use AsyncAws\Ssm\Enum\ParameterType;
use AsyncAws\Ssm\Exception\ParameterNotFoundException;
use AsyncAws\Ssm\SsmClient;
use WPPack\Component\Secret\Exception\SecretStoreException;
use WPPack\Component\Secret\SecretStoreInterface;
use WPPack\Component\Secret\SecretValue;

/**
 * Keeps secrets as SecureString parameters in AWS Systems Manager Parameter
 * Store. A value can have up to 4 KB, and cannot be empty.
 */
final readonly class ParameterStoreSecretStore implements SecretStoreInterface
{
    /**
     * @param string      $prefix   Put in front of each name, e.g. "/my-site/"
     * @param string|null $kmsKeyId Key to encrypt with; null is the default key of the service
     */
    public function __construct(
        private SsmClient $client,
        private string $prefix = '',
        private ?string $kmsKeyId = null,
    ) {}

    public function get(string $name): ?SecretValue
    {
        try {
            $parameter = $this->client->getParameter(['Name' => $this->prefix . $name, 'WithDecryption' => true])->getParameter();

            return $parameter === null ? null : new SecretValue($parameter->getValue() ?? '');
        } catch (ParameterNotFoundException) {
            return null;
        } catch (AwsException $e) {
            throw $this->failure('read', $name, $e);
        }
    }

    public function set(string $name, SecretValue $value): void
    {
        try {
            $this->client->putParameter(array_filter([
                'Name' => $this->prefix . $name,
                'Value' => $value->reveal(),
                'Type' => ParameterType::SECURE_STRING,
                'Overwrite' => true,
                'KeyId' => $this->kmsKeyId,
            ], static fn(string|bool|null $argument): bool => $argument !== null))->resolve();
        } catch (AwsException $e) {
            throw $this->failure('saved', $name, $e);
        }
    }

    public function delete(string $name): void
    {
        try {
            $this->client->deleteParameter(['Name' => $this->prefix . $name])->resolve();
        } catch (ParameterNotFoundException) {
            return;
        } catch (AwsException $e) {
            throw $this->failure('deleted', $name, $e);
        }
    }

    private function failure(string $action, string $name, AwsException $previous): SecretStoreException
    {
        return new SecretStoreException(
            \sprintf('The secret "%s" could not be %s in AWS Parameter Store: %s', $this->prefix . $name, $action, $previous->getMessage()),
            previous: $previous,
        );
    }
}
