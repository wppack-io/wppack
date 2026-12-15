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

use AsyncAws\SecretsManager\SecretsManagerClient;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use WPPack\Component\Secret\Bridge\SecretsManager\SecretsManagerSecretStore;
use WPPack\Component\Secret\SecretValue;
use WPPack\Tests\Support\AwsEmulatorTrait;

#[CoversClass(SecretsManagerSecretStore::class)]
final class SecretsManagerSecretStoreEmulatorTest extends TestCase
{
    use AwsEmulatorTrait;

    #[Test]
    public function secretIsSavedReplacedAndDeleted(): void
    {
        $store = new SecretsManagerSecretStore(self::awsClient(SecretsManagerClient::class), '/' . self::uniqueName('wppack') . '/');

        self::assertNull($store->get('token'));
        $store->delete('token');

        $store->set('token', new SecretValue('パスワード'));
        self::assertSame('パスワード', $store->get('token')?->reveal());

        $store->set('token', new SecretValue('two'));
        self::assertSame('two', $store->get('token')?->reveal());

        $store->delete('token');
        self::assertNull($store->get('token'));
    }
}
