# Storage reference

English | [日本語](../../ja/components/storage/reference.md)

The methods of the adapters, how to write a custom adapter, the exceptions and the classes.

## StorageAdapterInterface

The interface that all adapters implement. For how to use it, see [Working with files](usage.md).

| Method | Returns | Description |
|---|---|---|
| `getName()` | `string` | Name of the adapter, such as `s3` |
| `write(string $path, string $contents, array $metadata = [])` | `void` | Save a string |
| `writeStream(string $path, mixed $resource, array $metadata = [])` | `void` | Save the contents of a stream |
| `read(string $path)` | `string` | Get the contents |
| `readStream(string $path)` | `resource` | Get the contents as a stream |
| `delete(string $path)` | `void` | Delete |
| `deleteMultiple(array $paths)` | `void` | Delete several files |
| `fileExists(string $path)` | `bool` | Whether the file exists |
| `createDirectory(string $path)` | `void` | Create a directory |
| `deleteDirectory(string $path)` | `void` | Delete a directory and the files in it |
| `directoryExists(string $path)` | `bool` | Whether the directory exists |
| `copy(string $source, string $destination)` | `void` | Copy |
| `move(string $source, string $destination)` | `void` | Move |
| `metadata(string $path)` | `ObjectMetadata` | Get the size, modification time and so on |
| `publicUrl(string $path)` | `string` | Public URL |
| `temporaryUrl(string $path, \DateTimeInterface $expiration)` | `string` | URL with an expiration |
| `temporaryUploadUrl(string $path, \DateTimeInterface $expiration, array $options = [])` | `string` | Upload URL with an expiration |
| `setVisibility(string $path, Visibility $visibility)` | `void` | Change the visibility |
| `listContents(string $path = '', bool $deep = false)` | `iterable<ObjectMetadata>` | List files |

## Storage (list of factories)

`Storage` selects the factory for the scheme of a DSN and creates the adapter.

| Method | Description |
|---|---|
| `Storage::fromDsn(string $dsn, array $options = [])` | Uses the installed standard factories (static method) |
| `__construct(iterable $factories)` | Sets the factories to use |
| `fromString(string $dsn, array $options = [])` | Create an adapter from a DSN string |
| `create(Dsn $dsn, array $options = [])` | Create an adapter from a `Dsn` object |

## Custom adapters

1. Write an adapter that extends `AbstractStorageAdapter`.
2. Write a factory that implements `StorageAdapterFactoryInterface`.
3. Pass the factory to the constructor of `Storage`.

```php
use WPPack\Component\Storage\Adapter\LocalStorageAdapterFactory;
use WPPack\Component\Storage\Adapter\Storage;
use WPPack\Component\Storage\Bridge\S3\S3StorageAdapterFactory;

$factories = new Storage([
    new LocalStorageAdapterFactory(),
    new S3StorageAdapterFactory(),
    new MyCustomStorageAdapterFactory(),
]);

$storage = $factories->fromString('custom://...');
```

### AbstractStorageAdapter

A base class that converts exceptions other than `StorageException` and `UnsupportedOperationException` to `StorageException`. The original exception is available from `getPrevious()`.

Subclasses implement these methods.

```php
abstract public function getName(): string;

abstract protected function doWrite(string $path, string $contents, array $metadata = []): void;
abstract protected function doWriteStream(string $path, mixed $resource, array $metadata = []): void;
abstract protected function doRead(string $path): string;
abstract protected function doReadStream(string $path): mixed;
abstract protected function doDelete(string $path): void;
abstract protected function doFileExists(string $path): bool;
abstract protected function doCreateDirectory(string $path): void;
abstract protected function doDeleteDirectory(string $path): void;
abstract protected function doDirectoryExists(string $path): bool;
abstract protected function doCopy(string $source, string $destination): void;
abstract protected function doMetadata(string $path): ObjectMetadata;
abstract protected function doPublicUrl(string $path): string;
abstract protected function doListContents(string $path, bool $deep): iterable;
```

These methods have a default implementation. Override them if necessary.

| Method | Default behavior |
|---|---|
| `doDeleteMultiple()` | Calls `doDelete()` for each path |
| `doMove()` | Copies, then deletes the original file |
| `doTemporaryUrl()` / `doTemporaryUploadUrl()` / `doSetVisibility()` | Throws an `UnsupportedOperationException` |

### StorageAdapterFactoryInterface

| Method | Returns | Description |
|---|---|---|
| `supports(Dsn $dsn)` | `bool` | Whether the factory supports the DSN |
| `create(Dsn $dsn, array $options = [])` | `StorageAdapterInterface` | Create the adapter |
| `definitions()` | `list<StorageAdapterDefinition>` | Return the settings to show, for example on a settings page (static method) |

`StorageAdapterDefinition` holds the scheme, the label and the settings (`StorageAdapterField`). `buildDsn()` creates a DSN from the values of the settings, and `parseDsn()` reads the values from a DSN.

## Exceptions

The namespace is `WPPack\Component\Storage\Exception`. All exceptions implement `ExceptionInterface`.

| Exception | Extends | When it is thrown |
|---|---|---|
| `StorageException` | `\RuntimeException` | Errors of the storage, such as connection and authentication errors |
| `ObjectNotFoundException` | `StorageException` | The file does not exist, in `read()`, `readStream()` and `metadata()` |
| `UnsupportedOperationException` | `\LogicException` | `temporaryUrl()`, `temporaryUploadUrl()` or `setVisibility()` is called on an adapter that does not support it |
| `InvalidArgumentException` | `\InvalidArgumentException` | A required value, such as the bucket name, is missing in the DSN. The DSN of Azure has no credentials |
| `UnsupportedSchemeException` | `\LogicException` | No factory supports the scheme of the DSN |

## Classes

The namespace is `WPPack\Component\Storage`.

| Class | Package | Description |
|---|---|---|
| `Adapter\Storage` | `wppack/storage` | Creates adapters from DSNs |
| `Adapter\StorageAdapterInterface` | `wppack/storage` | Interface of the adapters |
| `Adapter\AbstractStorageAdapter` | `wppack/storage` | Base class for adapters |
| `Adapter\StorageAdapterFactoryInterface` | `wppack/storage` | Interface of the factories |
| `Adapter\StorageAdapterDefinition` | `wppack/storage` | Settings of an adapter |
| `Adapter\StorageAdapterField` | `wppack/storage` | One setting |
| `Adapter\LocalStorageAdapter` | `wppack/storage` | Adapter for the local file system |
| `Adapter\LocalStorageAdapterFactory` | `wppack/storage` | Factory for the local file system |
| `ObjectMetadata` | `wppack/storage` | Metadata of a file |
| `Visibility` | `wppack/storage` | Enum of the visibility (`PUBLIC`, `PRIVATE`) |
| `StreamWrapper\StorageStreamWrapper` | `wppack/storage` | PHP stream wrapper |
| `StreamWrapper\StatCache` | `wppack/storage` | Stat cache |
| `Test\InMemoryStorageAdapter` | `wppack/storage` | Adapter for tests |
| `Bridge\S3\S3StorageAdapter` | `wppack/s3-storage` | Adapter for S3 |
| `Bridge\S3\S3StorageAdapterFactory` | `wppack/s3-storage` | Factory for S3 |
| `Bridge\S3\S3PresignedPost` | `wppack/s3-storage` | URL and fields of an upload form |
| `Bridge\Azure\AzureStorageAdapter` | `wppack/azure-storage` | Adapter for Azure Blob Storage |
| `Bridge\Azure\AzureStorageAdapterFactory` | `wppack/azure-storage` | Factory for Azure Blob Storage |
| `Bridge\Azure\AzureBlobClientInterface` | `wppack/azure-storage` | Interface of the client for Azure Blob |
| `Bridge\Azure\AzureBlobClient` | `wppack/azure-storage` | Client that uses the Azure SDK |
| `Bridge\Gcs\GcsStorageAdapter` | `wppack/gcs-storage` | Adapter for GCS |
| `Bridge\Gcs\GcsStorageAdapterFactory` | `wppack/gcs-storage` | Factory for GCS |
