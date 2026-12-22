# GCS Storage

English | [日本語](../../ja/components/storage/gcs-storage.md)

**Package:** `wppack/gcs-storage`
**Namespace:** `WPPack\Component\Storage\Bridge\Gcs\`
**Category:** Data

The Google Cloud Storage adapter of the [Storage component](./README.md). It uses `google/cloud-storage` to access GCS.

## Installation

```bash
composer require wppack/gcs-storage
```

## DSN format

A GCS URL works as the DSN:

```
gcs://{bucket}.storage.googleapis.com/{prefix}
```

```php
// Default credentials (Application Default Credentials)
'gcs://my-bucket.storage.googleapis.com/uploads'

// With a project ID
'gcs://my-bucket?project=my-project-id'

// With a public URL
'gcs://my-bucket.storage.googleapis.com/uploads?public_url=https://cdn.example.com'

// Service account key file
'gcs://my-bucket?key_file=/path/to/service-account.json'
```

### Host formats

| Format | Example | Description |
|------|------|------|
| Standard host | `my-bucket.storage.googleapis.com` | The bucket name is extracted |
| Plain host | `my-bucket` | Host = bucket name |

### Query options

| Option | Description | Example |
|-----------|------|------|
| `public_url` | Public base URL (used by `publicUrl()`) | `https://cdn.example.com` |
| `project` | GCP project ID | `my-project-id` |
| `key_file` | Path to a service account JSON key file | `/path/to/key.json` |

### `$options`

The second argument of `Storage::fromDsn()` takes the following keys. `public_url`, `project`, `key_file`, and `prefix` are used when the DSN has no value.

| Key | Description |
|------|------|
| `bucket` | The `Bucket` instance to use. When the DSN has no host, the bucket name as a string |
| `storage_client` | The `StorageClient` instance to use |
| `public_url` / `project` / `key_file` | Same as the query options |
| `prefix` | Path prefix (when the DSN has no path) |

## Usage

### With a DSN

```php
use WPPack\Component\Storage\Adapter\Storage;

$adapter = Storage::fromDsn('gcs://my-bucket.storage.googleapis.com/uploads');

$adapter->write('images/photo.jpg', $contents, ['Content-Type' => 'image/jpeg']);
$url = $adapter->publicUrl('images/photo.jpg');
```

### Direct instantiation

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

## Constructor parameters

| Parameter | Type | Description |
|-----------|------|------|
| `$bucket` | `Bucket` | GCS Bucket object |
| `$prefix` | `string` | Path prefix (default: `''`) |
| `$publicUrl` | `?string` | Public base URL (default: `null`) |

## Metadata on write

`Content-Type` in `$metadata` of `write()` / `writeStream()` becomes the Content-Type of the object. Other keys are saved as custom metadata of the object.

## Generating URLs

### Public URL

```php
// With a public URL
$adapter = new GcsStorageAdapter($bucket, 'uploads', 'https://cdn.example.com');
$adapter->publicUrl('images/photo.jpg');
// => 'https://cdn.example.com/uploads/images/photo.jpg'

// Without a public URL (direct GCS URL)
$adapter = new GcsStorageAdapter($bucket, 'uploads');
$adapter->publicUrl('images/photo.jpg');
// => 'https://storage.googleapis.com/my-bucket/uploads/images/photo.jpg'
```

### Signed temporary URL (V4)

Generates a GCS V4 signed URL. Use it for temporary access to private objects.

```php
$url = $adapter->temporaryUrl('private/document.pdf', new \DateTimeImmutable('+1 hour'));
// => 'https://storage.googleapis.com/my-bucket/uploads/private/document.pdf?...&X-Goog-Signature=...'
```

### Signed temporary upload URL (V4 PUT)

Generates a GCS V4 signed PUT URL. Use it when the client uploads a file directly to GCS without going through the server.

```php
$url = $adapter->temporaryUploadUrl('uploads/photo.jpg', new \DateTimeImmutable('+1 hour'), [
    'Content-Type' => 'image/jpeg',
    'Content-Length' => 1024000,
]);
// => 'https://storage.googleapis.com/my-bucket/uploads/uploads/photo.jpg?...&X-Goog-Signature=...'
```

When `$options` has `Content-Type`, the signature covers the `content-type` header, and the client must send the same Content-Type. `Content-Length` is not used.

Signing a URL needs credentials that can sign, such as a service account key.

## Visibility

`setVisibility()` applies a predefined ACL. `Visibility::PUBLIC` is `publicRead`, and `Visibility::PRIVATE` is `private`.

## Path prefix

When you specify `prefix`, every operation uses the path with the prefix added. The path of the DSN becomes the prefix.

```php
// /uploads becomes the prefix
$adapter = Storage::fromDsn('gcs://my-bucket.storage.googleapis.com/uploads');

$adapter->write('2024/01/photo.jpg', $contents);
// Actual GCS object name: 'uploads/2024/01/photo.jpg'

$adapter->read('2024/01/photo.jpg');
// Actual GCS object name: 'uploads/2024/01/photo.jpg'

$adapter->listContents('2024/01/');
// Actual prefix: 'uploads/2024/01/'
// The prefix is removed from the returned paths
```

## GCS API mapping

| StorageAdapterInterface | GCS API |
|------------------------|---------|
| `write()` / `writeStream()` | `Bucket::upload()` |
| `read()` | `StorageObject::downloadAsString()` |
| `readStream()` | `StorageObject::downloadAsStream()` |
| `delete()` | `StorageObject::delete()` |
| `deleteMultiple()` | Deletes in a loop (`delete()` × N) |
| `fileExists()` | `StorageObject::exists()` |
| `directoryExists()` | `Bucket::objects()` (checks that the prefix exists) |
| `createDirectory()` | `Bucket::upload()` (empty marker) |
| `deleteDirectory()` | `Bucket::objects()` + deletes in a loop |
| `copy()` | `StorageObject::copy()` |
| `move()` | `StorageObject::copy()` + `StorageObject::delete()` |
| `metadata()` | `StorageObject::info()` |
| `publicUrl()` | Builds the URL (no API call) |
| `temporaryUrl()` | `StorageObject::signedUrl()` (V4, GET) |
| `temporaryUploadUrl()` | `StorageObject::signedUrl()` (V4, PUT) |
| `setVisibility()` | `StorageObject::update()` (`predefinedAcl`) |
| `listContents()` | `Bucket::objects()` |

A `listContents()` that is not recursive returns only the objects directly under the path. It does not return subdirectories.

## Internal method mapping

| Internal method | Description |
|-------------|------|
| `prefixPath(string $path)` | Adds the prefix to a path |
| `stripPath(string $path)` | Removes the prefix from a path |

## Exception handling

The `execute()` wrapper of `AbstractStorageAdapter` converts GCS-specific errors to `StorageException`. When the object does not exist, `read()` / `readStream()` / `metadata()` throw `ObjectNotFoundException`. `delete()` on an object that does not exist throws `StorageException`.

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
- `google/cloud-storage` — Google Cloud Storage SDK
