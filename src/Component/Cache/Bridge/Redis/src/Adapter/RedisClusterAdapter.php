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

final class RedisClusterAdapter extends AbstractNativeClusterAdapter
{
    public function getName(): string
    {
        return 'redis-cluster';
    }

    protected function createConnection(): \RedisCluster
    {
        /** @var list<string> $hosts */
        $hosts = $this->connectionParams['hosts'] ?? [($this->connectionParams['host'] ?? '127.0.0.1') . ':' . ($this->connectionParams['port'] ?? 6379)];
        $timeout = (float) ($this->connectionParams['timeout'] ?? 30);
        $readTimeout = (float) ($this->connectionParams['read_timeout'] ?? 0);
        $persistent = (bool) ($this->connectionParams['persistent'] ?? false);
        $auth = $this->resolveAuth();
        $tls = (bool) ($this->connectionParams['tls'] ?? false);

        $seeds = [];
        foreach ($hosts as $hostSpec) {
            if ($tls) {
                $seeds[] = 'tls://' . $hostSpec;
            } else {
                $seeds[] = $hostSpec;
            }
        }

        $failover = match ($this->connectionParams['failover'] ?? 'none') {
            'error' => \RedisCluster::FAILOVER_ERROR,
            'distribute' => \RedisCluster::FAILOVER_DISTRIBUTE,
            'slaves' => \RedisCluster::FAILOVER_DISTRIBUTE_SLAVES,
            default => \RedisCluster::FAILOVER_NONE,
        };

        $redis = new \RedisCluster(
            name: $persistent ? 'wppack' : null,
            seeds: $seeds,
            timeout: $timeout,
            read_timeout: $readTimeout,
            persistent: $persistent,
            auth: $auth,
            // "tls://" only applies to the seeds: without a context, the nodes are connected to in plain text
            context: $tls ? [] : null,
        );

        $redis->setOption(\RedisCluster::OPT_SLAVE_FAILOVER, $failover);
        $redis->setOption(\Redis::OPT_SERIALIZER, self::resolveRedisSerializer($this->connectionParams['serializer'] ?? 'none'));
        $this->configureCompressor($redis, \Redis::class);

        return $redis;
    }

    private static function resolveRedisSerializer(string $name): int
    {
        return match ($name) {
            'php' => \Redis::SERIALIZER_PHP,
            'igbinary' => \Redis::SERIALIZER_IGBINARY,
            'msgpack' => \Redis::SERIALIZER_MSGPACK,
            default => \Redis::SERIALIZER_NONE,
        };
    }
}
