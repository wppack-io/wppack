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

/**
 * A secret that has to be asked for: dumping, logging, casting or encoding the
 * object never shows it, and it cannot be serialized, e.g. into a cache.
 *
 * The value is kept outside the object, since var_export() and an array cast
 * read even private properties.
 */
final class SecretValue implements \JsonSerializable
{
    public const MASK = '********';

    /** @var \WeakMap<self, string>|null */
    private static ?\WeakMap $values = null;

    public function __construct(#[\SensitiveParameter] string $value)
    {
        self::$values ??= new \WeakMap();
        self::$values[$this] = $value;
    }

    public function reveal(): string
    {
        return self::$values[$this] ?? throw new \LogicException('The secret value has not been initialized.');
    }

    public function isEmpty(): bool
    {
        return $this->reveal() === '';
    }

    /**
     * Compares in constant time.
     */
    public function equals(self $other): bool
    {
        return hash_equals($this->reveal(), $other->reveal());
    }

    public function jsonSerialize(): string
    {
        return self::MASK;
    }

    /**
     * @return array{value: string}
     */
    public function __debugInfo(): array
    {
        return ['value' => self::MASK];
    }

    /**
     * @return never
     */
    public function __serialize(): array
    {
        throw new \LogicException('A secret value cannot be serialized.');
    }

    /**
     * @param array<mixed> $data
     */
    public function __unserialize(array $data): void
    {
        throw new \LogicException('A secret value cannot be unserialized.');
    }

    private function __clone() {}
}
