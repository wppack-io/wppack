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

namespace WPPack\Component\Cache\Tests;

use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;
use WPPack\Component\Cache\Adapter\Adapter;
use WPPack\Component\Cache\Adapter\AdapterInterface;
use WPPack\Component\Cache\ObjectCache;
use WPPack\Component\Cache\ObjectCacheConfig;
use WPPack\Component\Cache\Strategy\AllOptionsHashStrategy;

/**
 * The object cache as WordPress uses it, on each service.
 */
#[CoversNothing]
final class ObjectCacheOnServicesTest extends TestCase
{
    /**
     * @return iterable<string, array{0: string, 1?: array<string, mixed>}>
     */
    public static function services(): iterable
    {
        yield 'Redis' => ['redis://127.0.0.1:6379?dbindex=5'];
        yield 'Redis, persistent' => ['redis://127.0.0.1:6379?dbindex=5&persistent=1'];
        yield 'Predis' => ['redis://127.0.0.1:6379?dbindex=5', ['class' => 'Predis\Client']];
        yield 'Redis Cluster, one host' => ['redis://127.0.0.1:7010?redis_cluster=1'];
        yield 'Redis Cluster, client of the settings page' => ['redis://127.0.0.1:7010?redis_cluster=1', ['class' => 'Redis']];
        yield 'Redis Cluster, one host, Predis' => ['redis://127.0.0.1:7010?redis_cluster=1', ['class' => 'Predis\Client']];
        yield 'Redis Cluster, Predis' => ['redis:?host[127.0.0.1:7010]&redis_cluster=1', ['class' => 'Predis\Client']];
        yield 'Memcached' => ['memcached://127.0.0.1:11211'];
        yield 'DynamoDB' => ['dynamodb://us-east-1/wppack_test_cache', ['endpoint' => 'http://localhost:8000']];
    }

    /**
     * @param array<string, mixed> $options
     */
    #[Test]
    #[DataProvider('services')]
    public function valuesCountersAndAlloptions(string $dsn, array $options = []): void
    {
        if (getenv('AWS_ACCESS_KEY_ID') === false) {
            putenv('AWS_ACCESS_KEY_ID=test');
            putenv('AWS_SECRET_ACCESS_KEY=test');
        }

        try {
            $adapter = Adapter::fromDsn($dsn, $options);
        } catch (\Throwable $e) {
            self::markTestSkipped($e->getMessage());
        }

        if (!$adapter->isAvailable()) {
            self::markTestSkipped('The service is not available.');
        }

        // A new one is a new request
        $request = static fn(bool $hash = true): ObjectCache => new ObjectCache($adapter, new ObjectCacheConfig(
            prefix: 'wppack_services_test:',
            hashStrategies: $hash ? [new AllOptionsHashStrategy()] : [],
        ));
        $request()->flush();

        // A counter keeps its expiration
        $request()->set('counter', 10, 'group', 2);
        self::assertSame(9, $request()->decrement('counter', 1, 'group'));
        self::assertSame(9, $request()->get('counter', 'group'));
        self::assertSame(0, $request()->decrement('counter', 100, 'group'));
        self::assertSame(3, $request()->increment('counter', 3, 'group'));

        // Two requests at the same time, that have both read 1
        [$first, $second] = [$request(), $request()];
        $first->set('lock', 1, 'group');
        $second->get('lock', 'group');
        self::assertSame(0, $first->decrement('lock', 1, 'group'));
        self::assertSame(0, $second->decrement('lock', 1, 'group'));
        self::assertSame(0, $request()->get('lock', 'group'));
        self::assertSame(1, $request()->increment('lock', 1, 'group'));

        // Longer than the 30 days of Memcached, and not UTF-8
        $request()->set('year', 'x', 'group', 31536000);
        $request()->set('binary', "\xff\xfe", 'group');
        self::assertSame(
            ['year' => 'x', 'binary' => "\xff\xfe", 'none' => false],
            array_replace(['year' => null, 'binary' => null], $request()->getMultiple(['year', 'binary', 'none'], 'group')),
        );

        // The hash strategy is turned on, with alloptions in the cache
        $request(false)->set('alloptions', ['a' => '1'], 'options');
        $cache = $request();
        if ($cache->get('alloptions', 'options') === false) {
            self::assertTrue($cache->add('alloptions', ['a' => '2', 'b' => '3'], 'options'));
            self::assertSame(['a' => '2', 'b' => '3'], $request()->get('alloptions', 'options'));
            // and off again
            self::assertFalse($request(false)->get('alloptions', 'options'));
        }

        sleep(3);
        self::assertFalse($request()->get('counter', 'group'));

        $request()->close();
        self::assertSame('x', $request()->get('year', 'group'));
        self::assertTrue($request()->flush());
        self::assertFalse($request()->get('year', 'group'));
    }

    /**
     * Two sites in the same PHP process.
     */
    #[Test]
    #[TestWith(['Redis'])]
    #[TestWith(['Predis\Client'])]
    public function persistentConnectionDoesNotKeepTheDatabaseOfAnotherSite(string $class): void
    {
        $site = static fn(int $database): AdapterInterface => Adapter::fromDsn(
            'redis://127.0.0.1:6379?persistent=1&dbindex=' . $database,
            ['class' => $class],
        );

        $other = $site(5);

        if (!$other->isAvailable()) {
            self::markTestSkipped('The service is not available.');
        }

        $other->set('wppack_services_test:site', '5');
        $other->close();

        $default = $site(0);
        self::assertNull($default->get('wppack_services_test:site'));
        $default->close();

        $other = $site(5);
        self::assertSame('5', $other->get('wppack_services_test:site'));
        $other->delete('wppack_services_test:site');
    }
}
