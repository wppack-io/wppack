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

namespace WPPack\Component\Secret\Store;

use WPPack\Component\Option\OptionManager;
use WPPack\Component\Secret\Encryption\SecretEncrypter;
use WPPack\Component\Secret\Exception\SecretStoreException;
use WPPack\Component\Secret\SecretStoreInterface;
use WPPack\Component\Secret\SecretValue;

/**
 * Keeps each secret encrypted in an option of its own, which is not autoloaded.
 */
final readonly class OptionSecretStore implements SecretStoreInterface
{
    /** Length of wp_options.option_name */
    private const MAX_LENGTH = 191;

    public function __construct(
        private SecretEncrypter $encrypter,
        private OptionManager $options = new OptionManager(),
        private string $prefix = 'wppack_secret_',
    ) {}

    public function get(string $name): ?SecretValue
    {
        $option = $this->option($name);
        $stored = $this->options->get($option);

        if ($stored === false) {
            return null;
        }

        return new SecretValue($this->encrypter->decrypt(\is_string($stored) ? $stored : '', $option));
    }

    public function set(string $name, SecretValue $value): void
    {
        $option = $this->option($name);

        // The result differs on every call, so false is never "unchanged".
        if (!$this->options->update($option, $this->encrypter->encrypt($value->reveal(), $option), false)) {
            throw new SecretStoreException(\sprintf('The secret "%s" could not be saved.', $name));
        }
    }

    public function delete(string $name): void
    {
        $option = $this->option($name);

        if (!$this->options->delete($option) && $this->options->get($option) !== false) {
            throw new SecretStoreException(\sprintf('The secret "%s" could not be deleted.', $name));
        }
    }

    /**
     * The names of options do not differ in case, so neither may those here.
     */
    private function option(string $name): string
    {
        $option = $this->prefix . $name;

        if (preg_match('#\A[a-z0-9_./-]+\z#', $name) !== 1 || \strlen($option) > self::MAX_LENGTH) {
            throw new SecretStoreException(\sprintf(
                'The name of a secret may have lowercase letters, digits and "_./-", up to %d characters; "%s" given.',
                self::MAX_LENGTH - \strlen($this->prefix),
                $name,
            ));
        }

        return $option;
    }
}
