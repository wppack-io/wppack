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

namespace WPPack\Component\Secret\Bridge\ParameterStore\Tests;

use AsyncAws\Core\Credentials\Credentials;
use AsyncAws\Ssm\SsmClient;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;
use WPPack\Component\Secret\Bridge\ParameterStore\ParameterStoreSecretStore;
use WPPack\Component\Secret\Exception\SecretStoreException;
use WPPack\Component\Secret\SecretValue;

#[CoversClass(ParameterStoreSecretStore::class)]
final class ParameterStoreSecretStoreTest extends TestCase
{
    /** @var list<array{string, array<string, mixed>}> */
    private array $calls = [];


    #[Test]
    public function readsDecryptedParameters(): void
    {
        $store = $this->store(['Parameter' => ['Name' => '/site/a', 'Value' => 'text']]);

        self::assertSame('text', $store->get('a')?->reveal());
        self::assertSame(['GetParameter', ['Name' => '/site/a', 'WithDecryption' => true]], $this->calls[0]);
    }

    #[Test]
    public function aMissingParameterIsNull(): void
    {
        self::assertNull($this->store('ParameterNotFound')->get('a'));
    }

    #[Test]
    public function aRefusedReadIsAnErrorNotAMissingSecret(): void
    {
        $this->expectException(SecretStoreException::class);
        $this->expectExceptionMessage('/site/a');

        $this->store('AccessDeniedException')->get('a');
    }

    #[Test]
    public function savesAsSecureStringWithTheKey(): void
    {
        $this->store(['Version' => 1])->set('a', new SecretValue('one'));

        self::assertSame('PutParameter', $this->calls[0][0]);
        self::assertEquals(
            ['Name' => '/site/a', 'Value' => 'one', 'Type' => 'SecureString', 'Overwrite' => true, 'KeyId' => 'my-key'],
            $this->calls[0][1],
        );
    }

    #[Test]
    public function aFailedSaveDoesNotShowTheValue(): void
    {
        try {
            $this->store('ParameterLimitExceeded')->set('a', new SecretValue('s3cret'));
            self::fail('No exception.');
        } catch (SecretStoreException $e) {
            self::assertStringNotContainsString('s3cret', $e->getMessage());
        }
    }

    #[Test]
    public function deletingAMissingParameterDoesNothing(): void
    {
        $store = $this->store([], 'ParameterNotFound');
        $store->delete('a');
        $store->delete('a');

        self::assertSame(['DeleteParameter', ['Name' => '/site/a']], $this->calls[0]);
    }

    /**
     * @param array<string, mixed>|string $responses Each a body, or the type of an error
     */
    private function store(array|string ...$responses): ParameterStoreSecretStore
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

        return new ParameterStoreSecretStore(
            new SsmClient(['region' => 'us-east-1'], new class implements \AsyncAws\Core\Credentials\CredentialProvider {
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
