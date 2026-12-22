# Storage component

English | [日本語](../../ja/components/storage/README.md)

**Package:** `wppack/storage`
**Namespace:** `WPPack\Component\Storage\`
**Category:** Data

An abstraction layer that replaces the WordPress upload storage (`wp-content/uploads/`) with object storage such as S3, GCS, or Azure Blob. It uses the same Adapter / Bridge pattern as Cache and Mailer, and the core package does not depend on any storage provider.

## Differences from the Filesystem component

| | Storage | Filesystem |
|---|---------|------------|
| **Target** | Object storage (S3, GCS, Azure Blob, etc.) | Local file system |
| **Concept** | General-purpose storage abstraction | Directory hierarchy and permissions |
| **API** | `write` / `read` / `delete` / `publicUrl` / `temporaryUrl` / `temporaryUploadUrl` / `setVisibility` | `get_contents` / `put_contents` / `mkdir` / `chmod` |
| **WordPress API** | None (its own abstraction) | Wrapper around `WP_Filesystem_Base` |
| **Use cases** | Media files, uploads, asset delivery | Local configuration files, templates, logs |

**Which one to use:**
- To keep media files in S3 or similar → **Storage**
- To read and write local files → **Filesystem**

## Installation

```bash
composer require wppack/storage
```

Bridge packages, one per backend:

```bash
composer require wppack/s3-storage      # Amazon S3
composer require wppack/azure-storage   # Azure Blob Storage
composer require wppack/gcs-storage     # Google Cloud Storage
```

## Basic concepts

### Before (using S3 directly)

```php
// Traditional: uses async-aws/s3 directly and depends strongly on the provider
$s3Client = new S3Client(['region' => 'ap-northeast-1']);
$s3Client->putObject(new PutObjectRequest([
    'Bucket' => 'my-bucket',
    'Key' => 'uploads/2024/01/photo.jpg',
    'Body' => $contents,
    'ContentType' => 'image/jpeg',
]));
```

### After (WPPack Storage)

```php
use WPPack\Component\Storage\Adapter\Storage;

// The DSN uses the real S3 URL format as is
$adapter = Storage::fromDsn('s3://my-bucket.s3.ap-northeast-1.amazonaws.com/uploads');

// Provider-independent API
$adapter->write('2024/01/photo.jpg', $contents, ['Content-Type' => 'image/jpeg']);
```

## StorageAdapterInterface

The contract for storage operations. Every adapter (S3, GCS, Azure, etc.) implements this interface.

```php
interface StorageAdapterInterface
{
    public function getName(): string;

    // Write
    public function write(string $path, string $contents, array $metadata = []): void;
    public function writeStream(string $path, mixed $resource, array $metadata = []): void;

    // Read
    public function read(string $path): string;           // ObjectNotFoundException
    public function readStream(string $path): mixed;      // ObjectNotFoundException

    // Delete
    public function delete(string $path): void;
    public function deleteMultiple(array $paths): void;

    // File existence
    public function fileExists(string $path): bool;

    // Directories
    public function directoryExists(string $path): bool;
    public function createDirectory(string $path): void;
    public function deleteDirectory(string $path): void;

    // Copy / move
    public function copy(string $source, string $destination): void;
    public function move(string $source, string $destination): void;

    // Metadata
    public function metadata(string $path): ObjectMetadata;  // ObjectNotFoundException

    // URL
    public function publicUrl(string $path): string;
    public function temporaryUrl(string $path, \DateTimeInterface $expiration): string;  // UnsupportedOperationException
    public function temporaryUploadUrl(string $path, \DateTimeInterface $expiration, array $options = []): string;  // UnsupportedOperationException

    // Visibility
    public function setVisibility(string $path, Visibility $visibility): void;  // UnsupportedOperationException

    // Listing
    /** @return iterable<ObjectMetadata> */
    public function listContents(string $path = '', bool $deep = false): iterable;
}
```

## Basic operations

### Saving and reading files

```php
use WPPack\Component\Storage\Adapter\Storage;

$adapter = Storage::fromDsn('s3://my-bucket.s3.ap-northeast-1.amazonaws.com');

// Save contents directly
$adapter->write('documents/report.pdf', $pdfContents, [
    'Content-Type' => 'application/pdf',
]);

// Read contents
$contents = $adapter->read('documents/report.pdf');
```

### Streams (large files)

```php
// Save from a stream (memory efficient)
$stream = fopen('/path/to/large-video.mp4', 'r');
$adapter->writeStream('videos/large-video.mp4', $stream, [
    'Content-Type' => 'video/mp4',
]);

// Read as a stream
$stream = $adapter->readStream('videos/large-video.mp4');
// For example, pass $stream directly to a response
```

### Existence and metadata

```php
if ($adapter->fileExists('images/photo.jpg')) {
    $metadata = $adapter->metadata('images/photo.jpg');
    echo $metadata->size;         // Number of bytes
    echo $metadata->mimeType;     // 'image/jpeg'
    echo $metadata->lastModified?->format(\DATE_ATOM); // DateTimeImmutable
}
```

`ObjectMetadata` has the properties `path`, `size`, `lastModified`, `mimeType`, and `isDirectory`. `size`, `lastModified`, and `mimeType` can be `null`.

### Generating URLs

```php
// Public URL (the CDN URL is returned when one is configured)
$publicUrl = $adapter->publicUrl('images/photo.jpg');

// Signed temporary URL (with an expiration)
$signedUrl = $adapter->temporaryUrl('private/document.pdf', new \DateTimeImmutable('+1 hour'));

// Signed temporary upload URL (for direct uploads from the client)
$uploadUrl = $adapter->temporaryUploadUrl('uploads/photo.jpg', new \DateTimeImmutable('+1 hour'), [
    'Content-Type' => 'image/jpeg',
    'Content-Length' => 1024000,
]);
```

How `$options` of `temporaryUploadUrl()` is handled depends on the adapter. See the page of each bridge for which values are really checked.

### Visibility

```php
use WPPack\Component\Storage\Visibility;

$adapter->setVisibility('images/photo.jpg', Visibility::PRIVATE);
$adapter->setVisibility('images/photo.jpg', Visibility::PUBLIC);
```

| Adapter | Behavior |
|---------|------|
| S3 | Changes the ACL of the object to `public-read` / `private` |
| GCS | Applies the predefined ACL `publicRead` / `private` |
| Azure | Not supported (`UnsupportedOperationException`) |
| Local | Does nothing |

### Copy, move, and delete

```php
$adapter->copy('source.txt', 'backup/source.txt');
$adapter->move('temp/upload.jpg', 'images/photo.jpg');
$adapter->delete('temp/upload.jpg');
$adapter->deleteMultiple(['old-1.txt', 'old-2.txt', 'old-3.txt']);
```

When you `delete()` an object that does not exist, S3 and the local adapter do nothing. Azure and GCS throw a `StorageException`.

### Directories

```php
// Check that a directory exists
if ($adapter->directoryExists('uploads/2024/01')) {
    // The directory exists
}

// Create a directory
$adapter->createDirectory('uploads/2024/02');

// Delete a directory
$adapter->deleteDirectory('uploads/old');
```

> [!NOTE]
> What directory operations really do depends on the adapter. In object storage (S3, GCS, etc.) directories are virtual: `createDirectory()` creates an empty prefix marker, and `deleteDirectory()` deletes every object under the prefix. `directoryExists()` checks whether an object exists under the given prefix. The local file system adapter works on real directories.

### Listing

```php
// Only the objects directly under the path (not recursive)
foreach ($adapter->listContents('uploads/2024/') as $object) {
    if ($object->isDirectory) {
        continue;           // Example: 'uploads/2024/01/'
    }

    echo $object->path;     // 'uploads/2024/photo.jpg'
    echo $object->size;     // 1234567
}

// List every object recursively
foreach ($adapter->listContents('uploads/2024/', deep: true) as $object) {
    echo $object->path;     // 'uploads/2024/01/photo.jpg'
}
```

End the path with `/` when you name a directory. The S3, Azure, and GCS adapters search with the path as a plain prefix, so `uploads/2024` also matches `uploads/2024-old/`.

A listing that is not recursive returns subdirectories as entries whose `isDirectory` is `true`. The GCS adapter, however, does not return subdirectories.

> [!NOTE]
> Listings are evaluated lazily. With S3, Azure, and GCS, an error that occurs during the `foreach` is not converted to a `StorageException`: the exception of the provider's SDK is thrown as is.

## Adapter architecture

The component uses the same **Adapter / Bridge pattern** as the Cache and Mailer components.

### Overview

```
wppack/storage (core)
├── Adapter/
│   ├── StorageAdapterInterface      ← Storage contract
│   ├── AbstractStorageAdapter       ← Template method base class
│   ├── StorageAdapterFactoryInterface ← Factory contract
│   ├── StorageAdapterDefinition     ← Definition of an adapter's settings
│   ├── StorageAdapterField          ← Definition of one setting
│   ├── LocalStorageAdapter           ← Local file system adapter
│   ├── LocalStorageAdapterFactory   ← Local factory
│   └── Storage                      ← Factory registry (DSN → adapter)
├── ObjectMetadata                   ← Metadata VO
├── Visibility                       ← Visibility enum
├── Exception/
├── StreamWrapper/
│   ├── StorageStreamWrapper         ← PHP stream wrapper
│   └── StatCache                    ← stat cache
└── Test/
    └── InMemoryStorageAdapter       ← Adapter for tests

wppack/s3-storage (Bridge)
├── S3StorageAdapter                 ← AbstractStorageAdapter implementation
├── S3PresignedPost                  ← Signed upload form
└── S3StorageAdapterFactory          ← StorageAdapterFactoryInterface implementation

wppack/azure-storage (Bridge)
├── AzureStorageAdapter              ← AbstractStorageAdapter implementation
├── AzureBlobClientInterface         ← Azure Blob client contract
├── AzureBlobClient                  ← Client that uses the Azure SDK
└── AzureStorageAdapterFactory       ← StorageAdapterFactoryInterface implementation

wppack/gcs-storage (Bridge)
├── GcsStorageAdapter                ← AbstractStorageAdapter implementation
└── GcsStorageAdapterFactory         ← StorageAdapterFactoryInterface implementation
```

### AbstractStorageAdapter

A base class that uses the template method pattern. Its `execute()` wrapper converts every exception other than `StorageException` and `UnsupportedOperationException` to a `StorageException`. The original exception is available from `getPrevious()`.

```php
abstract class AbstractStorageAdapter implements StorageAdapterInterface
{
    // Subclasses implement these
    abstract protected function doWrite(string $path, string $contents, array $metadata = []): void;
    abstract protected function doWriteStream(string $path, mixed $resource, array $metadata = []): void;
    abstract protected function doRead(string $path): string;
    abstract protected function doReadStream(string $path): mixed;
    abstract protected function doDelete(string $path): void;
    abstract protected function doFileExists(string $path): bool;
    abstract protected function doDirectoryExists(string $path): bool;
    abstract protected function doCreateDirectory(string $path): void;
    abstract protected function doDeleteDirectory(string $path): void;
    abstract protected function doCopy(string $source, string $destination): void;
    abstract protected function doMetadata(string $path): ObjectMetadata;
    abstract protected function doPublicUrl(string $path): string;
    abstract protected function doListContents(string $path, bool $deep): iterable;

    // These have a default implementation (can be overridden)
    protected function doDeleteMultiple(array $paths): void { /* doDelete for each path */ }
    protected function doMove(string $source, string $destination): void { /* copy + delete */ }
    protected function doTemporaryUrl(...): string { throw UnsupportedOperationException; }
    protected function doTemporaryUploadUrl(...): string { throw UnsupportedOperationException; }
    protected function doSetVisibility(...): void { throw UnsupportedOperationException; }
}
```

### DSN format

The URL format of each provider works as the DSN:

```
local:///path/to/storage
s3://{bucket}.s3.{region}.amazonaws.com/{prefix}
azure://{account}:{account_key}@{account}.blob.core.windows.net/{container}/{prefix}
gcs://{bucket}.storage.googleapis.com/{prefix}
```

```php
// Local file system
'local:///var/www/html/wp-content/uploads'

// Amazon S3
's3://my-bucket.s3.ap-northeast-1.amazonaws.com/uploads'

// Azure Blob Storage
'azure://myaccount:ACCOUNT_KEY@myaccount.blob.core.windows.net/mycontainer/uploads'

// Google Cloud Storage
'gcs://my-bucket.storage.googleapis.com/uploads'
```

DSNs are parsed by the `Dsn` class of the [DSN component](../dsn.md). User names, passwords, and query values are URL-decoded, so URL-encode values that contain characters such as `+`, `@`, or `&`.

`local://` takes a public base URL in the query option `public_url`. Without it, `publicUrl()` returns the path in the file system. A path that contains `..` causes a `StorageException`.

### Storage (registry)

```php
use WPPack\Component\Storage\Adapter\LocalStorageAdapterFactory;
use WPPack\Component\Storage\Adapter\Storage;
use WPPack\Component\Storage\Bridge\S3\S3StorageAdapterFactory;

// 1. Static method (factories are detected from FACTORY_CLASSES)
$adapter = Storage::fromDsn('local:///var/www/uploads');
$adapter = Storage::fromDsn('s3://my-bucket.s3.ap-northeast-1.amazonaws.com/uploads');

// 2. Constructor injection (lets you add custom factories)
$storage = new Storage([
    new LocalStorageAdapterFactory(),
    new S3StorageAdapterFactory(),
    new MyCustomStorageAdapterFactory(),
]);
$adapter = $storage->fromString('custom://...');
```

The second argument `$options` of `fromDsn()` / `fromString()` takes settings that are not in the DSN, and client instances. See the page of each bridge for the keys you can use.

### Custom factories

Implement `StorageAdapterFactoryInterface`.

```php
use WPPack\Component\Dsn\Dsn;

interface StorageAdapterFactoryInterface
{
    /** @return list<StorageAdapterDefinition> */
    public static function definitions(): array;
    public function create(Dsn $dsn, array $options = []): StorageAdapterInterface;
    public function supports(Dsn $dsn): bool;
}
```

`definitions()` returns the settings of the adapter, for use in places such as a settings page. A `StorageAdapterDefinition` holds a scheme, a label, and a list of `StorageAdapterField`. Its `buildDsn()` builds a DSN from the field values, and `parseDsn()` reads the values back from a DSN.

## Testing

### InMemoryStorageAdapter

An in-memory implementation for tests. It implements `StorageAdapterInterface` completely, so unit tests do not depend on an external service.

```php
use WPPack\Component\Storage\Test\InMemoryStorageAdapter;

$adapter = new InMemoryStorageAdapter();

$adapter->write('test.txt', 'hello world');
assert($adapter->read('test.txt') === 'hello world');
assert($adapter->fileExists('test.txt') === true);

$adapter->delete('test.txt');
assert($adapter->fileExists('test.txt') === false);
```

> [!NOTE]
> `InMemoryStorageAdapter` does not support `temporaryUrl()` / `temporaryUploadUrl()` (they throw `UnsupportedOperationException`). `getVisibility()` returns the value set with `setVisibility()`.

## Exceptions

```
ExceptionInterface                   extends \Throwable
├── StorageException                 extends \RuntimeException
│   └── ObjectNotFoundException      extends StorageException
├── UnsupportedOperationException    extends \LogicException
├── InvalidArgumentException         extends \InvalidArgumentException
└── UnsupportedSchemeException       extends \LogicException
```

| Exception | When it is thrown |
|------|---------|
| `ObjectNotFoundException` | The target of `read()` / `readStream()` / `metadata()` does not exist |
| `StorageException` | Provider-specific errors (connection failure, authentication error, etc.) |
| `UnsupportedOperationException` | `temporaryUrl()` / `temporaryUploadUrl()` / `setVisibility()` was called on an adapter that does not support it |
| `InvalidArgumentException` | A required value such as the bucket name cannot be determined from the DSN, or an Azure DSN has no credentials |
| `UnsupportedSchemeException` | No factory supports the scheme of the DSN |

When the format of the DSN is invalid, `WPPack\Component\Dsn\Exception\InvalidDsnException` of the DSN component is thrown.

## Supported backends

| Backend | Bridge package | Scheme | Dependency |
|------------|-----------------|---------|------|
| Local file system | `wppack/storage` (core) | `local://` | None |
| Amazon S3 | [`wppack/s3-storage`](s3-storage.md) | `s3://` | `async-aws/s3` |
| Azure Blob Storage | [`wppack/azure-storage`](azure-storage.md) | `azure://` | `azure-oss/storage` |
| Google Cloud Storage | [`wppack/gcs-storage`](gcs-storage.md) | `gcs://` | `google/cloud-storage` |

## Main classes

| Class | Package | Description |
|-------|-----------|------|
| `Adapter\StorageAdapterInterface` | wppack/storage | Storage contract |
| `Adapter\AbstractStorageAdapter` | wppack/storage | Template method base class (unifies exceptions) |
| `Adapter\StorageAdapterFactoryInterface` | wppack/storage | Factory contract |
| `Adapter\LocalStorageAdapter` | wppack/storage | Local file system adapter |
| `Adapter\LocalStorageAdapterFactory` | wppack/storage | Local factory |
| `Adapter\Storage` | wppack/storage | Factory registry (DSN → adapter) |
| `Adapter\StorageAdapterDefinition` | wppack/storage | Definition of an adapter's settings (builds a DSN and reads it back) |
| `Adapter\StorageAdapterField` | wppack/storage | Definition of one setting |
| `ObjectMetadata` | wppack/storage | Metadata value object |
| `Visibility` | wppack/storage | Visibility enum (`PUBLIC` / `PRIVATE`) |
| `Test\InMemoryStorageAdapter` | wppack/storage | In-memory implementation for tests |
| `Bridge\S3\S3StorageAdapter` | wppack/s3-storage | S3 adapter |
| `Bridge\S3\S3StorageAdapterFactory` | wppack/s3-storage | S3 factory |
| `Bridge\S3\S3PresignedPost` | wppack/s3-storage | URL and fields of a signed upload form |
| `Bridge\Azure\AzureStorageAdapter` | wppack/azure-storage | Azure Blob adapter |
| `Bridge\Azure\AzureStorageAdapterFactory` | wppack/azure-storage | Azure Blob factory |
| `Bridge\Azure\AzureBlobClientInterface` | wppack/azure-storage | Azure Blob client contract |
| `Bridge\Azure\AzureBlobClient` | wppack/azure-storage | Client that uses the Azure SDK |
| `Bridge\Gcs\GcsStorageAdapter` | wppack/gcs-storage | GCS adapter |
| `Bridge\Gcs\GcsStorageAdapterFactory` | wppack/gcs-storage | GCS factory |
| `StreamWrapper\StorageStreamWrapper` | wppack/storage | PHP stream wrapper (`stream_wrapper_register`) |
| `StreamWrapper\StatCache` | wppack/storage | URL stat cache |

## Stream wrapper

`StorageStreamWrapper` uses PHP's `stream_wrapper_register` to give the standard PHP file functions (`file_exists`, `file_get_contents`, `fopen`, etc.) transparent access to object storage through `StorageAdapterInterface`.

```php
use WPPack\Component\Storage\Adapter\Storage;
use WPPack\Component\Storage\StreamWrapper\StorageStreamWrapper;

$adapter = Storage::fromDsn('s3://my-bucket.s3.ap-northeast-1.amazonaws.com/uploads');
StorageStreamWrapper::register('s3', $adapter);

// The standard PHP functions work as they are
file_put_contents('s3://path/to/file.txt', 'Hello, World!');
$contents = file_get_contents('s3://path/to/file.txt');
```

See the [stream wrapper documentation](stream-wrapper.md) for details.

## Dependencies

### Required
- `wppack/dsn` — parses DSNs
- `wppack/mime` — detects MIME types in the local adapter and the stream wrapper

### When you use a bridge package
- Amazon S3: `wppack/s3-storage` (requires `async-aws/s3`. [Details](s3-storage.md))
- Azure Blob Storage: `wppack/azure-storage` (requires `azure-oss/storage`. [Details](azure-storage.md))
- Google Cloud Storage: `wppack/gcs-storage` (requires `google/cloud-storage`. [Details](gcs-storage.md))
