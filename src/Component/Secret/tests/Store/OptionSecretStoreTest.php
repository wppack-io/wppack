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

namespace WPPack\Component\Secret\Tests\Store;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;
use WPPack\Component\Secret\Encryption\SecretEncrypter;
use WPPack\Component\Secret\Encryption\SecretKey;
use WPPack\Component\Secret\Exception\DecryptionFailedException;
use WPPack\Component\Secret\Exception\SecretStoreException;
use WPPack\Component\Secret\SecretValue;
use WPPack\Component\Secret\Store\OptionSecretStore;

#[CoversClass(OptionSecretStore::class)]
final class OptionSecretStoreTest extends TestCase
{
    private OptionSecretStore $store;

    protected function setUp(): void
    {
        $this->store = new OptionSecretStore(new SecretEncrypter(SecretKey::generate()));
    }

    protected function tearDown(): void
    {
        delete_option('wppack_secret_api/token');
        delete_option('wppack_secret_other');
    }

    #[Test]
    public function secretIsSavedReplacedAndDeleted(): void
    {
        self::assertNull($this->store->get('api/token'));

        $this->store->set('api/token', new SecretValue('one'));
        self::assertSame('one', $this->store->get('api/token')?->reveal());
        self::assertStringNotContainsString('one', (string) get_option('wppack_secret_api/token'));
        self::assertArrayNotHasKey('wppack_secret_api/token', wp_load_alloptions(true));

        $this->store->set('api/token', new SecretValue('two'));
        $this->store->set('api/token', new SecretValue('two'));
        self::assertSame('two', $this->store->get('api/token')?->reveal());

        $this->store->delete('api/token');
        $this->store->delete('api/token');
        self::assertNull($this->store->get('api/token'));
    }

    #[Test]
    public function aSecretCopiedToAnotherNameDoesNotDecrypt(): void
    {
        $this->store->set('api/token', new SecretValue('one'));
        update_option('wppack_secret_other', get_option('wppack_secret_api/token'));

        $this->expectException(DecryptionFailedException::class);
        $this->store->get('other');
    }

    #[Test]
    #[TestWith([''])]
    #[TestWith(['Token'])]
    #[TestWith(["token\n"])]
    public function namesThatCouldCollideAreRefused(string $name): void
    {
        $this->expectException(SecretStoreException::class);
        $this->store->set($name, new SecretValue('one'));
    }

    #[Test]
    public function namesThatAreTooLongAreRefused(): void
    {
        $this->expectException(SecretStoreException::class);
        $this->store->get(str_repeat('a', 200));
    }
}
