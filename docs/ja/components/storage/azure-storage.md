# Azure Blob Storage

[English](../../../components/storage/azure-storage.md) | 日本語

Azure Blob Storage に接続する方法を説明します。ファイルの操作は[ファイルの操作](usage.md)を参照してください。

## インストール

```bash
composer require wppack/azure-storage
```

Azure へのアクセスには `azure-oss/storage` を使用します。

## 接続する

```php
use WPPack\Component\Storage\Adapter\Storage;

$storage = Storage::fromDsn('azure://myaccount.blob.core.windows.net/mycontainer/uploads', [
    'connection_string' => 'DefaultEndpointsProtocol=https;AccountName=myaccount;AccountKey=...;EndpointSuffix=core.windows.net',
]);

$storage->write('images/photo.jpg', $contents, ['Content-Type' => 'image/jpeg']);
```

認証情報として、アカウントキーまたは接続文字列が必要です。どちらもない場合は、`InvalidArgumentException` がスローされます。

## DSN の形式

```text
azure://{account}:{account_key}@{account}.blob.core.windows.net/{container}/{prefix}
azure://{account}.blob.core.windows.net/{container}/{prefix}?connection_string={connection_string}
```

```php
// アカウントキー（URL エンコードする）
'azure://myaccount:ACCOUNT_KEY@myaccount.blob.core.windows.net/mycontainer/uploads'

// 接続文字列（URL エンコードする）
'azure://myaccount.blob.core.windows.net/mycontainer/uploads?connection_string=DefaultEndpointsProtocol%3Dhttps%3BAccountName%3Dmyaccount%3BAccountKey%3D...%3BEndpointSuffix%3Dcore.windows.net'

// CDN の URL
'azure://myaccount:ACCOUNT_KEY@myaccount.blob.core.windows.net/mycontainer/uploads?public_url=https://cdn.example.com'
```

- 接続文字列には、`EndpointSuffix` または `BlobEndpoint` と、`AccountKey` または `SharedAccessSignature` が必要です。
- SAS や、`core.windows.net` 以外のエンドポイントは、接続文字列で指定します。
- アカウントキーと接続文字列の両方がある場合は、接続文字列が使用されます。

### ホスト

アカウント名は、`myaccount.blob.core.windows.net` または `myaccount` の形式で指定します。

### パス

先頭のセグメントがコンテナ名、残りがプレフィックスです。

| パス | コンテナ | プレフィックス |
|---|---|---|
| `/mycontainer` | `mycontainer` | なし |
| `/mycontainer/uploads` | `mycontainer` | `uploads` |
| `/mycontainer/wp/uploads` | `mycontainer` | `wp/uploads` |

### クエリ

| オプション | 説明 | 例 |
|---|---|---|
| `public_url` | `publicUrl()` が返す URL のベース | `https://cdn.example.com` |
| `connection_string` | 接続文字列（URL エンコードする） | `DefaultEndpointsProtocol%3Dhttps%3B...` |

### fromDsn() の $options

`client` と `service_client` 以外のキーは、DSN に値がない場合に使用されます。

| キー | 説明 |
|---|---|
| `client` | 使用する `AzureBlobClientInterface` |
| `service_client` | 使用する `BlobServiceClient` |
| `connection_string` | 接続文字列（URL エンコードしない） |
| `account_key` | アカウントキー（URL エンコードしない）。接続文字列がない場合に使用される |
| `account` | アカウント名（DSN にホストがない場合） |
| `container` / `prefix` | コンテナ名、パスのプレフィックス（DSN にパスがない場合） |
| `public_url` | `publicUrl()` が返す URL のベース |

## 書き込み時のメタデータ

`write()` と `writeStream()` の `$metadata` では、`Content-Type`、`Cache-Control`、`Content-Disposition`、`Content-Encoding`、`Content-Language` を指定できます。ほかのキーは無視されます。

## URL

| メソッド | 返される URL |
|---|---|
| `publicUrl()`（`public_url` あり） | `https://cdn.example.com/uploads/images/photo.jpg` |
| `publicUrl()`（`public_url` なし） | `https://myaccount.blob.core.windows.net/mycontainer/uploads/images/photo.jpg` |
| `temporaryUrl()` | 読み取り権限の SAS 付き URL（`...?...&sig=...&sp=r`） |
| `temporaryUploadUrl()` | 作成と書き込み権限の SAS 付き URL（`...?...&sig=...&sp=cw`） |

- SAS の生成には、アカウントキーが必要です。DSN、`account_key`、接続文字列の `AccountKey` のいずれかで指定します。
- `temporaryUploadUrl()` の `$options` は使用されません。Content-Type とサイズは、アップロード時に検証されません。

## アダプタを直接作成する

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

| パラメータ | 型 | デフォルト | 説明 |
|---|---|---|---|
| `$client` | `AzureBlobClientInterface` | — | Azure Blob のクライアント |
| `$prefix` | `string` | `''` | パスのプレフィックス |
| `$publicUrl` | `?string` | `null` | `publicUrl()` が返す URL のベース |

## 使用される SDK のメソッド

| メソッド | Azure SDK のメソッド |
|---|---|
| `write()` / `writeStream()` / `createDirectory()` | `upload()` |
| `read()` / `readStream()` | `downloadStreaming()` |
| `fileExists()` / `metadata()` | `getProperties()` |
| `delete()` | `delete()` |
| `deleteMultiple()` | `delete()`（1 件ずつ） |
| `copy()` | `syncCopyFromUri()` |
| `move()` | `syncCopyFromUri()` + `delete()` |
| `directoryExists()` / `listContents()` | `getBlobsByHierarchy()` |
| `deleteDirectory()` | `getBlobsByHierarchy()` + `delete()`（1 件ずつ） |
| `temporaryUrl()` / `temporaryUploadUrl()` | `generateSasUri()` |
| `publicUrl()` | なし（ローカルで生成） |
| `setVisibility()` | 非対応 |
