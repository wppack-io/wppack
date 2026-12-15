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

use WPPack\Component\Secret\Exception\DecryptionFailedException;
use WPPack\Component\Secret\Exception\InvalidKeyException;

/**
 * Encrypts with XChaCha20-Poly1305.
 *
 * The result names its key, so that a replaced key can still decrypt, and is
 * bound to a context, the place it is stored at: copied to another place, it
 * does not decrypt.
 */
final readonly class SecretEncrypter
{
    public const KEY_NAME = 'WPPACK_SECRET_KEY';
    public const PREVIOUS_KEYS_NAME = 'WPPACK_SECRET_PREVIOUS_KEYS';

    private const PREFIX = 'wppack-secret:v1:';

    /** @var array<string, SecretKey> */
    private array $keys;

    /**
     * @param SecretKey       $key          The key to encrypt with
     * @param list<SecretKey> $previousKeys Keys that only decrypt
     */
    public function __construct(
        private SecretKey $key,
        array $previousKeys = [],
    ) {
        $keys = [];
        foreach ([$key, ...$previousKeys] as $candidate) {
            $keys[$candidate->id] = $candidate;
        }
        $this->keys = $keys;
    }

    /**
     * Reads the keys from constants or environment variables. Returns null
     * when no key is set; a malformed one is an error, so that a typo does
     * not turn the encryption off.
     *
     * @throws InvalidKeyException
     */
    public static function fromEnvironment(): ?self
    {
        $key = self::readEnvironment(self::KEY_NAME);
        if ($key === '') {
            return null;
        }

        $previous = array_filter(array_map(trim(...), explode(',', self::readEnvironment(self::PREVIOUS_KEYS_NAME))));

        return new self(
            SecretKey::fromBase64($key),
            array_values(array_map(SecretKey::fromBase64(...), $previous)),
        );
    }

    public function encrypt(#[\SensitiveParameter] string $value, string $context): string
    {
        $nonce = random_bytes(\SODIUM_CRYPTO_AEAD_XCHACHA20POLY1305_IETF_NPUBBYTES);
        $encrypted = sodium_crypto_aead_xchacha20poly1305_ietf_encrypt($value, self::PREFIX . $context, $nonce, $this->key->bytes());

        return self::PREFIX . $this->key->id . ':' . sodium_bin2base64($nonce . $encrypted, \SODIUM_BASE64_VARIANT_URLSAFE_NO_PADDING);
    }

    /**
     * @throws DecryptionFailedException
     */
    public function decrypt(string $encrypted, string $context): string
    {
        if (!self::isEncrypted($encrypted)) {
            throw new DecryptionFailedException(\sprintf('The value of "%s" is not encrypted.', $context));
        }

        [$id, $payload] = explode(':', substr($encrypted, \strlen(self::PREFIX)), 2) + [1 => ''];
        $key = $this->keys[$id] ?? throw new DecryptionFailedException(\sprintf(
            'The secret "%s" was encrypted with a key that is neither %s nor among %s.',
            $context,
            self::KEY_NAME,
            self::PREVIOUS_KEYS_NAME,
        ));

        try {
            $bytes = sodium_base642bin($payload, \SODIUM_BASE64_VARIANT_URLSAFE_NO_PADDING);
            $value = sodium_crypto_aead_xchacha20poly1305_ietf_decrypt(
                substr($bytes, \SODIUM_CRYPTO_AEAD_XCHACHA20POLY1305_IETF_NPUBBYTES),
                self::PREFIX . $context,
                substr($bytes, 0, \SODIUM_CRYPTO_AEAD_XCHACHA20POLY1305_IETF_NPUBBYTES),
                $key->bytes(),
            );
        } catch (\SodiumException) {
            $value = false;
        }

        if (!\is_string($value)) {
            throw new DecryptionFailedException(\sprintf('The secret "%s" has been altered, or belongs to another place.', $context));
        }

        return $value;
    }

    public static function isEncrypted(string $value): bool
    {
        return str_starts_with($value, self::PREFIX);
    }

    /**
     * Whether the value was encrypted with the key in use, not a previous one.
     */
    public function isCurrent(string $encrypted): bool
    {
        return str_starts_with($encrypted, self::PREFIX . $this->key->id . ':');
    }

    private static function readEnvironment(string $name): string
    {
        $value = \defined($name) ? \constant($name) : ($_ENV[$name] ?? getenv($name));

        return \is_string($value) ? trim($value) : '';
    }
}
