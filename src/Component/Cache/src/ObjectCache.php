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

namespace WPPack\Component\Cache;

use WPPack\Component\Cache\Adapter\AdapterInterface;
use WPPack\Component\Cache\Adapter\HashableAdapterInterface;
use WPPack\Component\Cache\Strategy\HashStrategyInterface;

final class ObjectCache
{
    /** The header igbinary writes itself */
    private const IGBINARY_MARK = "\x00\x00\x00";

    /** A byte that begins neither a msgpack nor a PHP value */
    private const MSGPACK_MARK = "\xc1";

    /** @var array<string, array<string, mixed>> group => [key => value] */
    private array $runtime = [];

    /** @var array<string, true> */
    private array $globalGroups = [];

    /** @var array<string, true> */
    private array $nonPersistentGroups = [];

    private int $blogId = 0;

    private int $hits = 0;

    private int $misses = 0;

    /** @var array<string, array<string, string>> fullKey => [field => serialized value] */
    private array $hashState = [];

    private readonly ObjectCacheConfig $config;

    public function __construct(
        private readonly ?AdapterInterface $adapter,
        ObjectCacheConfig $config = new ObjectCacheConfig(),
    ) {
        $this->config = $config;
    }

    public function get(string|int $key, string $group = 'default', bool $force = false, bool &$found = false): mixed
    {
        $group = $this->normalizeGroup($group);
        $runtimeKey = $this->runtimeKey($key, $group);

        if (!$force && isset($this->runtime[$group][$runtimeKey])) {
            $found = true;
            ++$this->hits;

            return $this->runtime[$group][$runtimeKey];
        }

        if ($this->adapter !== null && !$this->isNonPersistent($group)) {
            $fullKey = $this->buildKey($key, $group);
            $strategy = $this->findHashStrategy($key, $group);

            if ($strategy !== null) {
                /** @var HashableAdapterInterface $adapter */
                $adapter = $this->adapter;
                $fields = $adapter->hashGetAll($fullKey);

                if ($fields !== []) {
                    $data = $strategy->deserialize($fields);
                    $this->runtime[$group][$runtimeKey] = $data;
                    $this->hashState[$fullKey] = $fields;
                    $found = true;
                    ++$this->hits;

                    return $data;
                }
            } else {
                $value = $this->adapter->get($fullKey);

                if ($value !== null) {
                    $data = $this->decode($value);

                    $this->runtime[$group][$runtimeKey] = $data;
                    $found = true;
                    ++$this->hits;

                    return $data;
                }
            }
        }

        $found = false;
        ++$this->misses;

        return false;
    }

    /**
     * @param list<string|int> $keys
     * @return array<string|int, mixed>
     */
    public function getMultiple(array $keys, string $group = 'default', bool $force = false): array
    {
        $group = $this->normalizeGroup($group);
        $results = [];
        $keysToFetch = [];

        foreach ($keys as $key) {
            $runtimeKey = $this->runtimeKey($key, $group);

            if (!$force && isset($this->runtime[$group][$runtimeKey])) {
                $results[$key] = $this->runtime[$group][$runtimeKey];
                ++$this->hits;
            } else {
                $keysToFetch[] = $key;
                $results[$key] = false;
            }
        }

        if ($keysToFetch !== [] && $this->adapter !== null && !$this->isNonPersistent($group)) {
            $fullKeys = [];
            foreach ($keysToFetch as $key) {
                $fullKeys[$key] = $this->buildKey($key, $group);
            }

            $fetched = $this->adapter->getMultiple(array_values($fullKeys));

            foreach ($keysToFetch as $key) {
                $fullKey = $fullKeys[$key];
                $value = $fetched[$fullKey] ?? null;

                if ($value !== null) {
                    $data = $this->decode($value);

                    $runtimeKey = $this->runtimeKey($key, $group);
                    $this->runtime[$group][$runtimeKey] = $data;
                    $results[$key] = $data;
                    ++$this->hits;
                } else {
                    ++$this->misses;
                }
            }
        } elseif ($keysToFetch !== []) {
            $this->misses += \count($keysToFetch);
        }

        return $results;
    }

    public function set(string|int $key, mixed $data, string $group = 'default', int $expiration = 0): bool
    {
        $group = $this->normalizeGroup($group);
        $runtimeKey = $this->runtimeKey($key, $group);

        $this->runtime[$group][$runtimeKey] = $data;

        if ($this->adapter !== null && !$this->isNonPersistent($group)) {
            $fullKey = $this->buildKey($key, $group);
            $strategy = $this->findHashStrategy($key, $group);

            if ($strategy !== null) {
                /** @var HashableAdapterInterface $adapter */
                $adapter = $this->adapter;

                $newFields = $strategy->serialize(\is_array($data) ? $data : []);
                $oldFields = $this->hashState[$fullKey] ?? null;

                if ($oldFields !== null) {
                    $toDelete = array_diff_key($oldFields, $newFields);
                    $toSet = array_diff_assoc($newFields, $oldFields);

                    if ($toDelete !== []) {
                        $adapter->hashDeleteMultiple($fullKey, array_keys($toDelete));
                    }

                    if ($toSet !== []) {
                        $adapter->hashSetMultiple($fullKey, $toSet);
                    }
                } else {
                    $adapter->hashDelete($fullKey);

                    if ($newFields !== []) {
                        $adapter->hashSetMultiple($fullKey, $newFields);
                    }
                }

                $this->hashState[$fullKey] = $newFields;

                return true;
            }

            return $this->adapter->set($fullKey, $this->encode($data), $this->clampTtl($expiration));
        }

        return true;
    }

    /**
     * @param array<string|int, mixed> $data
     * @return array<string|int, bool>
     */
    public function setMultiple(array $data, string $group = 'default', int $expiration = 0): array
    {
        $group = $this->normalizeGroup($group);
        $results = [];

        foreach ($data as $key => $value) {
            $runtimeKey = $this->runtimeKey($key, $group);
            $this->runtime[$group][$runtimeKey] = $value;
        }

        if ($this->adapter !== null && !$this->isNonPersistent($group)) {
            $serialized = [];
            $keyMap = [];
            foreach ($data as $key => $value) {
                $fullKey = $this->buildKey($key, $group);
                $serialized[$fullKey] = $this->encode($value);
                $keyMap[$fullKey] = $key;
            }

            $adapterResults = $this->adapter->setMultiple($serialized, $this->clampTtl($expiration));

            foreach ($adapterResults as $fullKey => $success) {
                $results[$keyMap[$fullKey]] = $success;
            }
        } else {
            foreach ($data as $key => $value) {
                $results[$key] = true;
            }
        }

        return $results;
    }

    public function add(string|int $key, mixed $data, string $group = 'default', int $expiration = 0): bool
    {
        $group = $this->normalizeGroup($group);
        $runtimeKey = $this->runtimeKey($key, $group);

        if (isset($this->runtime[$group][$runtimeKey])) {
            return false;
        }

        if ($this->adapter !== null && !$this->isNonPersistent($group)) {
            $fullKey = $this->buildKey($key, $group);

            // WordPress stores alloptions with wp_cache_add()
            if ($this->findHashStrategy($key, $group) !== null) {
                /** @var HashableAdapterInterface $adapter */
                $adapter = $this->adapter;

                return $adapter->hashGetAll($fullKey) === [] && $this->set($key, $data, $group, $expiration);
            }

            $result = $this->adapter->add($fullKey, $this->encode($data), $this->clampTtl($expiration));

            if (!$result) {
                return false;
            }
        }

        $this->runtime[$group][$runtimeKey] = $data;

        return true;
    }

    /**
     * @param array<string|int, mixed> $data
     * @return array<string|int, bool>
     */
    public function addMultiple(array $data, string $group = 'default', int $expiration = 0): array
    {
        $results = [];

        foreach ($data as $key => $value) {
            $results[$key] = $this->add($key, $value, $group, $expiration);
        }

        return $results;
    }

    public function replace(string|int $key, mixed $data, string $group = 'default', int $expiration = 0): bool
    {
        $group = $this->normalizeGroup($group);
        $runtimeKey = $this->runtimeKey($key, $group);

        $exists = isset($this->runtime[$group][$runtimeKey]);

        if (!$exists && $this->adapter !== null && !$this->isNonPersistent($group)) {
            $fullKey = $this->buildKey($key, $group);
            $exists = $this->adapter->get($fullKey) !== null;
        }

        if (!$exists) {
            return false;
        }

        return $this->set($key, $data, $group, $expiration);
    }

    public function delete(string|int $key, string $group = 'default'): bool
    {
        $group = $this->normalizeGroup($group);
        $runtimeKey = $this->runtimeKey($key, $group);

        unset($this->runtime[$group][$runtimeKey]);

        if ($this->adapter !== null && !$this->isNonPersistent($group)) {
            $fullKey = $this->buildKey($key, $group);
            $strategy = $this->findHashStrategy($key, $group);

            if ($strategy !== null) {
                /** @var HashableAdapterInterface $adapter */
                $adapter = $this->adapter;
                unset($this->hashState[$fullKey]);

                return $adapter->hashDelete($fullKey);
            }

            return $this->adapter->delete($fullKey);
        }

        return true;
    }

    /**
     * @param list<string|int> $keys
     * @return array<string|int, bool>
     */
    public function deleteMultiple(array $keys, string $group = 'default'): array
    {
        $group = $this->normalizeGroup($group);
        $results = [];

        foreach ($keys as $key) {
            $runtimeKey = $this->runtimeKey($key, $group);
            unset($this->runtime[$group][$runtimeKey]);
        }

        if ($this->adapter !== null && !$this->isNonPersistent($group)) {
            $fullKeys = [];
            $keyMap = [];
            foreach ($keys as $key) {
                $fullKey = $this->buildKey($key, $group);
                $fullKeys[] = $fullKey;
                $keyMap[$fullKey] = $key;
            }

            $adapterResults = $this->adapter->deleteMultiple($fullKeys);

            foreach ($adapterResults as $fullKey => $success) {
                $results[$keyMap[$fullKey]] = $success;
            }
        } else {
            foreach ($keys as $key) {
                $results[$key] = true;
            }
        }

        return $results;
    }

    public function increment(string|int $key, int $offset = 1, string $group = 'default'): int|false
    {
        $group = $this->normalizeGroup($group);
        $runtimeKey = $this->runtimeKey($key, $group);

        if (!isset($this->runtime[$group][$runtimeKey])) {
            if ($this->adapter !== null && !$this->isNonPersistent($group)) {
                $fullKey = $this->buildKey($key, $group);
                $value = $this->adapter->get($fullKey);

                if ($value !== null) {
                    $this->runtime[$group][$runtimeKey] = $this->decode($value);
                }
            }
        }

        if (!isset($this->runtime[$group][$runtimeKey]) || !\is_numeric($this->runtime[$group][$runtimeKey])) {
            return false;
        }

        $current = (int) $this->runtime[$group][$runtimeKey];
        $newValue = max(0, $current + $offset);
        $this->runtime[$group][$runtimeKey] = $newValue;

        if ($this->adapter !== null && !$this->isNonPersistent($group)) {
            $fullKey = $this->buildKey($key, $group);

            // Stored as digits (see encode()), the adapter counts itself and
            // keeps the expiration
            $counted = null;

            if (ctype_digit(rtrim((string) $this->adapter->get($fullKey)))) {
                $counted = $newValue >= $current
                    ? $this->adapter->increment($fullKey, $newValue - $current)
                    : $this->adapter->decrement($fullKey, $current - $newValue);

                // Another request has decremented it too; WordPress stops at 0
                if ($counted !== null && $counted < 0) {
                    $this->adapter->increment($fullKey, -$counted);
                }
            }

            if ($counted === null) {
                $this->adapter->set($fullKey, $this->encode($newValue));
            }
        }

        return $newValue;
    }

    public function decrement(string|int $key, int $offset = 1, string $group = 'default'): int|false
    {
        return $this->increment($key, -$offset, $group);
    }

    public function flush(): bool
    {
        $this->runtime = [];
        $this->hashState = [];

        if ($this->adapter !== null) {
            return $this->adapter->flush($this->config->prefix);
        }

        return true;
    }

    public function flushGroup(string $group): bool
    {
        $group = $this->normalizeGroup($group);
        unset($this->runtime[$group]);

        if ($this->adapter !== null && !$this->isNonPersistent($group)) {
            $groupPrefix = $this->buildGroupPrefix($group);

            foreach (array_keys($this->hashState) as $fullKey) {
                if (str_starts_with($fullKey, $groupPrefix)) {
                    unset($this->hashState[$fullKey]);
                }
            }

            return $this->adapter->flush($groupPrefix);
        }

        return true;
    }

    public function flushRuntime(): bool
    {
        $this->runtime = [];
        $this->hashState = [];

        return true;
    }

    public function supports(string $feature): bool
    {
        return match ($feature) {
            'add_multiple', 'set_multiple', 'get_multiple', 'delete_multiple',
            'flush_runtime', 'flush_group' => true,
            'hash_alloptions' => $this->config->hashStrategies !== []
                && $this->adapter instanceof HashableAdapterInterface,
            default => false,
        };
    }

    /** @param list<string> $groups */
    public function addGlobalGroups(array $groups): void
    {
        foreach ($groups as $group) {
            $this->globalGroups[$group] = true;
        }
    }

    /** @param list<string> $groups */
    public function addNonPersistentGroups(array $groups): void
    {
        foreach ($groups as $group) {
            $this->nonPersistentGroups[$group] = true;
        }
    }

    public function switchToBlog(int $blogId): void
    {
        $this->blogId = $blogId;
    }

    public function getMetrics(): ObjectCacheMetrics
    {
        return new ObjectCacheMetrics(
            hits: $this->hits,
            misses: $this->misses,
            adapterName: $this->adapter?->getName(),
        );
    }

    /**
     * @return array<string, int> group => entry count
     */
    public function getGroupStats(): array
    {
        $stats = [];
        foreach ($this->runtime as $group => $entries) {
            $stats[$group] = \count($entries);
        }

        arsort($stats);

        return $stats;
    }

    public function close(): void
    {
        $this->adapter?->close();
    }

    private function normalizeGroup(string $group): string
    {
        return $group === '' ? 'default' : $group;
    }

    private function isGlobal(string $group): bool
    {
        return isset($this->globalGroups[$group]);
    }

    private function isNonPersistent(string $group): bool
    {
        return isset($this->nonPersistentGroups[$group]);
    }

    private function buildKey(string|int $key, string $group): string
    {
        $blogId = $this->isGlobal($group) ? 0 : $this->blogId;

        return $this->config->prefix . $blogId . ':' . $group . ':' . $key;
    }

    private function buildGroupPrefix(string $group): string
    {
        $blogId = $this->isGlobal($group) ? 0 : $this->blogId;

        return $this->config->prefix . $blogId . ':' . $group . ':';
    }

    private function runtimeKey(string|int $key, string $group): string
    {
        $blogId = $this->isGlobal($group) ? 0 : $this->blogId;

        return $blogId . ':' . $key;
    }

    private function findHashStrategy(string|int $key, string $group): ?HashStrategyInterface
    {
        if (!$this->adapter instanceof HashableAdapterInterface) {
            return null;
        }

        $keyString = (string) $key;
        foreach ($this->config->hashStrategies as $strategy) {
            if ($strategy->supports($keyString, $group)) {
                return $strategy;
            }
        }

        return null;
    }

    /**
     * An adapter stores strings. The value names its format, so that values
     * written before the setting changed stay readable.
     */
    private function encode(mixed $data): string
    {
        return match (true) {
            // For the adapter to be able to increment it
            \is_int($data) && $data >= 0 => (string) $data,
            $this->config->serializer === 'igbinary' && \function_exists('igbinary_serialize') => (string) \igbinary_serialize($data),
            $this->config->serializer === 'msgpack' && \function_exists('msgpack_pack') => self::MSGPACK_MARK . \msgpack_pack($data),
            default => \serialize($data),
        };
    }

    private function decode(string $value): mixed
    {
        return match (true) {
            // Memcached leaves a space when a decrement takes a digit away
            ctype_digit(rtrim($value)) => (int) $value,
            // Below 0 for the moment two requests decrement it (see increment())
            preg_match('/^-\d+$/D', $value) === 1 => 0,
            str_starts_with($value, self::IGBINARY_MARK) => \function_exists('igbinary_unserialize') ? \igbinary_unserialize($value) : false,
            str_starts_with($value, self::MSGPACK_MARK) => \function_exists('msgpack_unpack') ? \msgpack_unpack(substr($value, 1)) : false,
            default => \unserialize($value),
        };
    }

    private function clampTtl(int $ttl): int
    {
        if ($this->config->maxTtl === null || $this->config->maxTtl <= 0) {
            return $ttl;
        }

        if ($ttl < 0) {
            return $ttl;
        }

        if ($ttl === 0 || $ttl > $this->config->maxTtl) {
            return $this->config->maxTtl;
        }

        return $ttl;
    }
}
