# Amazon S3

[English](../../../components/storage/s3-storage.md) | 日本語

Amazon S3 と、MinIO や Cloudflare R2 などの S3 互換ストレージに接続する方法を説明します。ファイルの操作は[ファイルの操作](usage.md)を参照してください。

## インストール

```bash
composer require wppack/s3-storage
```

AWS へのアクセスには `async-aws/s3` を使用します。

## 接続する

```php
use WPPack\Component\Storage\Adapter\Storage;

$storage = Storage::fromDsn('s3://my-bucket.s3.ap-northeast-1.amazonaws.com/uploads');

$storage->write('images/photo.jpg', $contents, ['Content-Type' => 'image/jpeg']);
```

認証情報を指定しない場合は、IAM ロールや環境変数など、async-aws の標準の方法で取得されます。

## DSN の形式

```text
s3://{access_key}:{secret_key}@{bucket}.s3.{region}.amazonaws.com/{prefix}?{options}
```

```php
// IAM ロール、環境変数など
's3://my-bucket.s3.ap-northeast-1.amazonaws.com/uploads'

// アクセスキー
's3://ACCESS_KEY:SECRET_KEY@my-bucket.s3.us-east-1.amazonaws.com'

// CDN の URL
's3://my-bucket.s3.ap-northeast-1.amazonaws.com/uploads?public_url=https://cdn.example.com'

// 独自のエンドポイント
's3://my-bucket?endpoint=http://localhost:9000'
```

アクセスキーとシークレットキーは URL デコードされます。`+` や `@` を含む値は、URL エンコードして指定します。

### ホスト

| 形式 | バケット | リージョン |
|---|---|---|
| `my-bucket.s3.ap-northeast-1.amazonaws.com` | `my-bucket` | `ap-northeast-1` |
| `my-bucket.s3.amazonaws.com` | `my-bucket` | SDK の設定（環境変数、プロファイル）。ない場合は `us-east-1` |
| `my-bucket` | `my-bucket` | クエリの `region`。ない場合は、上と同じ |

### クエリ

| オプション | 説明 | 例 |
|---|---|---|
| `public_url` | `publicUrl()` が返す URL のベース | `https://cdn.example.com` |
| `endpoint` | 独自のエンドポイント | `http://localhost:9000` |
| `region` | リージョン（ホストがバケット名だけの場合に有効） | `ap-northeast-1` |

### fromDsn() の $options

`region` は DSN より優先されます。ほかのキーは、DSN に値がない場合に使用されます。

| キー | 説明 |
|---|---|
| `s3_client` | 使用する `S3Client`。指定すると、認証情報、リージョン、エンドポイントの設定は使用されない |
| `region` | リージョン |
| `endpoint` | 独自のエンドポイント |
| `access_key` / `secret_key` | 認証情報（両方が必要） |
| `bucket` | バケット名（DSN にホストがない場合） |
| `prefix` | パスのプレフィックス（DSN にパスがない場合） |
| `public_url` | `publicUrl()` が返す URL のベース |

## S3 互換ストレージ

`endpoint` を指定します。`publicUrl()` は、`public_url` がない場合に Amazon S3 の URL を返すため、`public_url` も指定します。

```php
// MinIO
$storage = Storage::fromDsn('s3://minioadmin:minioadmin@my-bucket?endpoint=http://localhost:9000&public_url=http://localhost:9000/my-bucket');

// Cloudflare R2
$storage = Storage::fromDsn('s3://my-bucket?endpoint=https://<account-id>.r2.cloudflarestorage.com&public_url=https://cdn.example.com');
```

リクエストの URL は、次の形式になります。

| 条件 | 形式 | 例 |
|---|---|---|
| エンドポイントがホスト名 | 仮想ホスト | `http://my-bucket.localhost:9000/` |
| エンドポイントが IP アドレス、またはバケット名にドットが含まれる | パス | `http://127.0.0.1:9000/my-bucket/` |

ホスト名のエンドポイントでパス形式を使用する場合は、設定済みのクライアントを渡します。

```php
use AsyncAws\S3\S3Client;
use WPPack\Component\Storage\Adapter\Storage;

$storage = Storage::fromDsn('s3://my-bucket', [
    's3_client' => new S3Client([
        'endpoint' => 'http://localhost:9000',
        'pathStyleEndpoint' => true,
        'accessKeyId' => 'minioadmin',
        'accessKeySecret' => 'minioadmin',
    ]),
]);
```

## 書き込み時のメタデータ

`write()` と `writeStream()` の `$metadata` の `Content-Type` は、オブジェクトの Content-Type になります。ほかのキーは、ユーザー定義メタデータ（`x-amz-meta-*`）として保存されます。

## URL

| メソッド | 返される URL |
|---|---|
| `publicUrl()`（`public_url` あり） | `https://cdn.example.com/uploads/images/photo.jpg` |
| `publicUrl()`（`public_url` なし） | `https://my-bucket.s3.amazonaws.com/uploads/images/photo.jpg` |
| `temporaryUrl()` | GET の署名付き URL（`...?X-Amz-Signature=...`） |
| `temporaryUploadUrl()` | PUT の署名付き URL（`...?X-Amz-Signature=...`） |

署名の対象は `host` ヘッダーだけです。`temporaryUploadUrl()` に `Content-Type` と `Content-Length` を指定しても、S3 はアップロードされる内容を検証しません。検証する場合は、アップロードフォームを使用します。

## アップロードフォーム

`temporaryUploadForm()` は、署名付きの条件（POST ポリシー）を含むフォームを生成します。条件に一致しないアップロードは、S3 が拒否します。`S3StorageAdapter` だけのメソッドです。

```php
$form = $storage->temporaryUploadForm('2026/12/photo.jpg', new \DateTimeImmutable('+1 hour'), [
    'Content-Type' => 'image/jpeg',
    'content-length-range' => [1, 10 * 1024 * 1024],
]);

$form->url;    // https://my-bucket.s3.ap-northeast-1.amazonaws.com/
$form->fields; // ['key' => 'uploads/2026/12/photo.jpg', 'x-amz-algorithm' => ..., 'x-amz-credential' => ..., 'x-amz-date' => ...,
               //  'Content-Type' => 'image/jpeg', 'Policy' => ..., 'X-Amz-Signature' => ...]
```

クライアントは、`$form->fields` のすべてのフィールドと、最後にファイル本体（フィールド名 `file`）を、`multipart/form-data` で `$form->url` に POST します。

| 条件 | 違反した場合の S3 の応答 |
|---|---|
| キー（完全一致） | 403 `AccessDenied` |
| `Content-Type`（指定時、完全一致） | 403 `AccessDenied` |
| `content-length-range`（指定時） | 400 `EntityTooLarge` / `EntityTooSmall` |
| 有効期限 | 403 `AccessDenied` (Policy expired) |

- URL は、クライアントの設定（エンドポイント、パス形式、リージョン）から決定されます。
- IAM ロールなどの一時的な認証情報では、`x-amz-security-token` もフィールドに含まれます。
- 認証情報を取得できない場合は `StorageException`、`content-length-range` の範囲が不正な場合は `InvalidArgumentException` がスローされます。

## アダプタを直接作成する

```php
use AsyncAws\S3\S3Client;
use WPPack\Component\Storage\Bridge\S3\S3StorageAdapter;

$storage = new S3StorageAdapter(
    s3Client: new S3Client(['region' => 'ap-northeast-1']),
    bucket: 'my-bucket',
    prefix: 'uploads',
    publicUrl: 'https://cdn.example.com',
);
```

| パラメータ | 型 | デフォルト | 説明 |
|---|---|---|---|
| `$s3Client` | `S3Client` | — | async-aws の S3 クライアント |
| `$bucket` | `string` | — | バケット名 |
| `$prefix` | `string` | `''` | パスのプレフィックス |
| `$publicUrl` | `?string` | `null` | `publicUrl()` が返す URL のベース |
| `$credentialProvider` | `?CredentialProvider` | `null` | アップロードフォームの署名に使用する認証情報。`null` の場合は async-aws の標準の方法で取得する |

## 使用される S3 API

| メソッド | S3 API |
|---|---|
| `write()` / `writeStream()` | `PutObject` |
| `read()` / `readStream()` | `GetObject` |
| `fileExists()` / `metadata()` | `HeadObject` |
| `delete()` | `DeleteObject` |
| `deleteMultiple()` | `DeleteObjects`（1,000 件ごとに分割） |
| `copy()` | `CopyObject` |
| `move()` | `CopyObject` + `DeleteObject` |
| `createDirectory()` | `PutObject` |
| `directoryExists()` | `ListObjectsV2` |
| `deleteDirectory()` | `ListObjectsV2` + `DeleteObjects` |
| `listContents()` | `ListObjectsV2` |
| `setVisibility()` | `PutObjectAcl` |
| `publicUrl()` / `temporaryUrl()` / `temporaryUploadUrl()` / `temporaryUploadForm()` | なし（ローカルで生成） |
