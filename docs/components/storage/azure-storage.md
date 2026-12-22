# Azure Storage

English | [日本語](../../ja/components/storage/azure-storage.md)

**Package:** `wppack/azure-storage`
**Namespace:** `WPPack\Component\Storage\Bridge\Azure\`
**Category:** Data

The Azure Blob Storage adapter of the [Storage component](./README.md). It uses `azure-oss/storage` to access Azure Blob Storage.

## Installation

```bash
composer require wppack/azure-storage
```

## DSN format

The DSN is an Azure Blob Storage URL with the credentials added, either the account key or a connection string:

```
azure://{account}:{account_key}@{account}.blob.core.windows.net/{container}/{prefix}
azure://{account}.blob.core.windows.net/{container}/{prefix}?connection_string={connection_string}
```

```php
// Account name and key (URL-encode the key)
'azure://myaccount:ACCOUNT_KEY@myaccount.blob.core.windows.net/mycontainer/uploads'

// Connection string (URL-encoded)
'azure://myaccount.blob.core.windows.net/mycontainer/uploads?connection_string=DefaultEndpointsProtocol%3Dhttps%3BAccountName%3Dmyaccount%3BAccountKey%3D...%3BEndpointSuffix%3Dcore.windows.net'

// With a public URL
'azure://myaccount.blob.core.windows.net/mycontainer/uploads?public_url=https://cdn.example.com&connection_string=DefaultEndpointsProtocol%3Dhttps%3BAccountName%3Dmyaccount%3BAccountKey%3D...%3BEndpointSuffix%3Dcore.windows.net'
```

The connection string needs `EndpointSuffix` (or `BlobEndpoint`), and `AccountKey` or `SharedAccessSignature`. Use it for a SAS or for an endpoint other than `core.windows.net`. When a DSN has both, the connection string is used. Without credentials, an `InvalidArgumentException` is thrown.

### Host formats

| Format | Example | Description |
|------|------|------|
| Standard host | `myaccount.blob.core.windows.net` | The account name is extracted |
| Plain host | `myaccount` | Host = account name |

### Path format

The first segment of the path is the container name, and the rest is the prefix:

```
/mycontainer              → container: mycontainer, prefix: (none)
/mycontainer/uploads      → container: mycontainer, prefix: uploads
/mycontainer/wp/uploads   → container: mycontainer, prefix: wp/uploads
```

### Query options

| Option | Description | Example |
|-----------|------|------|
| `public_url` | Public base URL (used by `publicUrl()`) | `https://cdn.example.com` |
| `connection_string` | Azure connection string (URL-encoded) | `DefaultEndpointsProtocol%3Dhttps%3B...` |

### `$options`

The second argument of `Storage::fromDsn()` takes the following keys. `connection_string`, `account_key`, `public_url`, `container`, and `prefix` are used when the DSN has no value.

| Key | Description |
|------|------|
| `client` | The `AzureBlobClientInterface` instance to use |
| `service_client` | The `BlobServiceClient` instance to use |
| `connection_string` | Azure connection string (not URL-encoded) |
| `account_key` | Account key (not URL-encoded). Used when there is no connection string |
| `public_url` | Public base URL |
| `account` | Account name (when the DSN has no host) |
| `container` / `prefix` | Container name and path prefix (when the DSN has no path) |

## Usage

### With a DSN

```php
use WPPack\Component\Storage\Adapter\Storage;

$adapter = Storage::fromDsn('azure://myaccount.blob.core.windows.net/mycontainer/uploads', [
    'connection_string' => 'DefaultEndpointsProtocol=https;AccountName=myaccount;AccountKey=...;EndpointSuffix=core.windows.net',
]);

$adapter->write('images/photo.jpg', $contents, ['Content-Type' => 'image/jpeg']);
$url = $adapter->publicUrl('images/photo.jpg');
```

### Direct instantiation

```php
use AzureOss\Storage\Blob\BlobServiceClient;
use WPPack\Component\Storage\Bridge\Azure\AzureBlobClient;
use WPPack\Component\Storage\Bridge\Azure\AzureStorageAdapter;

$serviceClient = BlobServiceClient::fromConnectionString(
    'DefaultEndpointsProtocol=https;AccountName=myaccount;AccountKey=...;EndpointSuffix=core.windows.net',
);
$blobClient = new AzureBlobClient($serviceClient, 'mycontainer');

$adapter = new AzureStorageAdapter(
    client: $blobClient,
    prefix: 'uploads',
    publicUrl: 'https://cdn.example.com',
);
```

## Constructor parameters

| Parameter | Type | Description |
|-----------|------|------|
| `$client` | `AzureBlobClientInterface` | Azure Blob client |
| `$prefix` | `string` | Path prefix (default: `''`) |
| `$publicUrl` | `?string` | Public base URL (default: `null`) |

## Metadata on write

`$metadata` of `write()` / `writeStream()` can have `Content-Type`, `Cache-Control`, `Content-Disposition`, `Content-Encoding`, and `Content-Language`. Other keys are ignored.

## Generating URLs

### Public URL

```php
// With a public URL
$adapter = new AzureStorageAdapter($blobClient, 'uploads', 'https://cdn.example.com');
$adapter->publicUrl('images/photo.jpg');
// => 'https://cdn.example.com/uploads/images/photo.jpg'

// Without a public URL (direct Azure Blob URL)
$adapter = new AzureStorageAdapter($blobClient, 'uploads');
$adapter->publicUrl('images/photo.jpg');
// => 'https://myaccount.blob.core.windows.net/mycontainer/uploads/images/photo.jpg'
```

### Temporary URL with a SAS token

Generates a temporary URL with a SAS (Shared Access Signature) token. Use it for temporary access to private blobs. Generating a SAS needs a connection string that contains `AccountKey`.

```php
$url = $adapter->temporaryUrl('private/document.pdf', new \DateTimeImmutable('+1 hour'));
// => 'https://myaccount.blob.core.windows.net/mycontainer/uploads/private/document.pdf?...&sig=...&sp=r'
```

### Temporary upload URL with a SAS token

Generates a temporary URL whose SAS token has the create and write permissions. Use it when the client uploads a file directly to Azure Blob Storage without going through the server.

```php
$url = $adapter->temporaryUploadUrl('uploads/photo.jpg', new \DateTimeImmutable('+1 hour'), [
    'Content-Type' => 'image/jpeg',
    'Content-Length' => 1024000,
]);
// => 'https://myaccount.blob.core.windows.net/mycontainer/uploads/uploads/photo.jpg?...&sig=...&sp=cw'
```

`$options` is not used. `Content-Type` and `Content-Length` are not checked on upload even when you specify them.

## Visibility

`setVisibility()` is not supported. It throws `UnsupportedOperationException`.

## Azure Blob API mapping

| StorageAdapterInterface | Azure Blob API |
|------------------------|----------------|
| `write()` / `writeStream()` | `upload()` |
| `read()` / `readStream()` | `downloadStreaming()` |
| `delete()` | `delete()` |
| `deleteMultiple()` | Deletes in a loop (`delete()` × N) |
| `fileExists()` | `getProperties()` (checks for a 404) |
| `directoryExists()` | `getBlobsByHierarchy()` (checks that the prefix exists) |
| `createDirectory()` | Uploads an empty marker blob |
| `deleteDirectory()` | `getBlobsByHierarchy()` + deletes in a loop |
| `copy()` | `syncCopyFromUri()` |
| `move()` | `syncCopyFromUri()` + `delete()` |
| `metadata()` | `getProperties()` |
| `publicUrl()` | Builds the URL (no API call) |
| `temporaryUrl()` | Generates a SAS token (read) |
| `temporaryUploadUrl()` | Generates a SAS token (create + write permissions) |
| `listContents()` | `getBlobsByHierarchy()` |

## Internal method mapping

| Internal method | Description |
|-------------|------|
| `prefixPath(string $path)` | Adds the prefix to a path |
| `stripPath(string $path)` | Removes the prefix from a path |

## Exception handling

The `execute()` wrapper of `AbstractStorageAdapter` converts Azure-specific errors to `StorageException`. When the blob does not exist, `read()` / `readStream()` / `metadata()` throw `ObjectNotFoundException`. `delete()` on a blob that does not exist throws `StorageException`.

```php
use WPPack\Component\Storage\Exception\ObjectNotFoundException;
use WPPack\Component\Storage\Exception\StorageException;

try {
    $contents = $adapter->read('nonexistent.txt');
} catch (ObjectNotFoundException $e) {
    // The blob does not exist
} catch (StorageException $e) {
    // Connection error, authentication error, etc.
}
```

## Dependencies

- `wppack/storage` — Storage core package
- `wppack/dsn` — parses DSNs
- `azure-oss/storage` — Azure Blob Storage SDK
