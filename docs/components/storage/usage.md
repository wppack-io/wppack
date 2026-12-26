# Working with files

English | [日本語](../../ja/components/storage/usage.md)

The operations that all adapters share. `$storage` below is an adapter returned by `Storage::fromDsn()`.

## Read and write

```php
$storage->write('documents/report.pdf', $pdfContents, [
    'Content-Type' => 'application/pdf',
]);

$contents = $storage->read('documents/report.pdf');
```

The third argument is the metadata. How keys other than `Content-Type` are handled differs between [S3](s3-storage.md#metadata-on-write), [Azure](azure-storage.md#metadata-on-write) and [GCS](gcs-storage.md#metadata-on-write).

### Large files

With streams, the whole file is not held in memory as a string.

```php
$stream = fopen('/path/to/large-video.mp4', 'r');
$storage->writeStream('videos/large-video.mp4', $stream, [
    'Content-Type' => 'video/mp4',
]);

$stream = $storage->readStream('videos/large-video.mp4');
```

## Existence and metadata

```php
if ($storage->fileExists('images/photo.jpg')) {
    $metadata = $storage->metadata('images/photo.jpg');

    echo $metadata->size;                                // Bytes
    echo $metadata->mimeType;                            // image/jpeg
    echo $metadata->lastModified?->format(\DATE_ATOM);   // DateTimeImmutable
}
```

The properties of `ObjectMetadata` are `path`, `size`, `lastModified`, `mimeType` and `isDirectory`. `size`, `lastModified` and `mimeType` can be `null`.

## Generate URLs

```php
// Public URL
$url = $storage->publicUrl('images/photo.jpg');

// URL with an expiration (to view a private file)
$url = $storage->temporaryUrl('private/document.pdf', new \DateTimeImmutable('+1 hour'));

// Upload URL with an expiration (to upload directly, for example from a browser)
$url = $storage->temporaryUploadUrl('images/photo.jpg', new \DateTimeImmutable('+1 hour'), [
    'Content-Type' => 'image/jpeg',
    'Content-Length' => 1024000,
]);
```

Which of the `$options` of `temporaryUploadUrl()` are checked on upload depends on the service.

| Adapter | Checked values |
|---|---|
| S3 | None. To check them, use an [upload form](s3-storage.md#upload-forms) |
| Azure | None |
| GCS | `Content-Type` |
| Local | Neither `temporaryUrl()` nor `temporaryUploadUrl()` is supported (`UnsupportedOperationException`) |

## Change the visibility

```php
use WPPack\Component\Storage\Visibility;

$storage->setVisibility('images/photo.jpg', Visibility::PRIVATE);
$storage->setVisibility('images/photo.jpg', Visibility::PUBLIC);
```

| Adapter | Behavior |
|---|---|
| S3 | Changes the ACL of the object to `public-read` or `private` |
| GCS | Applies the predefined ACL `publicRead` or `private` |
| Azure | Not supported (`UnsupportedOperationException`) |
| Local | Does nothing |

## Copy, move and delete

```php
$storage->copy('source.txt', 'backup/source.txt');
$storage->move('temp/upload.jpg', 'images/photo.jpg');
$storage->delete('images/old.jpg');
$storage->deleteMultiple(['old-1.txt', 'old-2.txt', 'old-3.txt']);
```

If the file passed to `delete()` does not exist, nothing happens on S3 and the local disk. On Azure and GCS, a `StorageException` is thrown.

## Directories

```php
$storage->createDirectory('uploads/2024/02');

if ($storage->directoryExists('uploads/2024/01')) {
    // ...
}

$storage->deleteDirectory('uploads/old');
```

Object storages have no real directories. On S3, Azure and GCS, the methods work as follows.

| Method | Behavior |
|---|---|
| `createDirectory()` | Creates an empty object whose name ends with `/` |
| `directoryExists()` | Checks whether an object matches the prefix |
| `deleteDirectory()` | Deletes all objects that match the prefix |

## List files

```php
// Only the first level
foreach ($storage->listContents('uploads/2024/') as $object) {
    if ($object->isDirectory) {
        continue;           // uploads/2024/01/
    }

    echo $object->path;     // uploads/2024/photo.jpg
    echo $object->size;     // 1234567
}

// Include subdirectories
foreach ($storage->listContents('uploads/2024/', deep: true) as $object) {
    echo $object->path;     // uploads/2024/01/photo.jpg
}
```

- End the path with `/`. S3, Azure and GCS search for the path as a prefix, so `uploads/2024` also matches `uploads/2024-old/`.
- In a first-level listing, subdirectories are returned as items whose `isDirectory` is `true`. On GCS, subdirectories are not returned.
- The list is fetched while the `foreach` runs. On S3, Azure and GCS, errors during the fetch are thrown as exceptions of the SDK, not as `StorageException`.

## Path prefix

The path in the DSN is a prefix that applies to every operation. On Azure, the first segment is the container and the rest is the prefix. Paths returned by a listing do not include the prefix.

```php
$storage = Storage::fromDsn('s3://my-bucket.s3.ap-northeast-1.amazonaws.com/uploads');

$storage->write('2024/01/photo.jpg', $contents);   // S3 key: uploads/2024/01/photo.jpg
$storage->listContents('2024/01/');                // Searched prefix: uploads/2024/01/
```

## Handle errors

```php
use WPPack\Component\Storage\Exception\ObjectNotFoundException;
use WPPack\Component\Storage\Exception\StorageException;

try {
    $contents = $storage->read('documents/report.pdf');
} catch (ObjectNotFoundException $e) {
    // The file does not exist
} catch (StorageException $e) {
    // Connection error, authentication error, and so on
    $original = $e->getPrevious(); // Exception of the SDK
}
```

`ObjectNotFoundException` is thrown by `read()`, `readStream()` and `metadata()` if the file does not exist. It is a subclass of `StorageException`, so catch it first. For all exceptions, see the [reference](reference.md#exceptions).

With `read()`, `write()` and the like on the local disk, a path that contains `..` throws a `StorageException`.
