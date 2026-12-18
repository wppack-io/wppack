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

use AsyncAws\Core\Configuration;
use AsyncAws\Core\Credentials\CredentialProvider;
use AsyncAws\Core\Credentials\Credentials;
use AsyncAws\Core\Credentials\NullProvider;
use AsyncAws\Core\Stream\ResultStream;
use AsyncAws\Core\Test\ResultMockFactory;
use AsyncAws\S3\Exception\NoSuchKeyException;
use AsyncAws\S3\Result\CopyObjectOutput;
use AsyncAws\S3\Result\DeleteObjectOutput;
use AsyncAws\S3\Result\DeleteObjectsOutput;
use AsyncAws\S3\Result\GetObjectOutput;
use AsyncAws\S3\Result\HeadObjectOutput;
use AsyncAws\S3\Result\ListObjectsV2Output;
use AsyncAws\S3\Result\PutObjectOutput;
use AsyncAws\S3\S3Client;
use AsyncAws\S3\ValueObject\AwsObject;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Symfony\Contracts\HttpClient\ResponseInterface;
use WPPack\Component\Storage\Bridge\S3\S3PresignedPost;
use WPPack\Component\Storage\Bridge\S3\S3StorageAdapter;
use WPPack\Component\Storage\Exception\InvalidArgumentException;
use WPPack\Component\Storage\Exception\ObjectNotFoundException;
use WPPack\Component\Storage\Exception\StorageException;

#[CoversClass(S3StorageAdapter::class)]
#[CoversClass(S3PresignedPost::class)]
final class S3StorageAdapterTest extends TestCase
{
    #[Test]
    public function getName(): void
    {
        $adapter = new S3StorageAdapter(
            $this->createMock(S3Client::class),
            'my-bucket',
        );

        self::assertSame('s3', $adapter->getName());
    }

    #[Test]
    public function writeCallsPutObject(): void
    {
        $s3Client = $this->createMock(S3Client::class);
        $s3Client->expects($this->once())
            ->method('putObject')
            ->willReturn(ResultMockFactory::create(PutObjectOutput::class));

        $adapter = new S3StorageAdapter($s3Client, 'my-bucket');
        $adapter->write('file.txt', 'contents');
    }

    #[Test]
    public function writeWithPrefix(): void
    {
        $s3Client = $this->createMock(S3Client::class);
        $s3Client->expects($this->once())
            ->method('putObject')
            ->with($this->callback(function ($input) {
                return $input->getKey() === 'uploads/file.txt';
            }))
            ->willReturn(ResultMockFactory::create(PutObjectOutput::class));

        $adapter = new S3StorageAdapter($s3Client, 'my-bucket', 'uploads');
        $adapter->write('file.txt', 'contents');
    }

    #[Test]
    public function writeWithContentType(): void
    {
        $s3Client = $this->createMock(S3Client::class);
        $s3Client->expects($this->once())
            ->method('putObject')
            ->with($this->callback(function ($input) {
                return $input->getContentType() === 'text/plain';
            }))
            ->willReturn(ResultMockFactory::create(PutObjectOutput::class));

        $adapter = new S3StorageAdapter($s3Client, 'my-bucket');
        $adapter->write('file.txt', 'contents', ['Content-Type' => 'text/plain']);
    }

    #[Test]
    public function readReturnsContents(): void
    {
        $resultStream = $this->createMock(ResultStream::class);
        $resultStream->method('getContentAsString')->willReturn('file contents');

        $s3Client = $this->createMock(S3Client::class);
        $s3Client->expects($this->once())
            ->method('getObject')
            ->willReturn(ResultMockFactory::create(GetObjectOutput::class, [
                'Body' => $resultStream,
            ]));

        $adapter = new S3StorageAdapter($s3Client, 'my-bucket');

        self::assertSame('file contents', $adapter->read('file.txt'));
    }

    #[Test]
    public function readStreamReturnsResource(): void
    {
        $resultStream = $this->createMock(ResultStream::class);
        $resultStream->method('getChunks')->willReturn(['stream ', 'contents']);

        $s3Client = $this->createMock(S3Client::class);
        $s3Client->expects($this->once())
            ->method('getObject')
            ->willReturn(ResultMockFactory::create(GetObjectOutput::class, [
                'Body' => $resultStream,
            ]));

        $adapter = new S3StorageAdapter($s3Client, 'my-bucket');
        $result = $adapter->readStream('file.txt');

        self::assertIsResource($result);
        self::assertSame('stream contents', stream_get_contents($result));
    }

    #[Test]
    public function readThrowsObjectNotFoundExceptionOn404(): void
    {
        $s3Client = $this->createMock(S3Client::class);
        $s3Client->method('getObject')
            ->willThrowException($this->createNoSuchKeyException());

        $adapter = new S3StorageAdapter($s3Client, 'my-bucket');

        $this->expectException(ObjectNotFoundException::class);
        $adapter->read('nonexistent.txt');
    }

    #[Test]
    public function deleteCallsDeleteObject(): void
    {
        $s3Client = $this->createMock(S3Client::class);
        $s3Client->expects($this->once())
            ->method('deleteObject')
            ->willReturn(ResultMockFactory::create(DeleteObjectOutput::class));

        $adapter = new S3StorageAdapter($s3Client, 'my-bucket');
        $adapter->delete('file.txt');
    }

    #[Test]
    public function deleteMultipleCallsDeleteObjects(): void
    {
        $s3Client = $this->createMock(S3Client::class);
        $s3Client->expects($this->once())
            ->method('deleteObjects')
            ->willReturn(ResultMockFactory::create(DeleteObjectsOutput::class));

        $adapter = new S3StorageAdapter($s3Client, 'my-bucket');
        $adapter->deleteMultiple(['a.txt', 'b.txt']);
    }

    #[Test]
    public function deleteMultipleEmptyIsNoop(): void
    {
        $s3Client = $this->createMock(S3Client::class);
        $s3Client->expects($this->never())->method('deleteObjects');

        $adapter = new S3StorageAdapter($s3Client, 'my-bucket');
        $adapter->deleteMultiple([]);
    }

    #[Test]
    public function existsReturnsTrueWhenObjectExists(): void
    {
        $s3Client = $this->createMock(S3Client::class);
        $s3Client->method('headObject')
            ->willReturn(ResultMockFactory::create(HeadObjectOutput::class));

        $adapter = new S3StorageAdapter($s3Client, 'my-bucket');

        self::assertTrue($adapter->fileExists('file.txt'));
    }

    #[Test]
    public function existsReturnsFalseWhenNotFound(): void
    {
        $s3Client = $this->createMock(S3Client::class);
        $s3Client->method('headObject')
            ->willThrowException($this->createNoSuchKeyException());

        $adapter = new S3StorageAdapter($s3Client, 'my-bucket');

        self::assertFalse($adapter->fileExists('nonexistent.txt'));
    }

    #[Test]
    public function copyCallsCopyObject(): void
    {
        $s3Client = $this->createMock(S3Client::class);
        $s3Client->expects($this->once())
            ->method('copyObject')
            ->with($this->callback(function ($input) {
                return $input->getCopySource() === 'my-bucket/a%20b/100%25%2B1.txt'
                    && $input->getKey() === 'dest.txt';
            }))
            ->willReturn(ResultMockFactory::create(CopyObjectOutput::class));

        $adapter = new S3StorageAdapter($s3Client, 'my-bucket');
        $adapter->copy('a b/100%+1.txt', 'dest.txt');
    }

    #[Test]
    public function metadataReturnsObjectMetadata(): void
    {
        $now = new \DateTimeImmutable();
        $s3Client = $this->createMock(S3Client::class);
        $s3Client->method('headObject')
            ->willReturn(ResultMockFactory::create(HeadObjectOutput::class, [
                'ContentLength' => 1024,
                'ContentType' => 'application/pdf',
                'LastModified' => $now,
            ]));

        $adapter = new S3StorageAdapter($s3Client, 'my-bucket');
        $metadata = $adapter->metadata('doc.pdf');

        self::assertSame('doc.pdf', $metadata->path);
        self::assertSame(1024, $metadata->size);
        self::assertSame('application/pdf', $metadata->mimeType);
        self::assertNotNull($metadata->lastModified);
    }

    #[Test]
    public function metadataThrowsObjectNotFoundExceptionOn404(): void
    {
        $s3Client = $this->createMock(S3Client::class);
        $s3Client->method('headObject')
            ->willThrowException($this->createNoSuchKeyException());

        $adapter = new S3StorageAdapter($s3Client, 'my-bucket');

        $this->expectException(ObjectNotFoundException::class);
        $adapter->metadata('nonexistent.txt');
    }

    #[Test]
    public function publicUrlReturnsS3DirectUrl(): void
    {
        $adapter = new S3StorageAdapter(
            $this->createMock(S3Client::class),
            'my-bucket',
        );

        self::assertSame(
            'https://my-bucket.s3.amazonaws.com/path/to/file.txt',
            $adapter->publicUrl('path/to/file.txt'),
        );
    }

    #[Test]
    public function publicUrlReturnsCustomPublicUrl(): void
    {
        $adapter = new S3StorageAdapter(
            $this->createMock(S3Client::class),
            'my-bucket',
            publicUrl: 'https://cdn.example.com',
        );

        self::assertSame(
            'https://cdn.example.com/path/to/file.txt',
            $adapter->publicUrl('path/to/file.txt'),
        );
    }

    #[Test]
    public function publicUrlWithPrefix(): void
    {
        $adapter = new S3StorageAdapter(
            $this->createMock(S3Client::class),
            'my-bucket',
            prefix: 'uploads',
        );

        self::assertSame(
            'https://my-bucket.s3.amazonaws.com/uploads/file.txt',
            $adapter->publicUrl('file.txt'),
        );
    }

    #[Test]
    public function moveUsesCopyThenDelete(): void
    {
        $s3Client = $this->createMock(S3Client::class);
        $s3Client->expects($this->once())
            ->method('copyObject')
            ->willReturn(ResultMockFactory::create(CopyObjectOutput::class));
        $s3Client->expects($this->once())
            ->method('deleteObject')
            ->willReturn(ResultMockFactory::create(DeleteObjectOutput::class));

        $adapter = new S3StorageAdapter($s3Client, 'my-bucket');
        $adapter->move('source.txt', 'dest.txt');
    }

    #[Test]
    public function temporaryUrlReturnsPresignedUrl(): void
    {
        $s3Client = new S3Client([
            'region' => 'us-east-1',
            'accessKeyId' => 'AKIAIOSFODNN7EXAMPLE',
            'accessKeySecret' => 'wJalrXUtnFEMI/K7MDENG/bPxRfiCYEXAMPLEKEY',
        ]);

        $adapter = new S3StorageAdapter($s3Client, 'my-bucket');
        $url = $adapter->temporaryUrl('file.txt', new \DateTimeImmutable('+1 hour'));

        self::assertStringContainsString('my-bucket', $url);
        self::assertStringContainsString('file.txt', $url);
        self::assertStringContainsString('X-Amz-Signature', $url);
    }

    #[Test]
    public function temporaryUploadUrlReturnsPresignedUrl(): void
    {
        $s3Client = new S3Client([
            'region' => 'us-east-1',
            'accessKeyId' => 'AKIAIOSFODNN7EXAMPLE',
            'accessKeySecret' => 'wJalrXUtnFEMI/K7MDENG/bPxRfiCYEXAMPLEKEY',
        ]);

        $adapter = new S3StorageAdapter($s3Client, 'my-bucket');
        $url = $adapter->temporaryUploadUrl('file.txt', new \DateTimeImmutable('+1 hour'));

        self::assertStringContainsString('my-bucket', $url);
        self::assertStringContainsString('file.txt', $url);
        self::assertStringContainsString('X-Amz-Signature', $url);
    }

    #[Test]
    public function temporaryUploadUrlWithPrefix(): void
    {
        $s3Client = new S3Client([
            'region' => 'us-east-1',
            'accessKeyId' => 'AKIAIOSFODNN7EXAMPLE',
            'accessKeySecret' => 'wJalrXUtnFEMI/K7MDENG/bPxRfiCYEXAMPLEKEY',
        ]);

        $adapter = new S3StorageAdapter($s3Client, 'my-bucket', 'uploads');
        $url = $adapter->temporaryUploadUrl('file.txt', new \DateTimeImmutable('+1 hour'));

        self::assertStringContainsString('my-bucket', $url);
        self::assertStringContainsString('uploads', $url);
        self::assertStringContainsString('file.txt', $url);
        self::assertStringContainsString('X-Amz-Signature', $url);
    }

    #[Test]
    public function temporaryUploadUrlWithContentType(): void
    {
        $s3Client = new S3Client([
            'region' => 'us-east-1',
            'accessKeyId' => 'AKIAIOSFODNN7EXAMPLE',
            'accessKeySecret' => 'wJalrXUtnFEMI/K7MDENG/bPxRfiCYEXAMPLEKEY',
        ]);

        $adapter = new S3StorageAdapter($s3Client, 'my-bucket');
        $url = $adapter->temporaryUploadUrl('file.txt', new \DateTimeImmutable('+1 hour'), [
            'Content-Type' => 'image/png',
        ]);

        self::assertStringContainsString('my-bucket', $url);
        self::assertStringContainsString('file.txt', $url);
        self::assertStringContainsString('X-Amz-Signature', $url);
    }

    #[Test]
    public function listContentsRecursiveYieldsObjects(): void
    {
        $now = new \DateTimeImmutable();

        $s3Client = $this->createMock(S3Client::class);
        $s3Client->method('listObjectsV2')
            ->willReturn(ResultMockFactory::create(ListObjectsV2Output::class, [
                'Contents' => [
                    new AwsObject(['Key' => 'file1.txt', 'Size' => 100, 'LastModified' => $now]),
                    new AwsObject(['Key' => 'dir/file2.txt', 'Size' => 200, 'LastModified' => $now]),
                ],
                'CommonPrefixes' => [],
                'IsTruncated' => false,
            ]));

        $adapter = new S3StorageAdapter($s3Client, 'my-bucket');
        $items = iterator_to_array($adapter->listContents('', deep: true));

        self::assertCount(2, $items);
        self::assertSame('file1.txt', $items[0]->path);
        self::assertSame(100, $items[0]->size);
        self::assertSame('dir/file2.txt', $items[1]->path);
        self::assertSame(200, $items[1]->size);
    }

    #[Test]
    public function listContentsNonRecursivePassesDelimiter(): void
    {
        $now = new \DateTimeImmutable();

        $s3Client = $this->createMock(S3Client::class);
        $s3Client->method('listObjectsV2')
            ->with($this->callback(function ($input) {
                return $input->getDelimiter() === '/';
            }))
            ->willReturn(ResultMockFactory::create(ListObjectsV2Output::class, [
                'Contents' => [
                    new AwsObject(['Key' => 'file1.txt', 'Size' => 100, 'LastModified' => $now]),
                ],
                'CommonPrefixes' => [],
                'IsTruncated' => false,
            ]));

        $adapter = new S3StorageAdapter($s3Client, 'my-bucket');
        $items = iterator_to_array($adapter->listContents('', deep: false));

        self::assertCount(1, $items);
        self::assertSame('file1.txt', $items[0]->path);
    }

    #[Test]
    public function writeStreamCallsPutObject(): void
    {
        $resource = fopen('php://temp', 'r+');
        fwrite($resource, 'stream contents');
        rewind($resource);

        $s3Client = $this->createMock(S3Client::class);
        $s3Client->expects($this->once())
            ->method('putObject')
            ->willReturn(ResultMockFactory::create(PutObjectOutput::class));

        $adapter = new S3StorageAdapter($s3Client, 'my-bucket');
        $adapter->writeStream('file.txt', $resource);

        fclose($resource);
    }

    #[Test]
    public function writeStreamWithContentType(): void
    {
        $resource = fopen('php://temp', 'r+');
        fwrite($resource, 'stream contents');
        rewind($resource);

        $s3Client = $this->createMock(S3Client::class);
        $s3Client->expects($this->once())
            ->method('putObject')
            ->with($this->callback(function ($input) {
                return $input->getContentType() === 'image/png';
            }))
            ->willReturn(ResultMockFactory::create(PutObjectOutput::class));

        $adapter = new S3StorageAdapter($s3Client, 'my-bucket');
        $adapter->writeStream('file.txt', $resource, ['Content-Type' => 'image/png']);

        fclose($resource);
    }

    #[Test]
    public function writeStreamWithPrefix(): void
    {
        $resource = fopen('php://temp', 'r+');
        fwrite($resource, 'data');
        rewind($resource);

        $s3Client = $this->createMock(S3Client::class);
        $s3Client->expects($this->once())
            ->method('putObject')
            ->with($this->callback(function ($input) {
                return $input->getKey() === 'uploads/file.txt';
            }))
            ->willReturn(ResultMockFactory::create(PutObjectOutput::class));

        $adapter = new S3StorageAdapter($s3Client, 'my-bucket', 'uploads');
        $adapter->writeStream('file.txt', $resource);

        fclose($resource);
    }

    #[Test]
    public function writeWithCustomMetadata(): void
    {
        $s3Client = $this->createMock(S3Client::class);
        $s3Client->expects($this->once())
            ->method('putObject')
            ->with($this->callback(function ($input) {
                return $input->getContentType() === 'text/plain'
                    && $input->getMetadata()['x-custom'] === 'value';
            }))
            ->willReturn(ResultMockFactory::create(PutObjectOutput::class));

        $adapter = new S3StorageAdapter($s3Client, 'my-bucket');
        $adapter->write('file.txt', 'contents', [
            'Content-Type' => 'text/plain',
            'x-custom' => 'value',
        ]);
    }

    #[Test]
    public function writeStreamWithCustomMetadata(): void
    {
        $resource = fopen('php://temp', 'r+');
        fwrite($resource, 'data');
        rewind($resource);

        $s3Client = $this->createMock(S3Client::class);
        $s3Client->expects($this->once())
            ->method('putObject')
            ->with($this->callback(function ($input) {
                return $input->getMetadata()['x-custom'] === 'value';
            }))
            ->willReturn(ResultMockFactory::create(PutObjectOutput::class));

        $adapter = new S3StorageAdapter($s3Client, 'my-bucket');
        $adapter->writeStream('file.txt', $resource, ['x-custom' => 'value']);

        fclose($resource);
    }

    #[Test]
    public function readStreamThrowsObjectNotFoundExceptionOn404(): void
    {
        $s3Client = $this->createMock(S3Client::class);
        $s3Client->method('getObject')
            ->willThrowException($this->createNoSuchKeyException());

        $adapter = new S3StorageAdapter($s3Client, 'my-bucket');

        $this->expectException(ObjectNotFoundException::class);
        $adapter->readStream('nonexistent.txt');
    }

    #[Test]
    public function readStreamWithPrefix(): void
    {
        $resultStream = $this->createMock(ResultStream::class);
        $resultStream->method('getChunks')->willReturn(['stream contents']);

        $s3Client = $this->createMock(S3Client::class);
        $s3Client->expects($this->once())
            ->method('getObject')
            ->with($this->callback(function ($input) {
                return $input->getKey() === 'uploads/file.txt';
            }))
            ->willReturn(ResultMockFactory::create(GetObjectOutput::class, [
                'Body' => $resultStream,
            ]));

        $adapter = new S3StorageAdapter($s3Client, 'my-bucket', 'uploads');
        $result = $adapter->readStream('file.txt');

        self::assertIsResource($result);
        self::assertSame('stream contents', stream_get_contents($result));
    }

    #[Test]
    public function readThrowsUnexpectedException(): void
    {
        $s3Client = $this->createMock(S3Client::class);
        $s3Client->method('getObject')
            ->willThrowException(new \RuntimeException('Connection lost'));

        $adapter = new S3StorageAdapter($s3Client, 'my-bucket');

        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('Connection lost');
        $adapter->read('file.txt');
    }

    #[Test]
    public function readStreamThrowsUnexpectedException(): void
    {
        $s3Client = $this->createMock(S3Client::class);
        $s3Client->method('getObject')
            ->willThrowException(new \RuntimeException('Connection lost'));

        $adapter = new S3StorageAdapter($s3Client, 'my-bucket');

        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('Connection lost');
        $adapter->readStream('file.txt');
    }

    #[Test]
    public function existsThrowsUnexpectedException(): void
    {
        $s3Client = $this->createMock(S3Client::class);
        $s3Client->method('headObject')
            ->willThrowException(new \RuntimeException('Connection lost'));

        $adapter = new S3StorageAdapter($s3Client, 'my-bucket');

        $this->expectException(\RuntimeException::class);
        $adapter->fileExists('file.txt');
    }

    #[Test]
    public function metadataThrowsUnexpectedException(): void
    {
        $s3Client = $this->createMock(S3Client::class);
        $s3Client->method('headObject')
            ->willThrowException(new \RuntimeException('Connection lost'));

        $adapter = new S3StorageAdapter($s3Client, 'my-bucket');

        $this->expectException(\RuntimeException::class);
        $adapter->metadata('file.txt');
    }

    #[Test]
    public function metadataWithNullLastModified(): void
    {
        $s3Client = $this->createMock(S3Client::class);
        $s3Client->method('headObject')
            ->willReturn(ResultMockFactory::create(HeadObjectOutput::class, [
                'ContentLength' => 512,
                'ContentType' => 'text/plain',
                'LastModified' => null,
            ]));

        $adapter = new S3StorageAdapter($s3Client, 'my-bucket');
        $metadata = $adapter->metadata('file.txt');

        self::assertSame('file.txt', $metadata->path);
        self::assertSame(512, $metadata->size);
        self::assertNull($metadata->lastModified);
    }

    #[Test]
    public function listContentsSkipsObjectsWithNullKey(): void
    {
        $now = new \DateTimeImmutable();

        $s3Client = $this->createMock(S3Client::class);
        $s3Client->method('listObjectsV2')
            ->willReturn(ResultMockFactory::create(ListObjectsV2Output::class, [
                'Contents' => [
                    new AwsObject(['Key' => null, 'Size' => 0]),
                    new AwsObject(['Key' => 'file.txt', 'Size' => 100, 'LastModified' => $now]),
                ],
                'CommonPrefixes' => [],
                'IsTruncated' => false,
            ]));

        $adapter = new S3StorageAdapter($s3Client, 'my-bucket');
        $items = iterator_to_array($adapter->listContents('', deep: true));

        self::assertCount(1, $items);
        self::assertSame('file.txt', $items[0]->path);
    }

    #[Test]
    public function listContentsWithNullLastModified(): void
    {
        $s3Client = $this->createMock(S3Client::class);
        $s3Client->method('listObjectsV2')
            ->willReturn(ResultMockFactory::create(ListObjectsV2Output::class, [
                'Contents' => [
                    new AwsObject(['Key' => 'file.txt', 'Size' => 100, 'LastModified' => null]),
                ],
                'CommonPrefixes' => [],
                'IsTruncated' => false,
            ]));

        $adapter = new S3StorageAdapter($s3Client, 'my-bucket');
        $items = iterator_to_array($adapter->listContents('', deep: true));

        self::assertCount(1, $items);
        self::assertNull($items[0]->lastModified);
    }

    #[Test]
    public function listContentsWithPrefixStripsPrefix(): void
    {
        $now = new \DateTimeImmutable();

        $s3Client = $this->createMock(S3Client::class);
        $s3Client->method('listObjectsV2')
            ->willReturn(ResultMockFactory::create(ListObjectsV2Output::class, [
                'Contents' => [
                    new AwsObject(['Key' => 'uploads/file.txt', 'Size' => 100, 'LastModified' => $now]),
                ],
                'CommonPrefixes' => [],
                'IsTruncated' => false,
            ]));

        $adapter = new S3StorageAdapter($s3Client, 'my-bucket', 'uploads');
        $items = iterator_to_array($adapter->listContents('', deep: true));

        self::assertCount(1, $items);
        self::assertSame('file.txt', $items[0]->path);
    }

    #[Test]
    public function publicUrlWithCustomPublicUrlAndPrefix(): void
    {
        $adapter = new S3StorageAdapter(
            $this->createMock(S3Client::class),
            'my-bucket',
            prefix: 'uploads',
            publicUrl: 'https://cdn.example.com',
        );

        self::assertSame(
            'https://cdn.example.com/uploads/file.txt',
            $adapter->publicUrl('file.txt'),
        );
    }

    private function createNoSuchKeyException(): NoSuchKeyException
    {
        $response = $this->createMock(ResponseInterface::class);
        $response->method('getInfo')
            ->willReturnCallback(fn(string $type) => match ($type) {
                'http_code' => 404,
                'url' => 'https://my-bucket.s3.amazonaws.com/nonexistent.txt',
                default => null,
            });
        $response->method('getHeaders')
            ->willReturn([]);
        $response->method('getContent')
            ->willReturn('');

        return new NoSuchKeyException($response);
    }

    #[Test]
    public function temporaryUploadFormSignsAPolicyOfTheConditions(): void
    {
        $client = new S3Client(['region' => 'ap-northeast-1', 'accessKeyId' => 'AKIDEXAMPLE', 'accessKeySecret' => 'secret']);
        $adapter = new S3StorageAdapter($client, 'my-bucket', 'wp-content/uploads');
        $expiration = new \DateTimeImmutable('2030-01-02T03:04:05+09:00');

        $form = $adapter->temporaryUploadForm('2026/12/a b.png', $expiration, [
            'Content-Type' => 'image/png',
            'content-length-range' => [10, 20],
        ]);

        self::assertSame('https://my-bucket.s3.ap-northeast-1.amazonaws.com/', $form->url);
        self::assertSame('wp-content/uploads/2026/12/a b.png', $form->fields['key']);
        self::assertSame('image/png', $form->fields['Content-Type']);
        self::assertSame('AWS4-HMAC-SHA256', $form->fields['x-amz-algorithm']);
        $date = substr($form->fields['x-amz-date'], 0, 8);
        self::assertMatchesRegularExpression('/^\d{8}T\d{6}Z$/', $form->fields['x-amz-date']);
        self::assertSame('AKIDEXAMPLE/' . $date . '/ap-northeast-1/s3/aws4_request', $form->fields['x-amz-credential']);
        self::assertArrayNotHasKey('x-amz-security-token', $form->fields);

        $policy = json_decode(base64_decode($form->fields['Policy'], true) ?: '', true, flags: \JSON_THROW_ON_ERROR);
        self::assertSame([
            'expiration' => '2030-01-01T18:04:05Z',
            'conditions' => [
                ['bucket' => 'my-bucket'],
                ['key' => 'wp-content/uploads/2026/12/a b.png'],
                ['x-amz-algorithm' => 'AWS4-HMAC-SHA256'],
                ['x-amz-credential' => $form->fields['x-amz-credential']],
                ['x-amz-date' => $form->fields['x-amz-date']],
                ['Content-Type' => 'image/png'],
                ['content-length-range', 10, 20],
            ],
        ], $policy);

        // SigV4: HMAC chain of "AWS4" + secret, date, region, service, terminator.
        $key = 'AWS4secret';
        foreach ([$date, 'ap-northeast-1', 's3', 'aws4_request'] as $part) {
            $key = hash_hmac('sha256', $part, $key, true);
        }
        self::assertSame(hash_hmac('sha256', $form->fields['Policy'], $key), $form->fields['X-Amz-Signature']);
    }

    #[Test]
    public function withPrefixIssuesFormsForKeysOutsideThePrefix(): void
    {
        $client = new S3Client(['region' => 'us-east-1', 'accessKeyId' => 'AKIDEXAMPLE', 'accessKeySecret' => 'secret']);
        $adapter = new S3StorageAdapter($client, 'my-bucket', 'wp-content/uploads', 'https://cdn.example.com');

        $staging = $adapter->withPrefix('staging/wp-content/uploads');
        $form = $staging->temporaryUploadForm('2026/12/a.png', new \DateTimeImmutable('+1 hour'));

        self::assertNotSame($adapter, $staging);
        self::assertSame('staging/wp-content/uploads/2026/12/a.png', $form->fields['key']);
        self::assertSame('https://cdn.example.com/staging/wp-content/uploads/2026/12/a.png', $staging->publicUrl('2026/12/a.png'));
        self::assertSame('https://cdn.example.com/wp-content/uploads/2026/12/a.png', $adapter->publicUrl('2026/12/a.png'), 'the original is unchanged');
        self::assertSame('a.png', $adapter->withPrefix('')->temporaryUploadForm('a.png', new \DateTimeImmutable('+1 hour'))->fields['key']);
    }

    #[Test]
    public function temporaryUploadFormCarriesTheSessionToken(): void
    {
        $credentials = new class implements CredentialProvider {
            public function getCredentials(Configuration $configuration): Credentials
            {
                return new Credentials('ASIAEXAMPLE', 'secret', 'session-token');
            }
        };
        $client = new S3Client(['region' => 'us-east-1', 'endpoint' => 'https://127.0.0.1:9000'], $credentials);
        $adapter = new S3StorageAdapter($client, 'my-bucket', credentialProvider: $credentials);

        $form = $adapter->temporaryUploadForm('a.txt', new \DateTimeImmutable('+1 hour'));

        self::assertSame('https://127.0.0.1:9000/my-bucket', $form->url, 'an IP endpoint is path-style');
        self::assertSame('session-token', $form->fields['x-amz-security-token']);
        self::assertStringContainsString('"x-amz-security-token":"session-token"', base64_decode($form->fields['Policy'], true) ?: '');
        self::assertArrayNotHasKey('Content-Type', $form->fields);
    }

    #[Test]
    public function temporaryUploadFormNeedsCredentials(): void
    {
        $adapter = new S3StorageAdapter(new S3Client(['region' => 'us-east-1'], new NullProvider()), 'my-bucket', credentialProvider: new NullProvider());

        $this->expectException(StorageException::class);
        $adapter->temporaryUploadForm('a.txt', new \DateTimeImmutable('+1 hour'));
    }

    #[Test]
    public function temporaryUploadFormRejectsAnInvalidSizeRange(): void
    {
        $adapter = new S3StorageAdapter(new S3Client(['region' => 'us-east-1', 'accessKeyId' => 'a', 'accessKeySecret' => 'b']), 'my-bucket');

        $this->expectException(InvalidArgumentException::class);
        $adapter->temporaryUploadForm('a.txt', new \DateTimeImmutable('+1 hour'), ['content-length-range' => [20, 10]]);
    }
}
