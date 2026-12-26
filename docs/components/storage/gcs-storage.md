# Google Cloud Storage

English | [日本語](../../ja/components/storage/gcs-storage.md)

How to connect to Google Cloud Storage (GCS). For reading and writing files, see [Working with files](usage.md).

## Installation

```bash
composer require wppack/gcs-storage
```

It uses `google/cloud-storage` to access GCS.

## Connect

```php
use WPPack\Component\Storage\Adapter\Storage;

$storage = Storage::fromDsn('gcs://my-bucket.storage.googleapis.com/uploads');

$storage->write('images/photo.jpg', $contents, ['Content-Type' => 'image/jpeg']);
```

Without a key file, the Application Default Credentials are used.

## DSN format

```text
gcs://{bucket}.storage.googleapis.com/{prefix}?{options}
```

```php
// Application Default Credentials
'gcs://my-bucket.storage.googleapis.com/uploads'

// Project ID
'gcs://my-bucket?project=my-project-id'

// Key file of a service account
'gcs://my-bucket?key_file=/path/to/service-account.json'

// URL of a CDN
'gcs://my-bucket.storage.googleapis.com/uploads?public_url=https://cdn.example.com'
```

Give the bucket name as `my-bucket.storage.googleapis.com` or `my-bucket`.

### Query options

| Option | Description | Example |
|---|---|---|
| `public_url` | Base of the URLs that `publicUrl()` returns | `https://cdn.example.com` |
| `project` | Google Cloud project ID | `my-project-id` |
| `key_file` | Path of the JSON key file of a service account | `/path/to/key.json` |

### $options of fromDsn()

`public_url`, `project`, `key_file` and `prefix` are used if the DSN has no value.

| Key | Description |
|---|---|
| `bucket` | The `Bucket` to use. If the DSN has no host, the bucket name as a string |
| `storage_client` | The `StorageClient` to use |
| `public_url` / `project` / `key_file` | Same as the query options |
| `prefix` | Path prefix (if the DSN has no path) |

## Metadata on write

`Content-Type` in the `$metadata` of `write()` and `writeStream()` becomes the Content-Type of the object. Other keys are stored as custom metadata.

## URLs

| Method | Returned URL |
|---|---|
| `publicUrl()` with `public_url` | `https://cdn.example.com/uploads/images/photo.jpg` |
| `publicUrl()` without `public_url` | `https://storage.googleapis.com/my-bucket/uploads/images/photo.jpg` |
| `temporaryUrl()` | V4 signed GET URL (`...&X-Goog-Signature=...`) |
| `temporaryUploadUrl()` | V4 signed PUT URL (`...&X-Goog-Signature=...`) |

- Generating signed URLs requires credentials that can sign, such as the key of a service account.
- If `Content-Type` is passed to `temporaryUploadUrl()`, it is signed, and the client must send the same Content-Type. `Content-Length` is not used.

## Create the adapter directly

```php
use Google\Cloud\Storage\StorageClient;
use WPPack\Component\Storage\Bridge\Gcs\GcsStorageAdapter;

$storageClient = new StorageClient(['projectId' => 'my-project-id']);

$storage = new GcsStorageAdapter(
    bucket: $storageClient->bucket('my-bucket'),
    prefix: 'uploads',
    publicUrl: 'https://cdn.example.com',
);
```

| Parameter | Type | Default | Description |
|---|---|---|---|
| `$bucket` | `Bucket` | — | Bucket of GCS |
| `$prefix` | `string` | `''` | Path prefix |
| `$publicUrl` | `?string` | `null` | Base of the URLs that `publicUrl()` returns |

## SDK methods

| Method | Method of the Google Cloud SDK |
|---|---|
| `write()` / `writeStream()` / `createDirectory()` | `Bucket::upload()` |
| `read()` | `StorageObject::downloadAsString()` |
| `readStream()` | `StorageObject::downloadAsStream()` |
| `fileExists()` | `StorageObject::exists()` |
| `metadata()` | `StorageObject::info()` |
| `delete()` | `StorageObject::delete()` |
| `deleteMultiple()` | `StorageObject::delete()` (one at a time) |
| `copy()` | `StorageObject::copy()` |
| `move()` | `StorageObject::copy()` + `StorageObject::delete()` |
| `directoryExists()` / `listContents()` | `Bucket::objects()` |
| `deleteDirectory()` | `Bucket::objects()` + `StorageObject::delete()` (one at a time) |
| `temporaryUrl()` / `temporaryUploadUrl()` | `StorageObject::signedUrl()` |
| `setVisibility()` | `StorageObject::update()` |
| `publicUrl()` | None (generated locally) |
