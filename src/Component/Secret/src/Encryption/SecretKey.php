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

namespace WPPack\Component\Secret\Encryption;

use WPPack\Component\Secret\Exception\InvalidKeyException;
use WPPack\Component\Secret\SecretValue;

/**
 * A 256-bit key. Its ID is derived from it, and is safe to store next to what
 * it encrypts.
 */
final readonly class SecretKey
{
    private SecretValue $bytes;

    public string $id;

    private function __construct(#[\SensitiveParameter] string $bytes)
    {
        $this->bytes = new SecretValue($bytes);
        $this->id = substr(sodium_bin2hex(sodium_crypto_generichash('wppack-secret-key-id', $bytes)), 0, 16);
    }

    public static function generate(): self
    {
        return new self(sodium_crypto_aead_xchacha20poly1305_ietf_keygen());
    }

    /**
     * @throws InvalidKeyException
     */
    public static function fromBase64(#[\SensitiveParameter] string $encoded): self
    {
        $bytes = base64_decode(trim($encoded), true);

        if ($bytes === false || \strlen($bytes) !== \SODIUM_CRYPTO_AEAD_XCHACHA20POLY1305_IETF_KEYBYTES) {
            throw new InvalidKeyException('A secret key has to be 32 random bytes encoded in base64, e.g. the output of "openssl rand -base64 32".');
        }

        return new self($bytes);
    }

    public function toBase64(): string
    {
        return base64_encode($this->bytes->reveal());
    }

    /**
     * @internal
     */
    public function bytes(): string
    {
        return $this->bytes->reveal();
    }
}
