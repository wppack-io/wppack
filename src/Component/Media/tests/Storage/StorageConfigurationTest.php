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

namespace WPPack\Component\Media\Tests\Storage;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use WPPack\Component\Media\Storage\StorageConfiguration;

#[CoversClass(StorageConfiguration::class)]
final class StorageConfigurationTest extends TestCase
{
    #[Test]
    public function constructWithRequiredParameters(): void
    {
        $config = new StorageConfiguration(
            protocol: 's3',
            bucket: 'my-bucket',
        );

        self::assertSame('s3', $config->protocol);
        self::assertSame('my-bucket', $config->bucket);
        self::assertNull($config->cdnUrl);
    }

    #[Test]
    public function constructWithAllParameters(): void
    {
        $config = new StorageConfiguration(
            protocol: 'gcs',
            bucket: 'my-gcs-bucket',
            cdnUrl: 'https://cdn.example.com',
        );

        self::assertSame('gcs', $config->protocol);
        self::assertSame('my-gcs-bucket', $config->bucket);
        self::assertSame('https://cdn.example.com', $config->cdnUrl);
    }

    #[Test]
    public function isReadonly(): void
    {
        $reflection = new \ReflectionClass(StorageConfiguration::class);

        self::assertTrue($reflection->isReadOnly());
    }
}
