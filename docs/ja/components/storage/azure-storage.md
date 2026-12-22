# Azure Storage

[English](../../../components/storage/azure-storage.md) | 日本語

**パッケージ:** `wppack/azure-storage`
**名前空間:** `WPPack\Component\Storage\Bridge\Azure\`
**Category:** Data

[Storage コンポーネント](./README.md) の Azure Blob Storage アダプタです。`azure-oss/storage` を利用して Azure Blob Storage にアクセスします。

## インストール

```bash
composer require wppack/azure-storage
```

## DSN 形式

Azure Blob Storage の URL 形式に、認証情報（アカウントキーか接続文字列）を加えたものが DSN です:

```
azure://{account}:{account_key}@{account}.blob.core.windows.net/{container}/{prefix}
azure://{account}.blob.core.windows.net/{container}/{prefix}?connection_string={connection_string}
```

```php
// アカウント名とキー（キーは URL エンコードする）
'azure://myaccount:ACCOUNT_KEY@myaccount.blob.core.windows.net/mycontainer/uploads'

// 接続文字列（URL エンコードする）
'azure://myaccount.blob.core.windows.net/mycontainer/uploads?connection_string=DefaultEndpointsProtocol%3Dhttps%3BAccountName%3Dmyaccount%3BAccountKey%3D...%3BEndpointSuffix%3Dcore.windows.net'

// 公開 URL 付き
'azure://myaccount.blob.core.windows.net/mycontainer/uploads?public_url=https://cdn.example.com&connection_string=DefaultEndpointsProtocol%3Dhttps%3BAccountName%3Dmyaccount%3BAccountKey%3D...%3BEndpointSuffix%3Dcore.windows.net'
```

接続文字列には、`EndpointSuffix`（または `BlobEndpoint`）と、`AccountKey` または `SharedAccessSignature` が必要です。SAS や、`core.windows.net` 以外のエンドポイントを使う場合は、接続文字列で指定してください。両方を書いた DSN では接続文字列が使われます。認証情報がないと `InvalidArgumentException` がスローされます。

### ホスト形式

| 形式 | 例 | 説明 |
|------|------|------|
| 標準ホスト | `myaccount.blob.core.windows.net` | アカウント名を自動抽出 |
| プレーンホスト | `myaccount` | ホスト = アカウント名 |

### パス形式

パスの最初のセグメントがコンテナ名、残りがプレフィックスになります:

```
/mycontainer              → container: mycontainer, prefix: (なし)
/mycontainer/uploads      → container: mycontainer, prefix: uploads
/mycontainer/wp/uploads   → container: mycontainer, prefix: wp/uploads
```

### クエリオプション

| オプション | 説明 | 例 |
|-----------|------|------|
| `public_url` | 公開ベース URL（`publicUrl()` で使用） | `https://cdn.example.com` |
| `connection_string` | Azure 接続文字列（URL エンコードする） | `DefaultEndpointsProtocol%3Dhttps%3B...` |

### `$options`

`Storage::fromDsn()` の第 2 引数では、次のキーを使えます。`connection_string`、`account_key`、`public_url`、`container`、`prefix` は DSN に値がないときに使われます。

| キー | 説明 |
|------|------|
| `client` | 使用する `AzureBlobClientInterface` のインスタンス |
| `service_client` | 使用する `BlobServiceClient` のインスタンス |
| `connection_string` | Azure 接続文字列（URL エンコードしない） |
| `account_key` | アカウントキー（URL エンコードしない）。接続文字列がないときに使われる |
| `public_url` | 公開ベース URL |
| `account` | アカウント名（DSN にホストがないとき） |
| `container` / `prefix` | コンテナ名とパスプレフィックス（DSN にパスがないとき） |

## 使い方

### DSN 経由

```php
use WPPack\Component\Storage\Adapter\Storage;

$adapter = Storage::fromDsn('azure://myaccount.blob.core.windows.net/mycontainer/uploads', [
    'connection_string' => 'DefaultEndpointsProtocol=https;AccountName=myaccount;AccountKey=...;EndpointSuffix=core.windows.net',
]);

$adapter->write('images/photo.jpg', $contents, ['Content-Type' => 'image/jpeg']);
$url = $adapter->publicUrl('images/photo.jpg');
```

### 直接インスタンス化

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

## コンストラクタパラメータ

| パラメータ | 型 | 説明 |
|-----------|------|------|
| `$client` | `AzureBlobClientInterface` | Azure Blob クライアント |
| `$prefix` | `string` | パスプレフィックス（デフォルト: `''`） |
| `$publicUrl` | `?string` | 公開ベース URL（デフォルト: `null`） |

## 書き込み時のメタデータ

`write()` / `writeStream()` の `$metadata` では、`Content-Type`、`Cache-Control`、`Content-Disposition`、`Content-Encoding`、`Content-Language` を使えます。ほかのキーは無視されます。

## URL 生成

### 公開 URL

```php
// 公開 URL が設定されている場合
$adapter = new AzureStorageAdapter($blobClient, 'uploads', 'https://cdn.example.com');
$adapter->publicUrl('images/photo.jpg');
// => 'https://cdn.example.com/uploads/images/photo.jpg'

// 公開 URL なしの場合（Azure Blob 直接 URL）
$adapter = new AzureStorageAdapter($blobClient, 'uploads');
$adapter->publicUrl('images/photo.jpg');
// => 'https://myaccount.blob.core.windows.net/mycontainer/uploads/images/photo.jpg'
```

### SAS トークン付き一時 URL

SAS（Shared Access Signature）トークン付きの一時 URL を生成します。プライベート Blob への一時的なアクセスに使用します。SAS の生成には、`AccountKey` を含む接続文字列が必要です。

```php
$url = $adapter->temporaryUrl('private/document.pdf', new \DateTimeImmutable('+1 hour'));
// => 'https://myaccount.blob.core.windows.net/mycontainer/uploads/private/document.pdf?...&sig=...&sp=r'
```

### SAS トークン付き一時アップロード URL

SAS トークンに create + write 権限を付与した一時 URL を生成します。クライアントからサーバーを経由せずに直接 Azure Blob Storage にファイルをアップロードする場合に使用します。

```php
$url = $adapter->temporaryUploadUrl('uploads/photo.jpg', new \DateTimeImmutable('+1 hour'), [
    'Content-Type' => 'image/jpeg',
    'Content-Length' => 1024000,
]);
// => 'https://myaccount.blob.core.windows.net/mycontainer/uploads/uploads/photo.jpg?...&sig=...&sp=cw'
```

`$options` は使われません。`Content-Type` や `Content-Length` を指定しても、アップロード時に検証されません。

## 公開範囲

`setVisibility()` には対応していません。呼び出すと `UnsupportedOperationException` を投げます。

## Azure Blob API マッピング

| StorageAdapterInterface | Azure Blob API |
|------------------------|----------------|
| `write()` / `writeStream()` | `upload()` |
| `read()` / `readStream()` | `downloadStreaming()` |
| `delete()` | `delete()` |
| `deleteMultiple()` | ループ削除（`delete()` × N） |
| `fileExists()` | `getProperties()` で 404 判定 |
| `directoryExists()` | `getBlobsByHierarchy()` で prefix 存在判定 |
| `createDirectory()` | 空マーカー Blob をアップロード |
| `deleteDirectory()` | `getBlobsByHierarchy()` + ループ削除 |
| `copy()` | `syncCopyFromUri()` |
| `move()` | `syncCopyFromUri()` + `delete()` |
| `metadata()` | `getProperties()` |
| `publicUrl()` | URL 構築（API 呼び出しなし） |
| `temporaryUrl()` | SAS トークン生成（読み取り） |
| `temporaryUploadUrl()` | SAS トークン生成（create + write 権限） |
| `listContents()` | `getBlobsByHierarchy()` |

## 内部メソッドマッピング

| 内部メソッド | 説明 |
|-------------|------|
| `prefixPath(string $path)` | パスにプレフィックスを付与 |
| `stripPath(string $path)` | パスからプレフィックスを除去 |

## 例外処理

Azure 固有のエラーは `AbstractStorageAdapter` の `execute()` ラッパーにより `StorageException` に変換されます。`read()` / `readStream()` / `metadata()` で Blob が存在しない場合は、`ObjectNotFoundException` になります。存在しない Blob の `delete()` は `StorageException` になります。

```php
use WPPack\Component\Storage\Exception\ObjectNotFoundException;
use WPPack\Component\Storage\Exception\StorageException;

try {
    $contents = $adapter->read('nonexistent.txt');
} catch (ObjectNotFoundException $e) {
    // Blob が存在しない
} catch (StorageException $e) {
    // 接続エラー、認証エラー等
}
```

## 依存関係

- `wppack/storage` — Storage コアパッケージ
- `wppack/dsn` — DSN のパース
- `azure-oss/storage` — Azure Blob Storage SDK
