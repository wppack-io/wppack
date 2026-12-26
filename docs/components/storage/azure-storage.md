# Azure Blob Storage

English | [日本語](../../ja/components/storage/azure-storage.md)

How to connect to Azure Blob Storage. For reading and writing files, see [Working with files](usage.md).

## Installation

```bash
composer require wppack/azure-storage
```

It uses `azure-oss/storage` to access Azure.

## Connect

```php
use WPPack\Component\Storage\Adapter\Storage;

$storage = Storage::fromDsn('azure://myaccount.blob.core.windows.net/mycontainer/uploads', [
    'connection_string' => 'DefaultEndpointsProtocol=https;AccountName=myaccount;AccountKey=...;EndpointSuffix=core.windows.net',
]);

$storage->write('images/photo.jpg', $contents, ['Content-Type' => 'image/jpeg']);
```

An account key or a connection string is required as credentials. Without either, an `InvalidArgumentException` is thrown.

## DSN format

```text
azure://{account}:{account_key}@{account}.blob.core.windows.net/{container}/{prefix}
azure://{account}.blob.core.windows.net/{container}/{prefix}?connection_string={connection_string}
```

```php
// Account key (URL-encoded)
'azure://myaccount:ACCOUNT_KEY@myaccount.blob.core.windows.net/mycontainer/uploads'

// Connection string (URL-encoded)
'azure://myaccount.blob.core.windows.net/mycontainer/uploads?connection_string=DefaultEndpointsProtocol%3Dhttps%3BAccountName%3Dmyaccount%3BAccountKey%3D...%3BEndpointSuffix%3Dcore.windows.net'

// URL of a CDN
'azure://myaccount:ACCOUNT_KEY@myaccount.blob.core.windows.net/mycontainer/uploads?public_url=https://cdn.example.com'
```

- The connection string needs `EndpointSuffix` or `BlobEndpoint`, and `AccountKey` or `SharedAccessSignature`.
- Use a connection string for a SAS, or for an endpoint other than `core.windows.net`.
- If there are both an account key and a connection string, the connection string is used.

### Host

Give the account name as `myaccount.blob.core.windows.net` or `myaccount`.

### Path

The first segment is the container and the rest is the prefix.

| Path | Container | Prefix |
|---|---|---|
| `/mycontainer` | `mycontainer` | None |
| `/mycontainer/uploads` | `mycontainer` | `uploads` |
| `/mycontainer/wp/uploads` | `mycontainer` | `wp/uploads` |

### Query options

| Option | Description | Example |
|---|---|---|
| `public_url` | Base of the URLs that `publicUrl()` returns | `https://cdn.example.com` |
| `connection_string` | Connection string (URL-encoded) | `DefaultEndpointsProtocol%3Dhttps%3B...` |

### $options of fromDsn()

Keys other than `client` and `service_client` are used if the DSN has no value.

| Key | Description |
|---|---|
| `client` | The `AzureBlobClientInterface` to use |
| `service_client` | The `BlobServiceClient` to use |
| `connection_string` | Connection string (not URL-encoded) |
| `account_key` | Account key (not URL-encoded). Used if there is no connection string |
| `account` | Account name (if the DSN has no host) |
| `container` / `prefix` | Container and path prefix (if the DSN has no path) |
| `public_url` | Base of the URLs that `publicUrl()` returns |

## Metadata on write

The `$metadata` of `write()` and `writeStream()` accepts `Content-Type`, `Cache-Control`, `Content-Disposition`, `Content-Encoding` and `Content-Language`. Other keys are ignored.

## URLs

| Method | Returned URL |
|---|---|
| `publicUrl()` with `public_url` | `https://cdn.example.com/uploads/images/photo.jpg` |
| `publicUrl()` without `public_url` | `https://myaccount.blob.core.windows.net/mycontainer/uploads/images/photo.jpg` |
| `temporaryUrl()` | URL with a SAS for reading (`...?...&sig=...&sp=r`) |
| `temporaryUploadUrl()` | URL with a SAS for creating and writing (`...?...&sig=...&sp=cw`) |

- Generating a SAS requires the account key: in the DSN, in `account_key`, or as `AccountKey` in the connection string.
- The `$options` of `temporaryUploadUrl()` are not used. The Content-Type and the size are not checked on upload.

## Create the adapter directly

```php
use AzureOss\Storage\Blob\BlobServiceClient;
use WPPack\Component\Storage\Bridge\Azure\AzureBlobClient;
use WPPack\Component\Storage\Bridge\Azure\AzureStorageAdapter;

$serviceClient = BlobServiceClient::fromConnectionString(
    'DefaultEndpointsProtocol=https;AccountName=myaccount;AccountKey=...;EndpointSuffix=core.windows.net',
);

$storage = new AzureStorageAdapter(
    client: new AzureBlobClient($serviceClient, 'mycontainer'),
    prefix: 'uploads',
    publicUrl: 'https://cdn.example.com',
);
```

| Parameter | Type | Default | Description |
|---|---|---|---|
| `$client` | `AzureBlobClientInterface` | — | Client for Azure Blob |
| `$prefix` | `string` | `''` | Path prefix |
| `$publicUrl` | `?string` | `null` | Base of the URLs that `publicUrl()` returns |

## SDK methods

| Method | Method of the Azure SDK |
|---|---|
| `write()` / `writeStream()` / `createDirectory()` | `upload()` |
| `read()` / `readStream()` | `downloadStreaming()` |
| `fileExists()` / `metadata()` | `getProperties()` |
| `delete()` | `delete()` |
| `deleteMultiple()` | `delete()` (one at a time) |
| `copy()` | `syncCopyFromUri()` |
| `move()` | `syncCopyFromUri()` + `delete()` |
| `directoryExists()` / `listContents()` | `getBlobsByHierarchy()` |
| `deleteDirectory()` | `getBlobsByHierarchy()` + `delete()` (one at a time) |
| `temporaryUrl()` / `temporaryUploadUrl()` | `generateSasUri()` |
| `publicUrl()` | None (generated locally) |
| `setVisibility()` | Not supported |
