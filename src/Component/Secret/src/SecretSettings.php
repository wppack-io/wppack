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

namespace WPPack\Component\Secret;

use WPPack\Component\Secret\Encryption\SecretEncrypter;
use WPPack\Component\Secret\Exception\DecryptionFailedException;
use WPPack\Component\Secret\Exception\InvalidKeyException;

/**
 * The secrets among the settings of one option.
 *
 * On the way to the browser mask() hides them, and on the way back keep() puts
 * the stored ones in place of the masks. Neither needs to decrypt, so a screen
 * works, and loses nothing, even when the key is missing.
 *
 * In the option they are encrypted if there is a key, and stored as they are
 * if there is none. Values saved before there was a key are read as they are,
 * and encrypted on the next save, as are those of a previous key.
 */
final readonly class SecretSettings
{
    /** What a settings screen shows, and sends back, in place of a stored secret */
    public const MASK = SecretValue::MASK;

    public function __construct(
        private string $option,
        private ?SecretEncrypter $encrypter,
    ) {}

    /**
     * @throws InvalidKeyException
     */
    public static function fromEnvironment(string $option): self
    {
        return new self($option, SecretEncrypter::fromEnvironment());
    }

    /**
     * @param array<string, mixed> $values
     * @param list<string>         $names
     *
     * @return array<string, mixed>
     */
    public static function mask(array $values, array $names): array
    {
        foreach ($names as $name) {
            if (!\in_array($values[$name] ?? '', ['', null, false], true)) {
                $values[$name] = self::MASK;
            }
        }

        return $values;
    }

    /**
     * Puts the stored secrets in place of the masks. A mask without a stored
     * secret is dropped.
     *
     * @param array<string, mixed> $submitted
     * @param array<string, mixed> $stored
     * @param list<string>         $names
     *
     * @return array<string, mixed>
     */
    public static function keep(#[\SensitiveParameter] array $submitted, array $stored, array $names): array
    {
        foreach ($names as $name) {
            if (($submitted[$name] ?? null) !== self::MASK) {
                continue;
            }

            if (isset($stored[$name])) {
                $submitted[$name] = $stored[$name];
            } else {
                unset($submitted[$name]);
            }
        }

        return $submitted;
    }

    /**
     * Encrypts a value to store it at a path of the option, e.g. "dsn" or
     * "providers.google.client_secret".
     */
    public function encrypt(#[\SensitiveParameter] string $value, string $path): string
    {
        if ($this->encrypter === null || $value === '' || $this->encrypter->isCurrent($value)) {
            return $value;
        }

        if (SecretEncrypter::isEncrypted($value)) {
            try {
                $value = $this->decrypt($value, $path);
            } catch (DecryptionFailedException) {
                // Its key may come back.
                return $value;
            }
        }

        return $this->encrypter->encrypt($value, $this->context($path));
    }

    /**
     * @throws DecryptionFailedException
     */
    public function decrypt(#[\SensitiveParameter] string $value, string $path): string
    {
        if (!SecretEncrypter::isEncrypted($value)) {
            return $value;
        }

        if ($this->encrypter === null) {
            throw new DecryptionFailedException(\sprintf('The secret "%s" is encrypted, but %s is not set.', $this->context($path), SecretEncrypter::KEY_NAME));
        }

        return $this->encrypter->decrypt($value, $this->context($path));
    }

    /**
     * Reads a stored value where a missing key must not bring the site down:
     * a secret that does not decrypt is reported, and treated as not set.
     */
    public function read(#[\SensitiveParameter] mixed $value, string $path): string
    {
        try {
            return \is_scalar($value) ? $this->decrypt((string) $value, $path) : '';
        } catch (DecryptionFailedException $e) {
            trigger_error($e->getMessage(), \E_USER_WARNING);

            return '';
        }
    }

    /**
     * @param array<string, mixed> $values
     * @param list<string>         $names
     * @param string               $path   Where in the option the values are
     *
     * @return array<string, mixed>
     */
    public function encryptFields(#[\SensitiveParameter] array $values, array $names, string $path): array
    {
        return $this->map($values, $names, $path, $this->encrypt(...));
    }

    /**
     * @param array<string, mixed> $values
     * @param list<string>         $names
     * @param string               $path   Where in the option the values are
     *
     * @return array<string, mixed>
     *
     * @throws DecryptionFailedException
     */
    public function decryptFields(#[\SensitiveParameter] array $values, array $names, string $path): array
    {
        return $this->map($values, $names, $path, $this->decrypt(...));
    }

    /**
     * @param array<string, mixed>             $values
     * @param list<string>                     $names
     * @param \Closure(string, string): string $convert
     *
     * @return array<string, mixed>
     */
    private function map(#[\SensitiveParameter] array $values, array $names, string $path, \Closure $convert): array
    {
        foreach ($names as $name) {
            if (\is_string($values[$name] ?? null)) {
                $values[$name] = $convert($values[$name], $path . '.' . $name);
            }
        }

        return $values;
    }

    private function context(string $path): string
    {
        return $this->option . ':' . $path;
    }
}
