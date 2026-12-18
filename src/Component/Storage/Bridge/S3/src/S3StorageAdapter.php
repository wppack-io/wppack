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

namespace WPPack\Component\Storage\Bridge\S3;

use AsyncAws\Core\Credentials\ChainProvider;
use AsyncAws\Core\Credentials\CredentialProvider;
use AsyncAws\S3\Exception\NoSuchKeyException;
use AsyncAws\S3\Input\CopyObjectRequest;
use AsyncAws\S3\Input\DeleteObjectRequest;
use AsyncAws\S3\Input\DeleteObjectsRequest;
use AsyncAws\S3\Input\GetObjectRequest;
use AsyncAws\S3\Input\HeadBucketRequest;
use AsyncAws\S3\Input\HeadObjectRequest;
use AsyncAws\S3\Input\ListObjectsV2Request;
use AsyncAws\S3\Input\PutObjectAclRequest;
use AsyncAws\S3\Input\PutObjectRequest;
use AsyncAws\S3\S3Client;
use AsyncAws\S3\ValueObject\AwsObject;
use AsyncAws\S3\ValueObject\Delete;
use AsyncAws\S3\ValueObject\ObjectIdentifier;
use WPPack\Component\Storage\Adapter\AbstractStorageAdapter;
use WPPack\Component\Storage\Exception\InvalidArgumentException;
use WPPack\Component\Storage\Exception\ObjectNotFoundException;
use WPPack\Component\Storage\Exception\StorageException;
use WPPack\Component\Storage\ObjectMetadata;
use WPPack\Component\Storage\Visibility;

final class S3StorageAdapter extends AbstractStorageAdapter
{
    private ?CredentialProvider $defaultCredentialProvider = null;

    /**
     * @param CredentialProvider|null $credentialProvider signs upload forms;
     *                                                    defaults to the chain the S3Client uses (configuration,
     *                                                    environment, profile, container / instance role)
     */
    public function __construct(
        private readonly S3Client $s3Client,
        private readonly string $bucket,
        private readonly string $prefix = '',
        private readonly ?string $publicUrl = null,
        private readonly ?CredentialProvider $credentialProvider = null,
    ) {}

    /**
     * This adapter, on the same bucket and client, with paths relative to
     * another key prefix; e.g. to issue an upload form for a key outside the
     * prefix of this adapter.
     */
    public function withPrefix(string $prefix): self
    {
        return new self($this->s3Client, $this->bucket, $prefix, $this->publicUrl, $this->credentialProvider);
    }

    /**
     * Creates a browser upload form whose policy S3 checks on upload: the
     * exact key, and optionally the Content-Type and a size range.
     *
     * A pre-signed PUT URL signs only the host, so S3 does not check the
     * Content-Type or the size of what is sent to it; a POST policy does.
     *
     * @param array{Content-Type?: string, content-length-range?: array{int, int}} $conditions
     *
     * @throws InvalidArgumentException if the size range is invalid
     * @throws StorageException         if no credentials are available to sign the policy
     */
    public function temporaryUploadForm(string $path, \DateTimeInterface $expiration, array $conditions = []): S3PresignedPost
    {
        $configuration = $this->s3Client->getConfiguration();
        $credentials = ($this->credentialProvider ?? $this->getDefaultCredentialProvider())->getCredentials($configuration);

        if ($credentials === null) {
            throw new StorageException('Cannot sign an S3 upload form without AWS credentials.');
        }

        $region = $configuration->get('region') ?? 'us-east-1';
        $now = new \DateTimeImmutable('now', new \DateTimeZone('UTC'));
        $date = $now->format('Ymd');
        $fields = [
            'key' => $this->prefixPath($path),
            'x-amz-algorithm' => 'AWS4-HMAC-SHA256',
            'x-amz-credential' => sprintf('%s/%s/%s/s3/aws4_request', $credentials->getAccessKeyId(), $date, $region),
            'x-amz-date' => $now->format('Ymd\\THis\\Z'),
        ];

        if (($sessionToken = $credentials->getSessionToken()) !== null) {
            $fields['x-amz-security-token'] = $sessionToken;
        }

        if (isset($conditions['Content-Type'])) {
            $fields['Content-Type'] = $conditions['Content-Type'];
        }

        $policyConditions = [['bucket' => $this->bucket]];
        foreach ($fields as $name => $value) {
            $policyConditions[] = [$name => $value];
        }

        if (isset($conditions['content-length-range'])) {
            [$min, $max] = $conditions['content-length-range'];

            if ($min < 0 || $max < $min) {
                throw new InvalidArgumentException(sprintf('Invalid content-length-range [%d, %d].', $min, $max));
            }

            $policyConditions[] = ['content-length-range', $min, $max];
        }

        $policy = base64_encode(json_encode([
            'expiration' => \DateTimeImmutable::createFromInterface($expiration)
                ->setTimezone(new \DateTimeZone('UTC'))
                ->format('Y-m-d\\TH:i:s\\Z'),
            'conditions' => $policyConditions,
        ], \JSON_THROW_ON_ERROR | \JSON_UNESCAPED_SLASHES));

        $signingKey = hash_hmac('sha256', $date, 'AWS4' . $credentials->getSecretKey(), true);
        $signingKey = hash_hmac('sha256', $region, $signingKey, true);
        $signingKey = hash_hmac('sha256', 's3', $signingKey, true);
        $signingKey = hash_hmac('sha256', 'aws4_request', $signingKey, true);

        $fields['Policy'] = $policy;
        $fields['X-Amz-Signature'] = hash_hmac('sha256', $policy, $signingKey);

        return new S3PresignedPost($this->bucketUrl(), $fields);
    }

    public function getName(): string
    {
        return 's3';
    }

    protected function doWrite(string $path, string $contents, array $metadata = []): void
    {
        $input = [
            'Bucket' => $this->bucket,
            'Key' => $this->prefixPath($path),
            'Body' => $contents,
        ];

        if (isset($metadata['Content-Type'])) {
            $input['ContentType'] = $metadata['Content-Type'];
            unset($metadata['Content-Type']);
        }

        if ($metadata !== []) {
            $input['Metadata'] = $metadata;
        }

        $this->s3Client->putObject(new PutObjectRequest($input))->resolve();
    }

    protected function doWriteStream(string $path, mixed $resource, array $metadata = []): void
    {
        $input = [
            'Bucket' => $this->bucket,
            'Key' => $this->prefixPath($path),
            'Body' => $resource,
        ];

        if (isset($metadata['Content-Type'])) {
            $input['ContentType'] = $metadata['Content-Type'];
            unset($metadata['Content-Type']);
        }

        if ($metadata !== []) {
            $input['Metadata'] = $metadata;
        }

        $this->s3Client->putObject(new PutObjectRequest($input))->resolve();
    }

    protected function doRead(string $path): string
    {
        try {
            $result = $this->s3Client->getObject(new GetObjectRequest([
                'Bucket' => $this->bucket,
                'Key' => $this->prefixPath($path),
            ]));

            return $result->getBody()->getContentAsString();
        } catch (\Throwable $e) {
            if ($this->isNotFoundException($e)) {
                throw new ObjectNotFoundException($path, $e);
            }
            throw $e;
        }
    }

    protected function doReadStream(string $path): mixed
    {
        $stream = null;

        try {
            $result = $this->s3Client->getObject(new GetObjectRequest([
                'Bucket' => $this->bucket,
                'Key' => $this->prefixPath($path),
            ]));

            $stream = fopen('php://temp', 'r+');
            \assert($stream !== false);

            foreach ($result->getBody()->getChunks() as $chunk) {
                fwrite($stream, $chunk);
            }

            rewind($stream);

            $result = $stream;
            $stream = null;

            return $result;
        } catch (\Throwable $e) {
            if (\is_resource($stream)) {
                fclose($stream);
            }

            if ($this->isNotFoundException($e)) {
                throw new ObjectNotFoundException($path, $e);
            }
            throw $e;
        }
    }

    protected function doDelete(string $path): void
    {
        $this->s3Client->deleteObject(new DeleteObjectRequest([
            'Bucket' => $this->bucket,
            'Key' => $this->prefixPath($path),
        ]))->resolve();
    }

    protected function doDeleteMultiple(array $paths): void
    {
        if ($paths === []) {
            return;
        }

        $objects = array_map(
            fn(string $path): ObjectIdentifier => new ObjectIdentifier(['Key' => $this->prefixPath($path)]),
            $paths,
        );

        // S3 allows max 1000 objects per request
        foreach (array_chunk($objects, 1000) as $chunk) {
            $this->s3Client->deleteObjects(new DeleteObjectsRequest([
                'Bucket' => $this->bucket,
                'Delete' => new Delete(['Objects' => $chunk]),
            ]))->resolve();
        }
    }

    protected function doFileExists(string $path): bool
    {
        try {
            $this->s3Client->headObject(new HeadObjectRequest([
                'Bucket' => $this->bucket,
                'Key' => $this->prefixPath($path),
            ]))->resolve();

            return true;
        } catch (\Throwable $e) {
            if ($this->isNotFoundException($e)) {
                return false;
            }
            throw $e;
        }
    }

    protected function doCreateDirectory(string $path): void
    {
        $dirKey = $this->prefixPath($path);

        if (!str_ends_with($dirKey, '/')) {
            $dirKey .= '/';
        }

        $this->s3Client->putObject(new PutObjectRequest([
            'Bucket' => $this->bucket,
            'Key' => $dirKey,
            'Body' => '',
        ]))->resolve();
    }

    protected function doDeleteDirectory(string $path): void
    {
        $prefix = $this->prefixPath($path);

        if (!str_ends_with($prefix, '/')) {
            $prefix .= '/';
        }

        $result = $this->s3Client->listObjectsV2(new ListObjectsV2Request([
            'Bucket' => $this->bucket,
            'Prefix' => $prefix,
        ]));

        $objects = [];

        foreach ($result as $object) {
            if (!$object instanceof AwsObject) {
                continue;
            }

            $objectKey = $object->getKey();
            if ($objectKey === null) {
                continue;
            }

            $objects[] = new ObjectIdentifier(['Key' => $objectKey]);

            // S3 allows max 1000 objects per DeleteObjects request
            if (\count($objects) === 1000) {
                $this->s3Client->deleteObjects(new DeleteObjectsRequest([
                    'Bucket' => $this->bucket,
                    'Delete' => new Delete(['Objects' => $objects]),
                ]))->resolve();
                $objects = [];
            }
        }

        if ($objects !== []) {
            $this->s3Client->deleteObjects(new DeleteObjectsRequest([
                'Bucket' => $this->bucket,
                'Delete' => new Delete(['Objects' => $objects]),
            ]))->resolve();
        }
    }

    protected function doDirectoryExists(string $path): bool
    {
        $prefix = $this->prefixPath($path);

        if (!str_ends_with($prefix, '/')) {
            $prefix .= '/';
        }

        $result = $this->s3Client->listObjectsV2(new ListObjectsV2Request([
            'Bucket' => $this->bucket,
            'Prefix' => $prefix,
            'MaxKeys' => 1,
        ]));

        foreach ($result as $object) {
            return true;
        }

        return false;
    }

    protected function doCopy(string $source, string $destination): void
    {
        $this->s3Client->copyObject(new CopyObjectRequest([
            'Bucket' => $this->bucket,
            // Sent as a header, which async-aws does not encode.
            'CopySource' => $this->bucket . '/' . str_replace('%2F', '/', rawurlencode($this->prefixPath($source))),
            'Key' => $this->prefixPath($destination),
        ]))->resolve();
    }

    protected function doMetadata(string $path): ObjectMetadata
    {
        try {
            $result = $this->s3Client->headObject(new HeadObjectRequest([
                'Bucket' => $this->bucket,
                'Key' => $this->prefixPath($path),
            ]));
            $result->resolve();

            $lastModified = $result->getLastModified();

            return new ObjectMetadata(
                path: $path,
                size: (int) $result->getContentLength(),
                lastModified: $lastModified !== null ? \DateTimeImmutable::createFromInterface($lastModified) : null,
                mimeType: $result->getContentType(),
            );
        } catch (\Throwable $e) {
            if ($this->isNotFoundException($e)) {
                throw new ObjectNotFoundException($path, $e);
            }
            throw $e;
        }
    }

    protected function doPublicUrl(string $path): string
    {
        $prefixedPath = $this->prefixPath($path);

        if ($this->publicUrl !== null) {
            return rtrim($this->publicUrl, '/') . '/' . ltrim($prefixedPath, '/');
        }

        return sprintf('https://%s.s3.amazonaws.com/%s', $this->bucket, $prefixedPath);
    }

    protected function doTemporaryUrl(string $path, \DateTimeInterface $expiration): string
    {
        $input = new GetObjectRequest([
            'Bucket' => $this->bucket,
            'Key' => $this->prefixPath($path),
        ]);

        return $this->s3Client->presign($input, \DateTimeImmutable::createFromInterface($expiration));
    }

    protected function doTemporaryUploadUrl(string $path, \DateTimeInterface $expiration, array $options = []): string
    {
        $input = [
            'Bucket' => $this->bucket,
            'Key' => $this->prefixPath($path),
        ];

        if (isset($options['Content-Type'])) {
            $input['ContentType'] = (string) $options['Content-Type'];
        }

        if (isset($options['Content-Length'])) {
            $input['ContentLength'] = (int) $options['Content-Length'];
        }

        return $this->s3Client->presign(
            new PutObjectRequest($input),
            \DateTimeImmutable::createFromInterface($expiration),
        );
    }

    protected function doSetVisibility(string $path, Visibility $visibility): void
    {
        $acl = match ($visibility) {
            Visibility::PUBLIC => 'public-read',
            Visibility::PRIVATE => 'private',
        };

        $this->s3Client->putObjectAcl(new PutObjectAclRequest([
            'Bucket' => $this->bucket,
            'Key' => $this->prefixPath($path),
            'ACL' => $acl,
        ]))->resolve();
    }

    protected function doListContents(string $path, bool $deep): iterable
    {
        $fullPrefix = $this->prefixPath($path);

        $input = [
            'Bucket' => $this->bucket,
            'Prefix' => $fullPrefix,
        ];

        if (!$deep) {
            $input['Delimiter'] = '/';
        }

        $result = $this->s3Client->listObjectsV2(new ListObjectsV2Request($input));

        // Yield file objects from Contents
        foreach ($result as $object) {
            if (!$object instanceof AwsObject) {
                continue;
            }

            $objectKey = $object->getKey();
            if ($objectKey === null) {
                continue;
            }

            $strippedPath = $this->stripPath($objectKey);
            $lastModified = $object->getLastModified();

            yield new ObjectMetadata(
                path: $strippedPath,
                size: (int) $object->getSize(),
                lastModified: $lastModified !== null ? \DateTimeImmutable::createFromInterface($lastModified) : null,
            );
        }

        // Yield directory entries from CommonPrefixes (only in non-deep mode)
        if (!$deep) {
            foreach ($result->getCommonPrefixes() as $commonPrefix) {
                $prefixValue = $commonPrefix->getPrefix();
                if ($prefixValue === null) {
                    continue;
                }

                $dirPath = $this->stripPath($prefixValue);

                yield new ObjectMetadata(
                    path: rtrim($dirPath, '/') . '/',
                    isDirectory: true,
                );
            }
        }
    }

    /**
     * The URL of the bucket, as the client resolves it: virtual-hosted or
     * path-style, custom endpoint, region.
     */
    private function bucketUrl(): string
    {
        $url = $this->s3Client->presign(new HeadBucketRequest(['Bucket' => $this->bucket]));

        return explode('?', $url, 2)[0];
    }

    private function getDefaultCredentialProvider(): CredentialProvider
    {
        return $this->defaultCredentialProvider ??= ChainProvider::createDefaultChain();
    }

    private function prefixPath(string $path): string
    {
        if ($this->prefix === '') {
            return $path;
        }

        return rtrim($this->prefix, '/') . '/' . ltrim($path, '/');
    }

    private function stripPath(string $path): string
    {
        if ($this->prefix === '') {
            return $path;
        }

        $prefix = rtrim($this->prefix, '/') . '/';

        if (str_starts_with($path, $prefix)) {
            return substr($path, \strlen($prefix));
        }

        return $path;
    }

    private function isNotFoundException(\Throwable $e): bool
    {
        return $e instanceof NoSuchKeyException;
    }
}
