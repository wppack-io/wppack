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

namespace WPPack\Plugin\S3StoragePlugin\Tests\PreSignedUrl;

use AsyncAws\S3\S3Client;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use WPPack\Component\HttpFoundation\Request;
use WPPack\Component\Storage\Bridge\S3\S3StorageAdapter;
use WPPack\Plugin\S3StoragePlugin\MalwareScan\MalwareScanConfiguration;
use WPPack\Plugin\S3StoragePlugin\MalwareScan\MalwareScanGuard;
use WPPack\Plugin\S3StoragePlugin\PreSignedUrl\PreSignedUrlController;
use WPPack\Plugin\S3StoragePlugin\PreSignedUrl\PreSignedUrlGenerator;
use WPPack\Plugin\S3StoragePlugin\PreSignedUrl\UploadPolicy;
use WPPack\Plugin\S3StoragePlugin\Tests\MalwareScan\InMemoryMalwareScanObjectStore;

final class PreSignedUrlControllerTest extends TestCase
{
    private function createController(
        ?PreSignedUrlGenerator $generator = null,
        ?UploadPolicy $policy = null,
    ): PreSignedUrlController {
        $generator ??= new PreSignedUrlGenerator(
            new S3StorageAdapter(
                new S3Client(['region' => 'us-east-1', 'accessKeyId' => 'AKIDEXAMPLE', 'accessKeySecret' => 'secret']),
                'test-bucket',
                'uploads',
            ),
        );
        $policy ??= new UploadPolicy(allowedMimeTypes: []);

        return new PreSignedUrlController($generator, $policy);
    }

    #[Test]
    public function returnsPresignedUrlForValidRequest(): void
    {
        $controller = $this->createController();

        $request = new Request(
            content: '{"filename":"test.jpg","content_type":"image/jpeg","content_length":"1024"}',
        );

        $response = $controller->__invoke($request);

        self::assertSame(200, $response->statusCode);

        $data = json_decode($response->content, true);
        self::assertIsArray($data);
        self::assertSame('POST', $data['method']);
        self::assertSame('https://test-bucket.s3.us-east-1.amazonaws.com/', $data['url']);
        self::assertSame('uploads/' . $data['key'], $data['fields']['key']);
        self::assertSame('image/jpeg', $data['fields']['Content-Type']);
        self::assertArrayHasKey('Policy', $data['fields']);
        self::assertArrayHasKey('X-Amz-Signature', $data['fields']);
    }

    #[Test]
    public function returnsErrorWhenFilenameIsMissing(): void
    {
        $controller = $this->createController();

        $request = new Request(
            content: '{"content_type":"image/jpeg","content_length":"1024"}',
        );

        $response = $controller->__invoke($request);

        self::assertSame(400, $response->statusCode);
    }

    #[Test]
    public function returnsErrorWhenContentTypeIsMissing(): void
    {
        $controller = $this->createController();

        $request = new Request(
            content: '{"filename":"test.jpg","content_length":"1024"}',
        );

        $response = $controller->__invoke($request);

        self::assertSame(400, $response->statusCode);
    }

    #[Test]
    public function returnsErrorWhenContentLengthIsMissing(): void
    {
        $controller = $this->createController();

        $request = new Request(
            content: '{"filename":"test.jpg","content_type":"image/jpeg"}',
        );

        $response = $controller->__invoke($request);

        self::assertSame(400, $response->statusCode);
    }

    #[Test]
    public function returnsErrorWhenContentTypeNotAllowed(): void
    {
        $policy = new UploadPolicy(allowedMimeTypes: ['image/jpeg']);
        $controller = $this->createController(policy: $policy);

        $request = new Request(
            content: '{"filename":"test.html","content_type":"text/html","content_length":"1024"}',
        );

        $response = $controller->__invoke($request);

        self::assertSame(400, $response->statusCode);
    }

    #[Test]
    public function returnsErrorWhenContentLengthExceedsMax(): void
    {
        $policy = new UploadPolicy(maxFileSize: 100, allowedMimeTypes: []);
        $controller = $this->createController(policy: $policy);

        $request = new Request(
            content: '{"filename":"test.jpg","content_type":"image/jpeg","content_length":"200"}',
        );

        $response = $controller->__invoke($request);

        self::assertSame(400, $response->statusCode);
    }

    #[Test]
    public function worksWithPostData(): void
    {
        $controller = $this->createController();

        $request = new Request(
            post: ['filename' => 'test.jpg', 'content_type' => 'image/jpeg', 'content_length' => '1024'],
        );

        $response = $controller->__invoke($request);

        self::assertSame(200, $response->statusCode);
    }

    #[Test]
    public function refusesUploadsAndLogsWhenTheMalwareScanIsMisconfigured(): void
    {
        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects(self::once())->method('error')->with(self::stringContains('must be outside the uploads path'));

        $controller = new PreSignedUrlController(
            new PreSignedUrlGenerator(
                new S3StorageAdapter(
                    new S3Client(['region' => 'us-east-1', 'accessKeyId' => 'AKIDEXAMPLE', 'accessKeySecret' => 'secret']),
                    'test-bucket',
                    'uploads',
                ),
                new MalwareScanGuard(
                    new MalwareScanConfiguration(enabled: true, stagingPrefix: 'uploads/staging'),
                    new InMemoryMalwareScanObjectStore(),
                    'uploads',
                ),
            ),
            new UploadPolicy(allowedMimeTypes: []),
            $logger,
        );

        $response = $controller(new Request(content: '{"filename":"a.jpg","content_type":"image/jpeg","content_length":"10"}'));

        self::assertSame(503, $response->statusCode);
        self::assertArrayNotHasKey('fields', (array) $response->data);
    }
}
