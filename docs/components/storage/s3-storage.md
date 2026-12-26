# Amazon S3

English | [日本語](../../ja/components/storage/s3-storage.md)

How to connect to Amazon S3 and to S3-compatible storages such as MinIO and Cloudflare R2. For reading and writing files, see [Working with files](usage.md).

## Installation

```bash
composer require wppack/s3-storage
```

It uses `async-aws/s3` to access AWS.

## Connect

```php
use WPPack\Component\Storage\Adapter\Storage;

$storage = Storage::fromDsn('s3://my-bucket.s3.ap-northeast-1.amazonaws.com/uploads');

$storage->write('images/photo.jpg', $contents, ['Content-Type' => 'image/jpeg']);
```

Without credentials in the DSN, async-aws obtains them in its standard way, such as an IAM role or environment variables.

## DSN format

```text
s3://{access_key}:{secret_key}@{bucket}.s3.{region}.amazonaws.com/{prefix}?{options}
```

```php
// IAM role, environment variables, and so on
's3://my-bucket.s3.ap-northeast-1.amazonaws.com/uploads'

// Access key
's3://ACCESS_KEY:SECRET_KEY@my-bucket.s3.us-east-1.amazonaws.com'

// URL of a CDN
's3://my-bucket.s3.ap-northeast-1.amazonaws.com/uploads?public_url=https://cdn.example.com'

// Custom endpoint
's3://my-bucket?endpoint=http://localhost:9000'
```

The access key and the secret key are URL-decoded. URL-encode values that contain `+` or `@`.

### Host

| Form | Bucket | Region |
|---|---|---|
| `my-bucket.s3.ap-northeast-1.amazonaws.com` | `my-bucket` | `ap-northeast-1` |
| `my-bucket.s3.amazonaws.com` | `my-bucket` | Configuration of the SDK (environment variables, profile), or `us-east-1` if there is none |
| `my-bucket` | `my-bucket` | `region` in the query. If there is none, same as above |

### Query options

| Option | Description | Example |
|---|---|---|
| `public_url` | Base of the URLs that `publicUrl()` returns | `https://cdn.example.com` |
| `endpoint` | Custom endpoint | `http://localhost:9000` |
| `region` | Region (used only if the host is just the bucket name) | `ap-northeast-1` |

### $options of fromDsn()

`region` takes precedence over the DSN. The other keys are used if the DSN has no value.

| Key | Description |
|---|---|
| `s3_client` | The `S3Client` to use. If given, the settings for credentials, region and endpoint are not used |
| `region` | Region |
| `endpoint` | Custom endpoint |
| `access_key` / `secret_key` | Credentials (both are required) |
| `bucket` | Bucket name (if the DSN has no host) |
| `prefix` | Path prefix (if the DSN has no path) |
| `public_url` | Base of the URLs that `publicUrl()` returns |

## S3-compatible storages

Set `endpoint`. Also set `public_url`, because without it `publicUrl()` returns a URL of Amazon S3.

```php
// MinIO
$storage = Storage::fromDsn('s3://minioadmin:minioadmin@my-bucket?endpoint=http://localhost:9000&public_url=http://localhost:9000/my-bucket');

// Cloudflare R2
$storage = Storage::fromDsn('s3://my-bucket?endpoint=https://<account-id>.r2.cloudflarestorage.com&public_url=https://cdn.example.com');
```

The URLs of the requests have the following form.

| Condition | Form | Example |
|---|---|---|
| The endpoint is a host name | Virtual-hosted | `http://my-bucket.localhost:9000/` |
| The endpoint is an IP address, or the bucket name contains a dot | Path-style | `http://127.0.0.1:9000/my-bucket/` |

To use path-style URLs with a host name, pass a configured client.

```php
use AsyncAws\S3\S3Client;
use WPPack\Component\Storage\Adapter\Storage;

$storage = Storage::fromDsn('s3://my-bucket', [
    's3_client' => new S3Client([
        'endpoint' => 'http://localhost:9000',
        'pathStyleEndpoint' => true,
        'accessKeyId' => 'minioadmin',
        'accessKeySecret' => 'minioadmin',
    ]),
]);
```

## Metadata on write

`Content-Type` in the `$metadata` of `write()` and `writeStream()` becomes the Content-Type of the object. Other keys are stored as user-defined metadata (`x-amz-meta-*`).

## URLs

| Method | Returned URL |
|---|---|
| `publicUrl()` with `public_url` | `https://cdn.example.com/uploads/images/photo.jpg` |
| `publicUrl()` without `public_url` | `https://my-bucket.s3.amazonaws.com/uploads/images/photo.jpg` |
| `temporaryUrl()` | Presigned GET URL (`...?X-Amz-Signature=...`) |
| `temporaryUploadUrl()` | Presigned PUT URL (`...?X-Amz-Signature=...`) |

Only the `host` header is signed. Even if `Content-Type` and `Content-Length` are passed to `temporaryUploadUrl()`, S3 does not check the uploaded contents. To check them, use an upload form.

## Upload forms

`temporaryUploadForm()` creates a form with signed conditions (a POST policy). S3 rejects uploads that do not meet the conditions. Only `S3StorageAdapter` has this method.

```php
$form = $storage->temporaryUploadForm('2026/12/photo.jpg', new \DateTimeImmutable('+1 hour'), [
    'Content-Type' => 'image/jpeg',
    'content-length-range' => [1, 10 * 1024 * 1024],
]);

$form->url;    // https://my-bucket.s3.ap-northeast-1.amazonaws.com/
$form->fields; // ['key' => 'uploads/2026/12/photo.jpg', 'x-amz-algorithm' => ..., 'x-amz-credential' => ..., 'x-amz-date' => ...,
               //  'Content-Type' => 'image/jpeg', 'Policy' => ..., 'X-Amz-Signature' => ...]
```

The client sends all of `$form->fields`, and last the file itself in a field named `file`, to `$form->url` as a `multipart/form-data` POST.

| Condition | Response of S3 if it is not met |
|---|---|
| Key (exact match) | 403 `AccessDenied` |
| `Content-Type` (if given, exact match) | 403 `AccessDenied` |
| `content-length-range` (if given) | 400 `EntityTooLarge` / `EntityTooSmall` |
| Expiration | 403 `AccessDenied` (Policy expired) |

- The URL follows the configuration of the client (endpoint, path-style, region).
- With temporary credentials, such as an IAM role, the fields also include `x-amz-security-token`.
- A `StorageException` is thrown if there are no credentials, and an `InvalidArgumentException` if the range of `content-length-range` is invalid.

## Create the adapter directly

```php
use AsyncAws\S3\S3Client;
use WPPack\Component\Storage\Bridge\S3\S3StorageAdapter;

$storage = new S3StorageAdapter(
    s3Client: new S3Client(['region' => 'ap-northeast-1']),
    bucket: 'my-bucket',
    prefix: 'uploads',
    publicUrl: 'https://cdn.example.com',
);
```

| Parameter | Type | Default | Description |
|---|---|---|---|
| `$s3Client` | `S3Client` | — | S3 client of async-aws |
| `$bucket` | `string` | — | Bucket name |
| `$prefix` | `string` | `''` | Path prefix |
| `$publicUrl` | `?string` | `null` | Base of the URLs that `publicUrl()` returns |
| `$credentialProvider` | `?CredentialProvider` | `null` | Credentials that sign upload forms. With `null`, they are obtained in the standard way of async-aws |

## S3 API operations

| Method | S3 API |
|---|---|
| `write()` / `writeStream()` | `PutObject` |
| `read()` / `readStream()` | `GetObject` |
| `fileExists()` / `metadata()` | `HeadObject` |
| `delete()` | `DeleteObject` |
| `deleteMultiple()` | `DeleteObjects` (split into batches of 1,000) |
| `copy()` | `CopyObject` |
| `move()` | `CopyObject` + `DeleteObject` |
| `createDirectory()` | `PutObject` |
| `directoryExists()` | `ListObjectsV2` |
| `deleteDirectory()` | `ListObjectsV2` + `DeleteObjects` |
| `listContents()` | `ListObjectsV2` |
| `setVisibility()` | `PutObjectAcl` |
| `publicUrl()` / `temporaryUrl()` / `temporaryUploadUrl()` / `temporaryUploadForm()` | None (generated locally) |
