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
use WPPack\Component\Media\Storage\StorageLocator;
use WPPack\Component\Site\BlogContextInterface;

#[CoversClass(StorageLocator::class)]
final class StorageLocatorTest extends TestCase
{
    #[Test]
    public function aPathNamesTheBucketBeforeTheKey(): void
    {
        $locator = $this->locator();

        self::assertSame('s3://my-bucket/2024/01/a.jpg', $locator->path('2024/01/a.jpg'));
        self::assertSame('s3://my-bucket/2024/01/a.jpg', $locator->path('/2024/01/a.jpg'));
        self::assertSame('s3://my-bucket', $locator->path());
    }

    #[Test]
    public function theKeyOfAPathOfThisStorage(): void
    {
        $locator = $this->locator();

        self::assertSame('2024/01/a.jpg', $locator->key('s3://my-bucket/2024/01/a.jpg'));
        self::assertSame('', $locator->key('s3://my-bucket'));
        self::assertNull($locator->key('s3://other-bucket/2024/01/a.jpg'));
        self::assertNull($locator->key('s3://my-bucket-2/a.jpg'));
        self::assertNull($locator->key('/var/www/html/wp-content/uploads/a.jpg'));
    }

    #[Test]
    public function uploadsOfTheMainSiteAreAtTheRoot(): void
    {
        $locator = $this->locator(multisite: true, blogId: 1);

        self::assertSame('', $locator->siteDirectory());
        self::assertSame('2024/01/a.jpg', $locator->uploadKey('2024/01/a.jpg'));
    }

    #[Test]
    public function uploadsOfAnotherSiteAreUnderItsDirectory(): void
    {
        $locator = $this->locator(multisite: true, blogId: 3);

        self::assertSame('sites/3', $locator->siteDirectory());
        self::assertSame('sites/3/2024/01/a.jpg', $locator->uploadKey('2024/01/a.jpg'));
    }

    #[Test]
    public function aSingleSiteHasNoSiteDirectory(): void
    {
        $locator = $this->locator(multisite: false, blogId: 3);

        self::assertSame('', $locator->siteDirectory());
        self::assertSame('2024/01/a.jpg', $locator->uploadKey('/2024/01/a.jpg'));
    }

    private function locator(bool $multisite = false, int $blogId = 1): StorageLocator
    {
        $blogContext = $this->createStub(BlogContextInterface::class);
        $blogContext->method('isMultisite')->willReturn($multisite);
        $blogContext->method('getCurrentBlogId')->willReturn($blogId);
        $blogContext->method('getMainSiteId')->willReturn(1);

        return new StorageLocator(new StorageConfiguration(protocol: 's3', bucket: 'my-bucket'), $blogContext);
    }
}
