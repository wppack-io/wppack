# GCS Storage

[![codecov](https://img.shields.io/codecov/c/github/wppack-io/wppack?component=gcs_storage)](https://codecov.io/github/wppack-io/wppack)

Google Cloud Storage adapter for [WPPack Storage](../../README.md).

## Installation

```bash
composer require wppack/gcs-storage
```

## Usage

### Via DSN

```php
use WPPack\Component\Storage\Adapter\Storage;

// Using default credentials (Application Default Credentials)
$adapter = Storage::fromDsn('gcs://my-bucket.storage.googleapis.com/uploads');

// With project ID
$adapter = Storage::fromDsn('gcs://my-bucket?project=my-project-id');

// With public URL (CDN)
$adapter = Storage::fromDsn('gcs://my-bucket.storage.googleapis.com/uploads?public_url=https://cdn.example.com');

// With service account key file
$adapter = Storage::fromDsn('gcs://my-bucket?key_file=/path/to/service-account.json');
```

### Direct Instantiation

```php
use Google\Cloud\Storage\StorageClient;
use WPPack\Component\Storage\Bridge\Gcs\GcsStorageAdapter;

$storageClient = new StorageClient(['projectId' => 'my-project-id']);
$bucket = $storageClient->bucket('my-bucket');

$adapter = new GcsStorageAdapter(
    bucket: $bucket,
    prefix: 'uploads',
    publicUrl: 'https://cdn.example.com',
);
```

### Temporary URLs (Signed URL V4)

Requires credentials that can sign, such as a service account key:

```php
$url = $adapter->temporaryUrl('private/document.pdf', new \DateTimeImmutable('+1 hour'));
```

### Temporary Upload URLs (Signed PUT URL V4)

```php
$url = $adapter->temporaryUploadUrl('uploads/photo.jpg', new \DateTimeImmutable('+1 hour'), [
    'Content-Type' => 'image/jpeg',
]);
```

With `Content-Type`, the client must send the same content type. The size is not checked.

## DSN Format

```
gcs://{bucket}.storage.googleapis.com/{prefix}
```

| Part | Meaning | Example |
|------|---------|---------|
| Host | `{bucket}.storage.googleapis.com` | `my-bucket.storage.googleapis.com` |
| Path | Key prefix | `/uploads` |
| Query | Extra options | `?project=my-project-id` |

### Query Options

| Option | Description | Example |
|--------|-------------|---------|
| `public_url` | Public base URL for `publicUrl()` | `https://cdn.example.com` |
| `project` | GCP project ID | `my-project-id` |
| `key_file` | Service account JSON key file path | `/path/to/key.json` |

### Alternative Host Formats

```php
// Plain bucket name
'gcs://my-bucket'

// With project ID
'gcs://my-bucket?project=my-project-id'
```

## Documentation

See [docs/components/storage/gcs-storage.md](../../../../../docs/components/storage/gcs-storage.md) for full documentation.
