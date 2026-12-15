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

namespace WPPack\Component\Secret\Tests;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use WPPack\Component\Secret\Encryption\SecretEncrypter;
use WPPack\Component\Secret\Encryption\SecretKey;
use WPPack\Component\Secret\Exception\DecryptionFailedException;
use WPPack\Component\Secret\SecretSettings;

#[CoversClass(SecretSettings::class)]
final class SecretSettingsTest extends TestCase
{
    #[Test]
    public function masksOnlySecretsThatAreSet(): void
    {
        self::assertSame(
            ['user' => 'me', 'password' => SecretSettings::MASK, 'token' => ''],
            SecretSettings::mask(['user' => 'me', 'password' => '0', 'token' => ''], ['password', 'token', 'absent']),
        );
    }

    #[Test]
    public function keepsMaskedSecretsReplacesTypedOnesAndRemovesEmptyOnes(): void
    {
        $stored = ['a' => 'old', 'b' => 'old', 'c' => 'old'];
        $submitted = ['a' => SecretSettings::MASK, 'b' => 'new', 'c' => '', 'd' => SecretSettings::MASK];

        self::assertSame(
            ['a' => 'old', 'b' => 'new', 'c' => ''],
            SecretSettings::keep($submitted, $stored, ['a', 'b', 'c', 'd']),
        );
    }

    #[Test]
    public function withoutAKeyValuesStayAsTheyAre(): void
    {
        $settings = new SecretSettings('option', null);

        self::assertSame('value', $settings->encrypt('value', 'dsn'));
        self::assertSame('value', $settings->decrypt('value', 'dsn'));
        self::assertSame('value', $settings->read('value', 'dsn'));
    }

    #[Test]
    public function encryptsPlainTextOnceAndLeavesEmptyValues(): void
    {
        $settings = new SecretSettings('option', new SecretEncrypter(SecretKey::generate()));
        $encrypted = $settings->encrypt('value', 'dsn');

        self::assertTrue(SecretEncrypter::isEncrypted($encrypted));
        self::assertSame($encrypted, $settings->encrypt($encrypted, 'dsn'));
        self::assertSame('value', $settings->read($encrypted, 'dsn'));
        self::assertSame('plain', $settings->read('plain', 'dsn'));
        self::assertSame('', $settings->encrypt('', 'dsn'));
        self::assertSame('', $settings->read(null, 'dsn'));
    }

    #[Test]
    public function convertsTheNamedFieldsOnly(): void
    {
        $settings = new SecretSettings('option', new SecretEncrypter(SecretKey::generate()));
        $values = ['user' => 'me', 'password' => 'value'];
        $encrypted = $settings->encryptFields($values, ['password', 'absent'], 'fields');

        self::assertSame('me', $encrypted['user']);
        self::assertSame('value', $settings->decrypt($encrypted['password'], 'fields.password'));
        self::assertSame($values, $settings->decryptFields($encrypted, ['password', 'absent'], 'fields'));
    }

    #[Test]
    public function aSaveMovesAValueToTheCurrentKey(): void
    {
        $old = SecretKey::generate();
        $encrypted = (new SecretSettings('option', new SecretEncrypter($old)))->encrypt('value', 'dsn');

        $new = new SecretEncrypter(SecretKey::generate(), [$old]);
        $moved = (new SecretSettings('option', $new))->encrypt($encrypted, 'dsn');

        self::assertTrue($new->isCurrent($moved));
        self::assertSame('value', $new->decrypt($moved, 'option:dsn'));
    }

    #[Test]
    public function aLostKeyIsReportedAndTheValueKept(): void
    {
        $encrypted = (new SecretSettings('option', new SecretEncrypter(SecretKey::generate())))->encrypt('value', 'dsn');

        foreach ([null, new SecretEncrypter(SecretKey::generate())] as $encrypter) {
            $settings = new SecretSettings('option', $encrypter);
            self::assertSame($encrypted, $settings->encrypt($encrypted, 'dsn'));

            $warnings = [];
            set_error_handler(static function (int $level, string $message) use (&$warnings): bool {
                $warnings[] = [$level, $message];

                return true;
            });
            try {
                self::assertSame('', $settings->read($encrypted, 'dsn'));
            } finally {
                restore_error_handler();
            }
            self::assertSame(\E_USER_WARNING, $warnings[0][0] ?? null);
            self::assertStringContainsString('option:dsn', $warnings[0][1] ?? '');

            try {
                $settings->decrypt($encrypted, 'dsn');
                self::fail('No exception.');
            } catch (DecryptionFailedException $e) {
                self::assertStringContainsString('WPPACK_SECRET_KEY', $e->getMessage());
            }
        }
    }
}
