# Storage

English | [日本語](../../ja/components/storage/README.md)

Reads and writes files on Amazon S3, Google Cloud Storage, Azure Blob Storage and the local disk with the same API. A DSN selects where the files are stored, so the code does not depend on a storage service.

This package alone does not change where WordPress stores uploads. To replace `wp-content/uploads/` with an object storage, use the [Storage integration of Media](../media/storage.md). For files that are only local, such as configuration files and logs, use [Filesystem](../filesystem/README.md), which is based on `WP_Filesystem`.

## Where to start

| Goal | Page |
|---|---|
| Read and write files, generate URLs, list files, handle errors | [Working with files](usage.md) |
| Connect to Amazon S3, MinIO or Cloudflare R2 | [Amazon S3](s3-storage.md) |
| Connect to Azure Blob Storage | [Azure Blob Storage](azure-storage.md) |
| Connect to Google Cloud Storage | [Google Cloud Storage](gcs-storage.md) |
| Use PHP functions, as in `file_get_contents('s3://...')` | [Stream wrapper](stream-wrapper.md) |
| Write a custom adapter, look up methods and exceptions | [Reference](reference.md) |

## Installation

```bash
composer require wppack/storage
```

For an object storage, also install its package.

```bash
composer require wppack/s3-storage      # Amazon S3
composer require wppack/azure-storage   # Azure Blob Storage
composer require wppack/gcs-storage     # Google Cloud Storage
```

## Basic usage

Get an adapter with `Storage::fromDsn()`, then read and write files.

```php
use WPPack\Component\Storage\Adapter\Storage;

$storage = Storage::fromDsn('s3://my-bucket.s3.ap-northeast-1.amazonaws.com/uploads');

$storage->write('documents/report.pdf', $pdfContents, [
    'Content-Type' => 'application/pdf',
]);

$contents = $storage->read('documents/report.pdf');
$url = $storage->publicUrl('documents/report.pdf');
```

Paths are relative to the prefix in the DSN, which is `uploads` in this example.

## Selecting the storage (DSN)

| Storage | DSN | Package |
|---|---|---|
| Local file system | `local:///path/to/storage` | `wppack/storage` |
| Amazon S3 | `s3://{bucket}.s3.{region}.amazonaws.com/{prefix}` | [`wppack/s3-storage`](s3-storage.md) |
| Azure Blob Storage | `azure://{account}:{account_key}@{account}.blob.core.windows.net/{container}/{prefix}` | [`wppack/azure-storage`](azure-storage.md) |
| Google Cloud Storage | `gcs://{bucket}.storage.googleapis.com/{prefix}` | [`wppack/gcs-storage`](gcs-storage.md) |

```php
'local:///var/www/html/wp-content/uploads?public_url=https://example.com/wp-content/uploads'
's3://my-bucket.s3.ap-northeast-1.amazonaws.com/uploads'
'azure://myaccount:ACCOUNT_KEY@myaccount.blob.core.windows.net/mycontainer/uploads'
'gcs://my-bucket.storage.googleapis.com/uploads'
```

- The user, the password and the query values are URL-decoded. URL-encode values that contain characters such as `+`, `@` and `&`.
- `public_url` is the base of the URLs that `publicUrl()` returns. If it is omitted with `local://`, `publicUrl()` returns the file system path.
- Pass settings that are not in the DSN, and client instances, in the second argument of `fromDsn()`, `$options`. The keys are listed on the page of each service.
- If the format of the DSN is invalid, the `InvalidDsnException` of the [DSN component](../dsn.md) is thrown.

## Testing

`InMemoryStorageAdapter` is an adapter for tests that keeps the files in memory. No external service is needed.

```php
use WPPack\Component\Storage\Test\InMemoryStorageAdapter;

$storage = new InMemoryStorageAdapter();

$storage->write('test.txt', 'hello world');
assert($storage->read('test.txt') === 'hello world');

$storage->delete('test.txt');
assert($storage->fileExists('test.txt') === false);
```

It does not support `temporaryUrl()` and `temporaryUploadUrl()` (`UnsupportedOperationException`). `getVisibility()` returns the value set with `setVisibility()`.
