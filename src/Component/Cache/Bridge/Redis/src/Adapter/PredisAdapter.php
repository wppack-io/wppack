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

namespace WPPack\Component\Cache\Bridge\Redis\Adapter;

use Predis\Client;
use Predis\Command\RawCommand;
use Predis\Connection\Cluster\RedisCluster;
use Predis\Response\ServerException;
use WPPack\Component\Cache\Adapter\AbstractHashableAdapter;

final class PredisAdapter extends AbstractHashableAdapter
{
    private ?Client $client = null;

    /**
     * @param array<string, mixed> $connectionParams
     */
    public function __construct(
        private readonly array $connectionParams,
    ) {
        $this->asyncFlush = (bool) ($connectionParams['async_flush'] ?? false);
    }

    public function getName(): string
    {
        return 'predis';
    }

    protected function doGet(string $key): ?string
    {
        try {
            $result = $this->getConnection()->get($key);
        } catch (ServerException $e) {
            self::ignoreOtherType($e);
            $result = null;
        }

        return $result === null ? null : (string) $result;
    }

    protected function doGetMultiple(array $keys): array
    {
        if ($keys === []) {
            return [];
        }

        // Predis does not spread MGET over the nodes of a cluster
        if (!empty($this->connectionParams['redis_cluster'])) {
            return array_combine($keys, array_map($this->doGet(...), $keys));
        }

        // Not MGET: ElastiCache Serverless refuses it for keys of different slots
        $values = $this->getConnection()->pipeline(static function ($pipe) use ($keys): void {
            foreach ($keys as $key) {
                $pipe->get($key);
            }
        });
        $results = [];

        if (!\is_array($values)) {
            return \array_fill_keys($keys, null);
        }

        foreach ($keys as $i => $key) {
            $value = $values[$i] ?? null;
            $results[$key] = $value === null ? null : (string) $value;
        }

        return $results;
    }

    protected function doSet(string $key, string $value, int $ttl = 0): bool
    {
        if ($ttl < 0) {
            $this->getConnection()->del($key);

            return true;
        }

        $client = $this->getConnection();

        if ($ttl > 0) {
            $response = $client->setex($key, $ttl, $value);
        } else {
            $response = $client->set($key, $value);
        }

        return (string) $response === 'OK';
    }

    protected function doSetMultiple(array $values, int $ttl = 0): array
    {
        if ($ttl < 0) {
            $keys = array_keys($values);

            if ($keys !== []) {
                $this->getConnection()->pipeline(function ($pipe) use ($keys): void {
                    foreach ($keys as $key) {
                        $pipe->del($key);
                    }
                });
            }

            return array_fill_keys($keys, true);
        }

        $client = $this->getConnection();
        $results = [];

        $responses = $client->pipeline(function ($pipe) use ($values, $ttl): void {
            foreach ($values as $key => $value) {
                if ($ttl > 0) {
                    $pipe->setex($key, $ttl, $value);
                } else {
                    $pipe->set($key, $value);
                }
            }
        });

        if (!\is_array($responses)) {
            return \array_fill_keys(\array_keys($values), false);
        }

        $i = 0;
        foreach ($values as $key => $value) {
            $response = $responses[$i] ?? null;
            $results[$key] = $response !== null && (string) $response === 'OK';
            ++$i;
        }

        return $results;
    }

    protected function doAdd(string $key, string $value, int $ttl = 0): bool
    {
        if ($ttl < 0) {
            return true;
        }

        $client = $this->getConnection();

        if ($ttl > 0) {
            $response = $client->set($key, $value, 'EX', $ttl, 'NX');
        } else {
            $response = $client->setnx($key, $value);
        }

        return (bool) $response;
    }

    protected function doDelete(string $key): bool
    {
        $client = $this->getConnection();

        if ($this->asyncFlush) {
            return (int) $client->executeRaw(['UNLINK', $key]) >= 0;
        }

        return $client->del($key) >= 0;
    }

    protected function doDeleteMultiple(array $keys): array
    {
        if ($keys === []) {
            return [];
        }

        $client = $this->getConnection();
        $results = [];
        $asyncFlush = $this->asyncFlush;

        $responses = $client->pipeline(function ($pipe) use ($keys, $asyncFlush): void {
            foreach ($keys as $key) {
                if ($asyncFlush) {
                    $pipe->executeCommand(RawCommand::create('UNLINK', $key));
                } else {
                    $pipe->del($key);
                }
            }
        });

        if (!\is_array($responses)) {
            return \array_fill_keys($keys, false);
        }

        foreach ($keys as $i => $key) {
            $results[$key] = ($responses[$i] ?? 0) >= 0;
        }

        return $results;
    }

    protected function doIncrement(string $key, int $offset = 1): ?int
    {
        $client = $this->getConnection();

        if (!$client->exists($key)) {
            return null;
        }

        return $client->incrby($key, $offset);
    }

    protected function doDecrement(string $key, int $offset = 1): ?int
    {
        $client = $this->getConnection();

        if (!$client->exists($key)) {
            return null;
        }

        return $client->decrby($key, $offset);
    }

    protected function doHashGetAll(string $key): array
    {
        try {
            $result = $this->getConnection()->hgetall($key);
        } catch (ServerException $e) {
            self::ignoreOtherType($e);
            $result = [];
        }

        if ($result === []) {
            return [];
        }

        $fields = [];
        foreach ($result as $field => $value) {
            $fields[(string) $field] = (string) $value;
        }

        return $fields;
    }

    protected function doHashGet(string $key, string $field): ?string
    {
        $result = $this->getConnection()->hget($key, $field);

        return $result === null ? null : (string) $result;
    }

    protected function doHashSetMultiple(string $key, array $fields): bool
    {
        if ($fields === []) {
            return true;
        }

        $response = $this->getConnection()->hmset($key, $fields);

        return (string) $response === 'OK';
    }

    protected function doHashDeleteMultiple(string $key, array $fields): bool
    {
        if ($fields === []) {
            return true;
        }

        return $this->getConnection()->hdel($key, $fields) >= 0;
    }

    protected function doHashDelete(string $key): bool
    {
        $client = $this->getConnection();

        if ($this->asyncFlush) {
            return (int) $client->executeRaw(['UNLINK', $key]) >= 0;
        }

        return $client->del($key) >= 0;
    }

    protected function doFlush(string $prefix = ''): bool
    {
        $client = $this->getConnection();
        $connection = $client->getConnection();

        if ($connection instanceof RedisCluster) {
            return $this->flushCluster($connection, $prefix);
        }

        if ($prefix === '') {
            $client->flushdb();

            return true;
        }

        return $this->deleteByPrefix($client, $prefix);
    }

    public function isAvailable(): bool
    {
        try {
            $client = $this->getConnection();
            $connection = $client->getConnection();

            if ($connection instanceof RedisCluster) {
                foreach ($connection as $node) {
                    $response = $node->executeCommand(RawCommand::create('PING'));

                    return (string) $response === 'PONG';
                }

                return false;
            }

            return (string) $client->ping() === 'PONG';
        } catch (\Throwable) {
            return false;
        }
    }

    public function close(): void
    {
        if ($this->client !== null) {
            // A persistent connection is for the next request
            if (empty($this->connectionParams['persistent'])) {
                try {
                    $this->client->disconnect();
                } catch (\Throwable) {
                    // Ignore close errors
                }
            }
            $this->client = null;
        }
    }

    private function getConnection(): Client
    {
        if ($this->client !== null) {
            return $this->client;
        }

        $this->client = $this->connect();

        return $this->client;
    }

    /**
     * A key written with the other setting of the hash strategy is a miss, as
     * it is with ext-redis, and is then replaced.
     */
    private static function ignoreOtherType(ServerException $e): void
    {
        if ($e->getErrorType() !== 'WRONGTYPE') {
            throw $e;
        }
    }

    private function connect(): Client
    {
        $params = $this->connectionParams;
        $auth = $this->resolveAuth();

        if ($auth !== null) {
            $params['auth'] = $auth;
        } else {
            unset($params['auth']);
        }

        $connectionParams = $this->buildPredisConnectionParams($params);
        $clientOptions = [];

        if (!empty($params['redis_cluster'])) {
            $clientOptions['cluster'] = 'redis';
        }

        if (!empty($params['redis_sentinel'])) {
            $clientOptions['replication'] = 'sentinel';
            $clientOptions['service'] = $params['redis_sentinel'];
            // For the master; the DSN names only the sentinels
            $clientOptions['parameters'] = self::authParams($params['auth'] ?? null);

            if ((int) ($params['dbindex'] ?? 0) > 0 || !empty($params['persistent'])) {
                $clientOptions['parameters']['database'] = (int) ($params['dbindex'] ?? 0);
            }
        }

        return new Client($connectionParams, $clientOptions);
    }

    /**
     * Convert ext-redis style connection params to Predis format.
     *
     * @param array<string, mixed> $params
     * @return array<string, mixed>|list<array<string, mixed>>
     */
    private function buildPredisConnectionParams(array $params): array
    {
        $socket = $params['socket'] ?? null;
        $tls = (bool) ($params['tls'] ?? false);

        // Cluster mode: build array of connection params per node
        if (!empty($params['redis_cluster'])) {
            $nodes = [];
            foreach ($params['hosts'] ?? [($params['host'] ?? '127.0.0.1') . ':' . ($params['port'] ?? 6379)] as $hostSpec) {
                $parts = explode(':', $hostSpec);
                $node = [
                    'scheme' => $tls ? 'tls' : 'tcp',
                    'host' => $parts[0],
                    'port' => isset($parts[1]) ? (int) $parts[1] : 6379,
                ];
                $node += self::authParams($params['auth'] ?? null);
                $timeout = $params['timeout'] ?? null;
                if ($timeout !== null) {
                    $node['timeout'] = (float) $timeout;
                }
                $readTimeout = $params['read_timeout'] ?? null;
                if ($readTimeout !== null) {
                    $node['read_write_timeout'] = (float) $readTimeout;
                }
                $nodes[] = $node;
            }

            return $nodes;
        }

        // Sentinel mode: build array of sentinel node params
        if (!empty($params['redis_sentinel']) && !empty($params['sentinel_hosts'])) {
            $sentinels = [];
            foreach ($params['sentinel_hosts'] as $sentinelHost) {
                $sentinels[] = [
                    'scheme' => 'tcp',
                    'host' => $sentinelHost['host'],
                    'port' => $sentinelHost['port'],
                ];
            }

            return $sentinels;
        }

        // Standalone mode
        if ($socket !== null) {
            $connection = [
                'scheme' => 'unix',
                'path' => $socket,
            ];
        } else {
            $connection = [
                'scheme' => $tls ? 'tls' : 'tcp',
                'host' => $params['host'] ?? '127.0.0.1',
                'port' => (int) ($params['port'] ?? 6379),
            ];
        }

        $connection += self::authParams($params['auth'] ?? null);

        $dbindex = (int) ($params['dbindex'] ?? 0);
        // A persistent connection is still on the database it was last used with
        if ($dbindex > 0 || !empty($params['persistent'])) {
            $connection['database'] = $dbindex;
        }

        $timeout = $params['timeout'] ?? null;
        if ($timeout !== null) {
            $connection['timeout'] = (float) $timeout;
        }

        $readTimeout = $params['read_timeout'] ?? null;
        if ($readTimeout !== null) {
            $connection['read_write_timeout'] = (float) $readTimeout;
        }

        if (!empty($params['persistent'])) {
            $connection['persistent'] = true;
        }

        return $connection;
    }

    /**
     * @param string|array{string, string}|null $auth
     *
     * @return array{username?: string, password?: string}
     */
    private static function authParams(string|array|null $auth): array
    {
        if (\is_array($auth)) {
            return ['username' => $auth[0], 'password' => $auth[1]];
        }

        return $auth !== null && $auth !== '' ? ['password' => $auth] : [];
    }

    /**
     * @return string|array{string, string}|null a password, or an ACL user and their password
     */
    private function resolveAuth(): string|array|null
    {
        /** @var (\Closure(): (string|array{string, string}))|null $provider */
        $provider = $this->connectionParams['credential_provider'] ?? null;

        if ($provider !== null) {
            return $provider();
        }

        /** @var string|array{string, string}|null $auth */
        $auth = $this->connectionParams['auth'] ?? null;

        return ($auth !== null && $auth !== '') ? $auth : null;
    }

    private function flushCluster(RedisCluster $cluster, string $prefix): bool
    {
        foreach ($cluster as $node) {
            if ($prefix === '') {
                $node->executeCommand(RawCommand::create('FLUSHDB'));
            } else {
                $this->deleteByPrefixOnNode($node, $prefix);
            }
        }

        return true;
    }

    /**
     * @param \Predis\Connection\NodeConnectionInterface $node
     */
    private function deleteByPrefixOnNode(mixed $node, string $prefix): void
    {
        $cursor = '0';
        $pattern = $prefix . '*';

        do {
            $response = $node->executeCommand(
                RawCommand::create('SCAN', $cursor, 'MATCH', $pattern, 'COUNT', '100'),
            );

            /** @var array{0: string, 1: list<string>} $response */
            $cursor = (string) $response[0];
            $keys = $response[1];

            foreach ($keys as $key) {
                $node->executeCommand(RawCommand::create($this->asyncFlush ? 'UNLINK' : 'DEL', $key));
            }
        } while ($cursor !== '0');
    }

    private function deleteByPrefix(Client $client, string $prefix): bool
    {
        $cursor = 0;
        $pattern = $prefix . '*';

        do {
            [$cursor, $keys] = $client->scan($cursor, ['MATCH' => $pattern, 'COUNT' => 100]);

            if ($keys !== []) {
                if ($this->asyncFlush) {
                    $client->executeRaw(array_merge(['UNLINK'], $keys));
                } else {
                    $client->del($keys);
                }
            }
        } while ($cursor !== 0 && $cursor !== '0');

        return true;
    }
}
