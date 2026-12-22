# Azure Storage

[![codecov](https://img.shields.io/codecov/c/github/wppack-io/wppack?component=azure_storage)](https://codecov.io/github/wppack-io/wppack)

Azure Blob Storage adapter for [WPPack Storage](../../README.md).

## Installation

```bash
composer require wppack/azure-storage
```

## Usage

### Via DSN

```php
use WPPack\Component\Storage\Adapter\Storage;

$adapter = Storage::fromDsn('azure://myaccount.blob.core.windows.net/mycontainer/uploads', [
    'connection_string' => 'DefaultEndpointsProtocol=https;AccountName=myaccount;AccountKey=...;EndpointSuffix=core.windows.net',
    'public_url' => 'https://cdn.example.com', // optional (CDN)
]);

// With the account name and key (URL-encode the key)
$adapter = Storage::fromDsn('azure://myaccount:' . rawurlencode($accountKey) . '@myaccount.blob.core.windows.net/mycontainer/uploads');

// With the connection string in the DSN (URL-encode it)
$dsn = 'azure://myaccount.blob.core.windows.net/mycontainer/uploads?connection_string='
    . rawurlencode($connectionString);
$adapter = Storage::fromDsn($dsn);
```

The account key or a connection string is required. The connection string needs `EndpointSuffix` (or `BlobEndpoint`), and `AccountKey` or `SharedAccessSignature`.

### Direct Instantiation

```php
use AzureOss\Storage\Blob\BlobServiceClient;
use WPPack\Component\Storage\Bridge\Azure\AzureBlobClient;
use WPPack\Component\Storage\Bridge\Azure\AzureStorageAdapter;

$serviceClient = BlobServiceClient::fromConnectionString('DefaultEndpointsProtocol=https;AccountName=myaccount;AccountKey=...;EndpointSuffix=core.windows.net');

$adapter = new AzureStorageAdapter(
    client: new AzureBlobClient($serviceClient, 'mycontainer'),
    prefix: 'uploads',
    publicUrl: 'https://cdn.example.com',
);
```

### Temporary URLs (SAS Token)

Requires a connection string with `AccountKey`:

```php
$url = $adapter->temporaryUrl('private/document.pdf', new \DateTimeImmutable('+1 hour'));
```

### Temporary Upload URLs (SAS Token with Write Permission)

```php
$url = $adapter->temporaryUploadUrl('uploads/photo.jpg', new \DateTimeImmutable('+1 hour'));
```

The content type and size of the upload are not checked.

## DSN Format

```
azure://{account}:{account_key}@{account}.blob.core.windows.net/{container}/{prefix}
azure://{account}.blob.core.windows.net/{container}/{prefix}?connection_string={connection_string}
```

| Part | Meaning | Example |
|------|---------|---------|
| User / password | Account name and key (URL-encoded) | `myaccount:ACCOUNT_KEY` |
| Host | `{account}.blob.core.windows.net` | `myaccount.blob.core.windows.net` |
| Path | `/{container}/{prefix}` | `/mycontainer/uploads` |
| Query | Options | `?connection_string=...` |

### Query Options

| Option | Description | Example |
|--------|-------------|---------|
| `public_url` | Public base URL for `publicUrl()` | `https://cdn.example.com` |
| `connection_string` | Azure connection string (URL-encoded; takes precedence over the account key) | `DefaultEndpointsProtocol%3Dhttps%3B...` |

The host can also be the plain account name: `azure://myaccount:ACCOUNT_KEY@myaccount/mycontainer/uploads`.

## Documentation

See [docs/components/storage/azure-storage.md](../../../../../docs/components/storage/azure-storage.md) for full documentation.
