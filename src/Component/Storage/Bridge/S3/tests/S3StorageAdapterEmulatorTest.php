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

namespace WPPack\Component\Storage\Bridge\S3\Tests;

use AsyncAws\S3\S3Client;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpClient\HttpClient;
use WPPack\Component\Storage\Bridge\S3\S3StorageAdapter;
use WPPack\Component\Storage\Exception\ObjectNotFoundException;
use WPPack\Component\Storage\ObjectMetadata;
use WPPack\Component\Storage\Visibility;
use WPPack\Tests\Support\AwsEmulatorTrait;

#[CoversClass(S3StorageAdapter::class)]
final class S3StorageAdapterEmulatorTest extends TestCase
{
    use AwsEmulatorTrait;

    private S3Client $client;
    private string $bucket;
    private S3StorageAdapter $adapter;

    protected function setUp(): void
    {
        $this->client = self::awsClient(S3Client::class);
        $this->bucket = self::uniqueName('wppack');
        $this->client->createBucket(['Bucket' => $this->bucket])->resolve();
        $this->adapter = new S3StorageAdapter($this->client, $this->bucket, 'uploads');
    }

    #[Test]
    public function objectRoundTripsWithItsMetadata(): void
    {
        $this->adapter->write('a.txt', 'hello', ['Content-Type' => 'text/plain', 'origin' => 'test']);

        self::assertTrue($this->adapter->fileExists('a.txt'));
        self::assertSame('hello', $this->adapter->read('a.txt'));

        $metadata = $this->adapter->metadata('a.txt');
        self::assertSame(5, $metadata->size);
        self::assertSame('text/plain', $metadata->mimeType);
        self::assertNotNull($metadata->lastModified);

        $head = $this->client->headObject(['Bucket' => $this->bucket, 'Key' => 'uploads/a.txt']);
        self::assertSame(['origin' => 'test'], $head->getMetadata());

        $this->adapter->delete('a.txt');
        self::assertFalse($this->adapter->fileExists('a.txt'));
    }

    #[Test]
    public function streamRoundTripsBinaryContent(): void
    {
        $contents = random_bytes(300_000);
        $source = fopen('php://temp', 'r+');
        self::assertIsResource($source);
        fwrite($source, $contents);
        rewind($source);

        $this->adapter->writeStream('b.bin', $source);

        $stream = $this->adapter->readStream('b.bin');
        self::assertIsResource($stream);
        self::assertTrue(stream_get_contents($stream) === $contents);
    }

    #[Test]
    public function missingObjectIsReported(): void
    {
        self::assertFalse($this->adapter->fileExists('none.txt'));

        foreach (['read', 'readStream', 'metadata'] as $method) {
            try {
                $this->adapter->{$method}('none.txt');
                self::fail($method . '() did not throw.');
            } catch (ObjectNotFoundException $e) {
                self::assertStringContainsString('none.txt', $e->getMessage());
            }
        }
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function fileNames(): iterable
    {
        yield 'plain' => ['2026/12/photo.jpg'];
        yield 'space and plus' => ['2026/12/my photo+1.jpg'];
        yield 'percent' => ['2026/12/100%25.jpg'];
        yield 'Japanese' => ['2026/12/\u{5199}\u{771f}.jpg'];
    }

    #[Test]
    #[DataProvider('fileNames')]
    public function copyAndMoveKeepTheName(string $name): void
    {
        $this->adapter->write($name, 'x');
        $this->adapter->copy($name, 'copy/' . $name);
        self::assertSame('x', $this->adapter->read('copy/' . $name));

        $this->adapter->move($name, 'moved/' . $name);
        self::assertSame('x', $this->adapter->read('moved/' . $name));
        self::assertFalse($this->adapter->fileExists($name));
    }

    #[Test]
    public function directoriesAreListedAndDeletedByPrefix(): void
    {
        foreach (['d/1.txt', 'd/2.txt', 'd/sub/3.txt', 'dx/4.txt'] as $path) {
            $this->adapter->write($path, $path);
        }

        self::assertSame(['d/1.txt', 'd/2.txt', 'd/sub/'], $this->paths('d/', false));
        self::assertSame(['d/1.txt', 'd/2.txt', 'd/sub/3.txt'], $this->paths('d/', true));
        self::assertTrue($this->adapter->directoryExists('d'));
        self::assertFalse($this->adapter->directoryExists('e'));

        $this->adapter->createDirectory('e');
        self::assertTrue($this->adapter->directoryExists('e'));

        $this->adapter->deleteDirectory('d');
        self::assertFalse($this->adapter->directoryExists('d'));
        self::assertTrue($this->adapter->fileExists('dx/4.txt'));

        $this->adapter->deleteMultiple(['dx/4.txt', 'not-there.txt']);
        self::assertFalse($this->adapter->fileExists('dx/4.txt'));
    }

    #[Test]
    public function listingAndDeletionGoPastOnePageOfResults(): void
    {
        for ($i = 0; $i < 1010; ++$i) {
            $results[] = $this->client->putObject(['Bucket' => $this->bucket, 'Key' => sprintf('uploads/many/%04d', $i), 'Body' => 'x']);
        }
        foreach ($results as $result) {
            $result->resolve();
        }

        self::assertCount(1010, $this->paths('many/', false));

        $this->adapter->deleteDirectory('many');
        self::assertFalse($this->adapter->directoryExists('many'));
    }

    #[Test]
    public function presignedUrlsUploadAndDownload(): void
    {
        $http = HttpClient::create(['cafile' => (string) getenv('WPPACK_TEST_AWS_CA')]);
        $expiration = new \DateTimeImmutable('+5 minutes');

        $upload = $http->request('PUT', $this->adapter->temporaryUploadUrl('p/photo 1.txt', $expiration, ['Content-Type' => 'text/plain']), [
            'headers' => ['Content-Type' => 'text/plain'],
            'body' => 'uploaded',
        ]);
        self::assertSame(200, $upload->getStatusCode(), $upload->getContent(false));
        self::assertSame('text/plain', $this->adapter->metadata('p/photo 1.txt')->mimeType);

        $download = $http->request('GET', $this->adapter->temporaryUrl('p/photo 1.txt', $expiration));
        self::assertSame('uploaded', $download->getContent());
    }

    #[Test]
    public function visibilityNeedsABucketWithAcls(): void
    {
        $bucket = self::uniqueName('wppack-acl');
        $this->client->createBucket(['Bucket' => $bucket, 'ObjectOwnership' => 'BucketOwnerPreferred'])->resolve();
        $adapter = new S3StorageAdapter($this->client, $bucket);
        $adapter->write('a.txt', 'x');
        $adapter->setVisibility('a.txt', Visibility::PRIVATE);

        $grants = $this->client->getObjectAcl(['Bucket' => $bucket, 'Key' => 'a.txt'])->getGrants();
        self::assertCount(1, $grants);

        // New buckets have ACLs turned off (ObjectOwnership BucketOwnerEnforced).
        $this->adapter->write('a.txt', 'x');
        $this->expectExceptionMessage('AccessControlListNotSupported');
        $this->adapter->setVisibility('a.txt', Visibility::PRIVATE);
    }

    /**
     * @return list<string>
     */
    private function paths(string $path, bool $deep): array
    {
        $paths = array_map(
            static fn(ObjectMetadata $object): string => $object->path,
            iterator_to_array($this->adapter->listContents($path, $deep), false),
        );
        sort($paths);

        return $paths;
    }
}
