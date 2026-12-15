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

namespace WPPack\Component\Secret\Bridge\SecretsManager\Tests;

use AsyncAws\Core\Credentials\Credentials;
use AsyncAws\SecretsManager\SecretsManagerClient;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;
use WPPack\Component\Secret\Bridge\SecretsManager\SecretsManagerSecretStore;
use WPPack\Component\Secret\Exception\SecretStoreException;
use WPPack\Component\Secret\SecretValue;

#[CoversClass(SecretsManagerSecretStore::class)]
final class SecretsManagerSecretStoreTest extends TestCase
{
    /** @var list<array{string, array<string, mixed>}> */
    private array $calls = [];


    #[Test]
    public function readsTextAndBinarySecrets(): void
    {
        $store = $this->store(['SecretString' => 'text'], ['SecretBinary' => base64_encode("\0bin")]);

        self::assertSame('text', $store->get('a')?->reveal());
        self::assertSame("\0bin", $store->get('b')?->reveal());
        self::assertSame(['GetSecretValue', ['SecretId' => '/site/a']], $this->calls[0]);
    }

    #[Test]
    public function missingAndDeletedSecretsAreNull(): void
    {
        $store = $this->store(
            'ResourceNotFoundException',
            'InvalidRequestException:You can\'t perform this operation on the secret because it was marked for deletion.',
        );

        self::assertNull($store->get('a'));
        self::assertNull($store->get('a'));
    }

    #[Test]
    public function aRefusedReadIsAnErrorNotAMissingSecret(): void
    {
        $this->expectException(SecretStoreException::class);
        $this->expectExceptionMessage('/site/a');

        $this->store('AccessDeniedException')->get('a');
    }

    #[Test]
    public function aNewSecretIsCreatedWithTheKey(): void
    {
        $this->store('ResourceNotFoundException', ['Name' => '/site/a'])->set('a', new SecretValue('one'));

        self::assertSame(['PutSecretValue', 'CreateSecret'], array_column($this->calls, 0));
        self::assertSame('/site/a', $this->calls[1][1]['Name'] ?? null);
        self::assertSame('one', $this->calls[1][1]['SecretString'] ?? null);
        self::assertSame('my-key', $this->calls[1][1]['KmsKeyId'] ?? null);
    }

    #[Test]
    public function aFailedSaveDoesNotShowTheValue(): void
    {
        try {
            $this->store('InvalidRequestException')->set('a', new SecretValue('s3cret'));
            self::fail('No exception.');
        } catch (SecretStoreException $e) {
            self::assertStringNotContainsString('s3cret', $e->getMessage());
        }
    }

    #[Test]
    public function deletingKeepsTheRecoveryWindow(): void
    {
        $store = $this->store([], 'ResourceNotFoundException');
        $store->delete('a');
        $store->delete('a');

        self::assertSame(['DeleteSecret', ['SecretId' => '/site/a']], $this->calls[0]);
    }

    /**
     * @param array<string, mixed>|string $responses Each a body, or the type of an error
     */
    private function store(array|string ...$responses): SecretsManagerSecretStore
    {
        $http = new MockHttpClient(function (string $method, string $url, array $options) use (&$responses): MockResponse {
            $target = preg_grep('/^x-amz-target:/i', $options['headers']) ?: [''];
            $body = $options['body'];
            $body = \is_string($body) ? $body : $body(65536);
            $this->calls[] = [substr((string) strrchr((string) reset($target), '.'), 1), (array) json_decode($body, true)];

            $response = array_shift($responses) ?? [];
            if (\is_array($response)) {
                return new MockResponse((string) json_encode($response ?: new \stdClass()));
            }

            [$type, $message] = explode(':', $response, 2) + [1 => 'No.'];

            return new MockResponse((string) json_encode(['__type' => $type, 'message' => $message]), ['http_code' => 400]);
        });

        return new SecretsManagerSecretStore(
            new SecretsManagerClient(['region' => 'us-east-1'], new class implements \AsyncAws\Core\Credentials\CredentialProvider {
                public function getCredentials(\AsyncAws\Core\Configuration $configuration): Credentials
                {
                    return new Credentials('key', 'secret');
                }
            }, $http),
            '/site/',
            'my-key',
        );
    }
}
