# S3 Storage

English | [日本語](../../ja/components/storage/s3-storage.md)

**Package:** `wppack/s3-storage`
**Namespace:** `WPPack\Component\Storage\Bridge\S3\`
**Category:** Data

The Amazon S3 adapter of the [Storage component](./README.md). It uses `async-aws/s3` to access S3-compatible object storage.

## Installation

```bash
composer require wppack/s3-storage
```

## DSN format

An S3 virtual-hosted-style URL works as the DSN:

```
s3://{bucket}.s3.{region}.amazonaws.com/{prefix}
```

```php
// Default credentials (IAM role, environment variables, etc.)
's3://my-bucket.s3.ap-northeast-1.amazonaws.com/uploads'

// Explicit credentials
's3://ACCESS_KEY:SECRET_KEY@my-bucket.s3.us-east-1.amazonaws.com'

// With a public URL
's3://my-bucket.s3.ap-northeast-1.amazonaws.com/uploads?public_url=https://cdn.example.com'

// Custom endpoint (MinIO, LocalStack, etc.)
's3://my-bucket?endpoint=http://localhost:9000'
```

### Host formats

| Format | Example | Description |
|------|------|------|
| Virtual host (with region) | `my-bucket.s3.ap-northeast-1.amazonaws.com` | The bucket name and region are extracted |
| Virtual host (without region) | `my-bucket.s3.amazonaws.com` | The bucket name is extracted; the SDK decides the region (environment variables, profile, or else `us-east-1`) |
| Plain host | `my-bucket` | Host = bucket name (for custom endpoints) |

### Query options

| Option | Description | Example |
|-----------|------|------|
| `public_url` | Public base URL (used by `publicUrl()`) | `https://cdn.example.com` |
| `endpoint` | Custom endpoint (MinIO, R2, etc.) | `http://localhost:9000` |
| `region` | Region (only used with a plain host) | `ap-northeast-1` |

The access key and secret key are URL-decoded. URL-encode values that contain `+` or `@`.

### `$options`

The second argument of `Storage::fromDsn()` takes the following keys. `region` takes precedence over the DSN; the other keys are used when the DSN has no value.

| Key | Description |
|------|------|
| `s3_client` | The `S3Client` instance to use. When it is given, the credentials, region, and endpoint settings do not affect the client |
| `region` | Region |
| `endpoint` | Custom endpoint |
| `access_key` / `secret_key` | Credentials (both are required) |
| `bucket` | Bucket name (when the DSN has no host) |
| `prefix` | Path prefix (when the DSN has no path) |
| `public_url` | Public base URL |

## Usage

### With a DSN

```php
use WPPack\Component\Storage\Adapter\Storage;

$adapter = Storage::fromDsn('s3://my-bucket.s3.ap-northeast-1.amazonaws.com/uploads');

$adapter->write('images/photo.jpg', $contents, ['Content-Type' => 'image/jpeg']);
$url = $adapter->publicUrl('images/photo.jpg');
```

### Direct instantiation

```php
use AsyncAws\S3\S3Client;
use WPPack\Component\Storage\Bridge\S3\S3StorageAdapter;

$s3Client = new S3Client(['region' => 'ap-northeast-1']);

$adapter = new S3StorageAdapter(
    s3Client: $s3Client,
    bucket: 'my-bucket',
    prefix: 'uploads',
    publicUrl: 'https://cdn.example.com',
);
```

## Constructor parameters

| Parameter | Type | Description |
|-----------|------|------|
| `$s3Client` | `S3Client` | async-aws S3 client |
| `$bucket` | `string` | Bucket name |
| `$prefix` | `string` | Path prefix (default: `''`) |
| `$publicUrl` | `?string` | Public base URL (default: `null`) |
| `$credentialProvider` | `?CredentialProvider` | Credentials that sign upload forms (default: the default chain of async-aws) |

## Metadata on write

`Content-Type` in `$metadata` of `write()` / `writeStream()` becomes the Content-Type of the object. Other keys are saved as S3 user-defined metadata (`x-amz-meta-*`).

## Generating URLs

### Public URL

```php
// With a public URL
$adapter = new S3StorageAdapter($s3Client, 'my-bucket', 'uploads', 'https://cdn.example.com');
$adapter->publicUrl('images/photo.jpg');
// => 'https://cdn.example.com/uploads/images/photo.jpg'

// Without a public URL (direct S3 URL)
$adapter = new S3StorageAdapter($s3Client, 'my-bucket', 'uploads');
$adapter->publicUrl('images/photo.jpg');
// => 'https://my-bucket.s3.amazonaws.com/uploads/images/photo.jpg'
```

Without a public URL, a URL in this form is returned whatever the custom endpoint or region is. Specify `public_url` for MinIO and R2.

### Signed temporary URL

Generates an S3 pre-signed URL. Use it for temporary access to private objects.

```php
$url = $adapter->temporaryUrl('private/document.pdf', new \DateTimeImmutable('+1 hour'));
// => 'https://my-bucket.s3.ap-northeast-1.amazonaws.com/uploads/private/document.pdf?...&X-Amz-Signature=...'
```

### Signed temporary upload URL

Generates an S3 pre-signed PUT URL. Use it when the client uploads a file directly to S3 without going through the server.

```php
$url = $adapter->temporaryUploadUrl('uploads/photo.jpg', new \DateTimeImmutable('+1 hour'), [
    'Content-Type' => 'image/jpeg',
    'Content-Length' => 1024000,
]);
// => 'https://my-bucket.s3.ap-northeast-1.amazonaws.com/uploads/uploads/photo.jpg?...&X-Amz-Signature=...'
```

A pre-signed URL of async-aws signs only the `host` header. `Content-Type` and `Content-Length` in `$options` are not part of the URL, and S3 does not check the Content-Type or size of what is uploaded. To make S3 check them, use the upload form described next.

### Signed upload form (POST policy)

`temporaryUploadForm()` generates a form for S3 POST Object, with a policy signed with SigV4 (this method exists only on `S3StorageAdapter`). S3 checks the conditions of the policy on upload and rejects uploads that do not meet them.

```php
$form = $adapter->temporaryUploadForm('2026/12/photo.jpg', new \DateTimeImmutable('+1 hour'), [
    'Content-Type' => 'image/jpeg',
    'content-length-range' => [1, 10 * 1024 * 1024],
]);

$form->url;    // => 'https://my-bucket.s3.ap-northeast-1.amazonaws.com/'
$form->fields; // => ['key' => 'uploads/2026/12/photo.jpg', 'Content-Type' => 'image/jpeg', 'x-amz-credential' => ..., 'Policy' => ..., 'X-Amz-Signature' => ...]
```

The client sends a `multipart/form-data` POST to `$form->url` with every field of `$form->fields`, followed by the file itself (in a field named `file`) as the last field.

| Condition | S3 response when violated |
|------|------------------|
| Key (exact match) | 403 `AccessDenied` |
| `Content-Type` (exact match, when given) | 403 `AccessDenied` |
| `content-length-range` (when given) | 400 `EntityTooLarge` / `EntityTooSmall` |
| Expiration | 403 `AccessDenied` (Policy expired) |

The URL is determined by the client configuration (custom endpoint, path style, region). With temporary credentials (IAM role), `x-amz-security-token` is also included in the fields and the policy. A `StorageException` is thrown when no credentials are available, and an `InvalidArgumentException` when the `content-length-range` is invalid.

## Visibility

`setVisibility()` changes the ACL of the object with `PutObjectAcl`. `Visibility::PUBLIC` is `public-read`, and `Visibility::PRIVATE` is `private`.

## Path prefix

When you specify `prefix`, every operation uses the path with the prefix added. The path of the DSN becomes the prefix.

```php
// /uploads becomes the prefix
$adapter = Storage::fromDsn('s3://my-bucket.s3.ap-northeast-1.amazonaws.com/uploads');

$adapter->write('2024/01/photo.jpg', $contents);
// Actual S3 key: 'uploads/2024/01/photo.jpg'

$adapter->read('2024/01/photo.jpg');
// Actual S3 key: 'uploads/2024/01/photo.jpg'

$adapter->listContents('2024/01/');
// Actual prefix: 'uploads/2024/01/'
// The prefix is removed from the returned paths
```

## Batch deletion

`deleteMultiple()` deletes in batches with the S3 `DeleteObjects` API. One request handles up to 1,000 objects; larger lists are split automatically.

```php
$adapter->deleteMultiple(['old-1.txt', 'old-2.txt', 'old-3.txt']);
```

## S3-compatible storage

With a custom endpoint, the adapter also works with S3-compatible object storage (MinIO, Cloudflare R2, etc.).

```php
// MinIO
$adapter = Storage::fromDsn('s3://minioadmin:minioadmin@my-bucket?endpoint=http://localhost:9000');

// Cloudflare R2
$adapter = Storage::fromDsn('s3://my-bucket?endpoint=https://<account-id>.r2.cloudflarestorage.com');
```

URLs are virtual-hosted style (`http://my-bucket.localhost:9000/`). They are path style (`http://127.0.0.1:9000/my-bucket/`) when the host of the endpoint is an IP address (for example, `http://127.0.0.1:9000`) or when the bucket name contains a dot. To use path style with an endpoint that has a host name, pass a configured client.

```php
use AsyncAws\S3\S3Client;

$adapter = Storage::fromDsn('s3://my-bucket', [
    's3_client' => new S3Client([
        'endpoint' => 'http://localhost:9000',
        'pathStyleEndpoint' => true,
        'accessKeyId' => 'minioadmin',
        'accessKeySecret' => 'minioadmin',
    ]),
]);
```

## S3 API mapping

| StorageAdapterInterface | S3 API |
|------------------------|--------|
| `write()` / `writeStream()` | `PutObject` |
| `read()` / `readStream()` | `GetObject` |
| `delete()` | `DeleteObject` |
| `deleteMultiple()` | `DeleteObjects` |
| `fileExists()` | `HeadObject` |
| `directoryExists()` | `ListObjectsV2` (checks that the prefix exists) |
| `createDirectory()` | `PutObject` (empty marker) |
| `deleteDirectory()` | `ListObjectsV2` + `DeleteObjects` |
| `copy()` | `CopyObject` |
| `move()` | `CopyObject` + `DeleteObject` |
| `metadata()` | `HeadObject` |
| `publicUrl()` | Builds the URL (no API call) |
| `temporaryUrl()` | Generates a pre-signed URL (GET) |
| `temporaryUploadUrl()` | Generates a pre-signed URL (PUT) |
| `temporaryUploadForm()` | Generates and signs a POST policy (no S3 API call) |
| `setVisibility()` | `PutObjectAcl` |
| `listContents()` | `ListObjectsV2` (with pagination) |

## Internal method mapping

| Internal method | Description |
|-------------|------|
| `prefixPath(string $path)` | Adds the prefix to a path |
| `stripPath(string $path)` | Removes the prefix from a path |

## Exception handling

The `execute()` wrapper of `AbstractStorageAdapter` converts S3-specific errors to `StorageException`. When the object does not exist, `read()` / `readStream()` / `metadata()` throw `ObjectNotFoundException`.

```php
use WPPack\Component\Storage\Exception\ObjectNotFoundException;
use WPPack\Component\Storage\Exception\StorageException;

try {
    $contents = $adapter->read('nonexistent.txt');
} catch (ObjectNotFoundException $e) {
    // The object does not exist
} catch (StorageException $e) {
    // Connection error, authentication error, etc.
}
```

## Dependencies

- `wppack/storage` — Storage core package
- `wppack/dsn` — parses DSNs
- `async-aws/s3` — AWS S3 SDK
