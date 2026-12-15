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

namespace WPPack\Component\Secret\Tests\Encryption;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use WPPack\Component\Secret\Encryption\SecretEncrypter;
use WPPack\Component\Secret\Encryption\SecretKey;
use WPPack\Component\Secret\Exception\DecryptionFailedException;
use WPPack\Component\Secret\Exception\InvalidKeyException;

#[CoversClass(SecretEncrypter::class)]
#[CoversClass(SecretKey::class)]
final class SecretEncrypterTest extends TestCase
{
    protected function tearDown(): void
    {
        putenv('WPPACK_SECRET_KEY');
        putenv('WPPACK_SECRET_PREVIOUS_KEYS');
    }

    #[Test]
    #[DataProvider('values')]
    public function roundTrip(string $value): void
    {
        $encrypter = new SecretEncrypter(SecretKey::generate());
        $encrypted = $encrypter->encrypt($value, 'place');

        self::assertTrue(SecretEncrypter::isEncrypted($encrypted));
        self::assertTrue($encrypter->isCurrent($encrypted));
        self::assertNotSame($encrypted, $encrypter->encrypt($value, 'place'));
        self::assertSame($value, $encrypter->decrypt($encrypted, 'place'));
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function values(): iterable
    {
        yield 'empty' => [''];
        yield 'text' => ['パスワード:/@'];
        yield 'binary' => ["\0\xff" . random_bytes(5000)];
    }

    #[Test]
    public function aPreviousKeyDecryptsButIsNotCurrent(): void
    {
        $old = SecretKey::generate();
        $encrypted = (new SecretEncrypter($old))->encrypt('value', 'place');
        $encrypter = new SecretEncrypter(SecretKey::generate(), [SecretKey::generate(), $old]);

        self::assertFalse($encrypter->isCurrent($encrypted));
        self::assertSame('value', $encrypter->decrypt($encrypted, 'place'));
    }

    #[Test]
    public function anotherPlaceCannotBeDecrypted(): void
    {
        $encrypter = new SecretEncrypter(SecretKey::generate());

        $this->expectException(DecryptionFailedException::class);
        $encrypter->decrypt($encrypter->encrypt('value', 'a'), 'b');
    }

    #[Test]
    public function anUnknownKeyIsNamedInTheError(): void
    {
        $encrypted = (new SecretEncrypter(SecretKey::generate()))->encrypt('value', 'place');

        $this->expectException(DecryptionFailedException::class);
        $this->expectExceptionMessage('WPPACK_SECRET_KEY');
        (new SecretEncrypter(SecretKey::generate()))->decrypt($encrypted, 'place');
    }

    #[Test]
    #[DataProvider('damage')]
    public function damagedValuesFail(\Closure $damage): void
    {
        $encrypter = new SecretEncrypter(SecretKey::generate());

        $this->expectException(DecryptionFailedException::class);
        $encrypter->decrypt($damage($encrypter->encrypt('value', 'place')), 'place');
    }

    /**
     * @return iterable<string, array{\Closure(string): string}>
     */
    public static function damage(): iterable
    {
        yield 'changed' => [static fn(string $v): string => substr($v, 0, -8) . strrev(substr($v, -8)) . 'AAAA'];
        yield 'cut' => [static fn(string $v): string => substr($v, 0, 40)];
        yield 'no payload' => [static fn(string $v): string => implode(':', \array_slice(explode(':', $v), 0, 3))];
        yield 'not base64' => [static fn(string $v): string => $v . '!'];
        yield 'plain text' => [static fn(): string => 'value'];
    }

    #[Test]
    public function readsTheKeysFromTheEnvironment(): void
    {
        self::assertNull(SecretEncrypter::fromEnvironment());

        $old = SecretKey::generate();
        $encrypted = (new SecretEncrypter($old))->encrypt('value', 'place');

        putenv('WPPACK_SECRET_KEY=' . SecretKey::generate()->toBase64());
        putenv('WPPACK_SECRET_PREVIOUS_KEYS=' . SecretKey::generate()->toBase64() . ', ' . $old->toBase64());

        self::assertSame('value', SecretEncrypter::fromEnvironment()?->decrypt($encrypted, 'place'));
    }

    #[Test]
    public function aMalformedKeyIsAnErrorThatDoesNotShowIt(): void
    {
        putenv('WPPACK_SECRET_KEY=too-short');

        try {
            SecretEncrypter::fromEnvironment();
            self::fail('No exception.');
        } catch (InvalidKeyException $e) {
            self::assertStringNotContainsString('too-short', $e->getMessage());
        }
    }
}
