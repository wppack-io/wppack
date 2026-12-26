# Google Cloud Storage

[English](../../../components/storage/gcs-storage.md) | 日本語

Google Cloud Storage（GCS）に接続する方法を説明します。ファイルの操作は[ファイルの操作](usage.md)を参照してください。

## インストール

```bash
composer require wppack/gcs-storage
```

GCS へのアクセスには `google/cloud-storage` を使用します。

## 接続する

```php
use WPPack\Component\Storage\Adapter\Storage;

$storage = Storage::fromDsn('gcs://my-bucket.storage.googleapis.com/uploads');

$storage->write('images/photo.jpg', $contents, ['Content-Type' => 'image/jpeg']);
```

キーファイルを指定しない場合は、アプリケーションのデフォルト認証情報（Application Default Credentials）が使用されます。

## DSN の形式

```text
gcs://{bucket}.storage.googleapis.com/{prefix}?{options}
```

```php
// アプリケーションのデフォルト認証情報
'gcs://my-bucket.storage.googleapis.com/uploads'

// プロジェクト ID
'gcs://my-bucket?project=my-project-id'

// サービスアカウントのキーファイル
'gcs://my-bucket?key_file=/path/to/service-account.json'

// CDN の URL
'gcs://my-bucket.storage.googleapis.com/uploads?public_url=https://cdn.example.com'
```

バケット名は、`my-bucket.storage.googleapis.com` または `my-bucket` の形式で指定します。

### クエリ

| オプション | 説明 | 例 |
|---|---|---|
| `public_url` | `publicUrl()` が返す URL のベース | `https://cdn.example.com` |
| `project` | Google Cloud のプロジェクト ID | `my-project-id` |
| `key_file` | サービスアカウントの JSON キーファイルのパス | `/path/to/key.json` |

### fromDsn() の $options

`public_url`、`project`、`key_file`、`prefix` は、DSN に値がない場合に使用されます。

| キー | 説明 |
|---|---|
| `bucket` | 使用する `Bucket`。DSN にホストがない場合は、バケット名の文字列 |
| `storage_client` | 使用する `StorageClient` |
| `public_url` / `project` / `key_file` | クエリと同じ |
| `prefix` | パスのプレフィックス（DSN にパスがない場合） |

## 書き込み時のメタデータ

`write()` と `writeStream()` の `$metadata` の `Content-Type` は、オブジェクトの Content-Type になります。ほかのキーは、カスタムメタデータとして保存されます。

## URL

| メソッド | 返される URL |
|---|---|
| `publicUrl()`（`public_url` あり） | `https://cdn.example.com/uploads/images/photo.jpg` |
| `publicUrl()`（`public_url` なし） | `https://storage.googleapis.com/my-bucket/uploads/images/photo.jpg` |
| `temporaryUrl()` | GET の V4 署名付き URL（`...&X-Goog-Signature=...`） |
| `temporaryUploadUrl()` | PUT の V4 署名付き URL（`...&X-Goog-Signature=...`） |

- 署名付き URL の生成には、サービスアカウントのキーなど、署名できる認証情報が必要です。
- `temporaryUploadUrl()` に `Content-Type` を指定すると、署名の対象になります。クライアントは、同じ Content-Type を送信する必要があります。`Content-Length` は使用されません。

## アダプタを直接作成する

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

| パラメータ | 型 | デフォルト | 説明 |
|---|---|---|---|
| `$bucket` | `Bucket` | — | GCS のバケット |
| `$prefix` | `string` | `''` | パスのプレフィックス |
| `$publicUrl` | `?string` | `null` | `publicUrl()` が返す URL のベース |

## 使用される SDK のメソッド

| メソッド | Google Cloud SDK のメソッド |
|---|---|
| `write()` / `writeStream()` / `createDirectory()` | `Bucket::upload()` |
| `read()` | `StorageObject::downloadAsString()` |
| `readStream()` | `StorageObject::downloadAsStream()` |
| `fileExists()` | `StorageObject::exists()` |
| `metadata()` | `StorageObject::info()` |
| `delete()` | `StorageObject::delete()` |
| `deleteMultiple()` | `StorageObject::delete()`（1 件ずつ） |
| `copy()` | `StorageObject::copy()` |
| `move()` | `StorageObject::copy()` + `StorageObject::delete()` |
| `directoryExists()` / `listContents()` | `Bucket::objects()` |
| `deleteDirectory()` | `Bucket::objects()` + `StorageObject::delete()`（1 件ずつ） |
| `temporaryUrl()` / `temporaryUploadUrl()` | `StorageObject::signedUrl()` |
| `setVisibility()` | `StorageObject::update()` |
| `publicUrl()` | なし（ローカルで生成） |
