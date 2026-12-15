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

namespace WPPack\Tests\Support;

use PHPUnit\Framework\Attributes\After;
use WPPack\Component\Secret\Encryption\SecretEncrypter;
use WPPack\Component\Secret\Encryption\SecretKey;

/**
 * Sets the key that settings are encrypted with, for one test.
 */
trait SecretKeyTrait
{
    private static function useSecretKey(?SecretKey $key): void
    {
        putenv(SecretEncrypter::KEY_NAME . ($key === null ? '' : '=' . $key->toBase64()));
    }

    #[After]
    protected function removeSecretKey(): void
    {
        self::useSecretKey(null);
    }

    private static function assertNoPlainText(string $secret, mixed $stored): void
    {
        self::assertStringNotContainsString($secret, (string) json_encode($stored, \JSON_UNESCAPED_SLASHES));
        self::assertStringContainsString('wppack-secret:v1:', (string) json_encode($stored));
    }
}
