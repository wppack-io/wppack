# S3 Storage

[English](../../../components/storage/s3-storage.md) | 日本語

**パッケージ:** `wppack/s3-storage`
**名前空間:** `WPPack\Component\Storage\Bridge\S3\`
**Category:** Data

[Storage コンポーネント](./README.md) の Amazon S3 アダプタです。`async-aws/s3` を利用して S3 互換のオブジェクトストレージにアクセスします。

## インストール

```bash
composer require wppack/s3-storage
```

## DSN 形式

S3 の仮想ホスト形式の URL をそのまま DSN として使えます:

```
s3://{bucket}.s3.{region}.amazonaws.com/{prefix}
```

```php
// デフォルト認証（IAM ロール、環境変数等）
's3://my-bucket.s3.ap-northeast-1.amazonaws.com/uploads'

// 明示的な認証情報
's3://ACCESS_KEY:SECRET_KEY@my-bucket.s3.us-east-1.amazonaws.com'

// 公開 URL 付き
's3://my-bucket.s3.ap-northeast-1.amazonaws.com/uploads?public_url=https://cdn.example.com'

// カスタムエンドポイント（MinIO, LocalStack 等）
's3://my-bucket?endpoint=http://localhost:9000'
```

### ホスト形式

| 形式 | 例 | 説明 |
|------|------|------|
| 仮想ホスト（リージョンあり） | `my-bucket.s3.ap-northeast-1.amazonaws.com` | バケット名・リージョンを自動抽出 |
| 仮想ホスト（リージョンなし） | `my-bucket.s3.amazonaws.com` | バケット名を自動抽出、リージョンは SDK が決める（環境変数、プロファイル、なければ `us-east-1`） |
| プレーンホスト | `my-bucket` | ホスト = バケット名（カスタムエンドポイント向け） |

### クエリオプション

| オプション | 説明 | 例 |
|-----------|------|------|
| `public_url` | 公開ベース URL（`publicUrl()` で使用） | `https://cdn.example.com` |
| `endpoint` | カスタムエンドポイント（MinIO, R2 等） | `http://localhost:9000` |
| `region` | リージョン（プレーンホスト時だけ有効） | `ap-northeast-1` |

アクセスキーとシークレットキーは URL デコードされます。`+` や `@` を含む値は URL エンコードして書きます。

### `$options`

`Storage::fromDsn()` の第 2 引数では、次のキーを使えます。`region` は DSN より優先され、ほかのキーは DSN に値がないときに使われます。

| キー | 説明 |
|------|------|
| `s3_client` | 使用する `S3Client` のインスタンス。指定すると、認証情報・リージョン・エンドポイントの設定はクライアントには反映されない |
| `region` | リージョン |
| `endpoint` | カスタムエンドポイント |
| `access_key` / `secret_key` | 認証情報（両方が必要） |
| `bucket` | バケット名（DSN にホストがないとき） |
| `prefix` | パスプレフィックス（DSN にパスがないとき） |
| `public_url` | 公開ベース URL |

## 使い方

### DSN 経由

```php
use WPPack\Component\Storage\Adapter\Storage;

$adapter = Storage::fromDsn('s3://my-bucket.s3.ap-northeast-1.amazonaws.com/uploads');

$adapter->write('images/photo.jpg', $contents, ['Content-Type' => 'image/jpeg']);
$url = $adapter->publicUrl('images/photo.jpg');
```

### 直接インスタンス化

```php
use AsyncAws\S3\S3Client;
use WPPack\Component\Storage\Bridge\S3\S3StorageAdapter;

$s3Client = new S3Client(['region' => 'ap-northeast-1']);

$adapter = new S3StorageAdapter(
    s3Client: $s3Client,
    bucket: 'my-bucket',
    prefix: 'uploads',
    publicUrl: 'https://cdn.example.com',
);
```

## コンストラクタパラメータ

| パラメータ | 型 | 説明 |
|-----------|------|------|
| `$s3Client` | `S3Client` | async-aws S3 クライアント |
| `$bucket` | `string` | バケット名 |
| `$prefix` | `string` | パスプレフィックス（デフォルト: `''`） |
| `$publicUrl` | `?string` | 公開ベース URL（デフォルト: `null`） |
| `$credentialProvider` | `?CredentialProvider` | アップロードフォームの署名に使う認証情報（デフォルト: async-aws のデフォルトチェーン） |

## 書き込み時のメタデータ

`write()` / `writeStream()` の `$metadata` の `Content-Type` は、オブジェクトの Content-Type になります。ほかのキーは、S3 のユーザー定義メタデータ（`x-amz-meta-*`）として保存されます。

## URL 生成

### 公開 URL

```php
// 公開 URL が設定されている場合
$adapter = new S3StorageAdapter($s3Client, 'my-bucket', 'uploads', 'https://cdn.example.com');
$adapter->publicUrl('images/photo.jpg');
// => 'https://cdn.example.com/uploads/images/photo.jpg'

// 公開 URL なしの場合（S3 直接 URL）
$adapter = new S3StorageAdapter($s3Client, 'my-bucket', 'uploads');
$adapter->publicUrl('images/photo.jpg');
// => 'https://my-bucket.s3.amazonaws.com/uploads/images/photo.jpg'
```

公開 URL がない場合は、カスタムエンドポイントやリージョンの設定にかかわらず、この形式の URL を返します。MinIO や R2 では `public_url` を指定してください。

### 署名付き一時 URL

S3 のプリサイン URL を生成します。プライベートオブジェクトへの一時的なアクセスに使用します。

```php
$url = $adapter->temporaryUrl('private/document.pdf', new \DateTimeImmutable('+1 hour'));
// => 'https://my-bucket.s3.ap-northeast-1.amazonaws.com/uploads/private/document.pdf?...&X-Amz-Signature=...'
```

### 署名付き一時アップロード URL

S3 の PUT プリサイン URL を生成します。クライアントからサーバーを経由せずに直接 S3 にファイルをアップロードする場合に使用します。

```php
$url = $adapter->temporaryUploadUrl('uploads/photo.jpg', new \DateTimeImmutable('+1 hour'), [
    'Content-Type' => 'image/jpeg',
    'Content-Length' => 1024000,
]);
// => 'https://my-bucket.s3.ap-northeast-1.amazonaws.com/uploads/uploads/photo.jpg?...&X-Amz-Signature=...'
```

async-aws のプリサイン URL が署名するのは `host` ヘッダーだけです。`$options` の `Content-Type` と `Content-Length` は URL に含まれず、S3 はアップロードされる内容の Content-Type やサイズを検証しません。それらを S3 に検証させるには、次のアップロードフォームを使います。

### 署名付きアップロードフォーム（POST ポリシー）

`temporaryUploadForm()` は S3 の POST Object 用に、SigV4 で署名したポリシー付きのフォームを生成します（`S3StorageAdapter` 固有のメソッド）。S3 はアップロード時にポリシーの条件を検証し、条件に合わないアップロードを拒否します。

```php
$form = $adapter->temporaryUploadForm('2026/12/photo.jpg', new \DateTimeImmutable('+1 hour'), [
    'Content-Type' => 'image/jpeg',
    'content-length-range' => [1, 10 * 1024 * 1024],
]);

$form->url;    // => 'https://my-bucket.s3.ap-northeast-1.amazonaws.com/'
$form->fields; // => ['key' => 'uploads/2026/12/photo.jpg', 'Content-Type' => 'image/jpeg', 'x-amz-credential' => ..., 'Policy' => ..., 'X-Amz-Signature' => ...]
```

クライアントは `$form->fields` のすべてのフィールドと、最後にファイル本体（フィールド名 `file`）を `multipart/form-data` で `$form->url` へ POST します。

| 条件 | 違反時の S3 の応答 |
|------|------------------|
| キー（完全一致） | 403 `AccessDenied` |
| `Content-Type`（完全一致、指定時） | 403 `AccessDenied` |
| `content-length-range`（指定時） | 400 `EntityTooLarge` / `EntityTooSmall` |
| 有効期限 | 403 `AccessDenied`（Policy expired） |

URL はクライアントの設定（カスタムエンドポイント、パススタイル、リージョン）から決まります。一時的な認証情報（IAM ロール）の場合は `x-amz-security-token` もフィールドとポリシーに含まれます。認証情報が得られない場合は `StorageException`、`content-length-range` の範囲が不正な場合は `InvalidArgumentException` を投げます。

## 公開範囲

`setVisibility()` は `PutObjectAcl` でオブジェクトの ACL を変更します。`Visibility::PUBLIC` は `public-read`、`Visibility::PRIVATE` は `private` です。

## パスプレフィックス

`prefix` を指定すると、すべての操作が自動的にプレフィックス付きのパスで行われます。DSN のパス部分がプレフィックスになります。

```php
// /uploads がプレフィックスになる
$adapter = Storage::fromDsn('s3://my-bucket.s3.ap-northeast-1.amazonaws.com/uploads');

$adapter->write('2024/01/photo.jpg', $contents);
// 実際の S3 キー: 'uploads/2024/01/photo.jpg'

$adapter->read('2024/01/photo.jpg');
// 実際の S3 キー: 'uploads/2024/01/photo.jpg'

$adapter->listContents('2024/01/');
// 実際のプレフィックス: 'uploads/2024/01/'
// 返却されるパスからはプレフィックスが除去される
```

## バッチ削除

`deleteMultiple()` は S3 の `DeleteObjects` API を使用してバッチ削除を行います。1 リクエストあたり最大 1,000 オブジェクトを処理し、それを超える場合は自動的に分割されます。

```php
$adapter->deleteMultiple(['old-1.txt', 'old-2.txt', 'old-3.txt']);
```

## S3 互換ストレージ

カスタムエンドポイントを指定することで、S3 互換のオブジェクトストレージ（MinIO, Cloudflare R2 等）でも利用できます。

```php
// MinIO
$adapter = Storage::fromDsn('s3://minioadmin:minioadmin@my-bucket?endpoint=http://localhost:9000');

// Cloudflare R2
$adapter = Storage::fromDsn('s3://my-bucket?endpoint=https://<account-id>.r2.cloudflarestorage.com');
```

URL は仮想ホスト形式（`http://my-bucket.localhost:9000/`）になります。エンドポイントのホストが IP アドレスの場合（例: `http://127.0.0.1:9000`）と、バケット名にドットが含まれる場合はパススタイル（`http://127.0.0.1:9000/my-bucket/`）になります。ホスト名のエンドポイントでパススタイルを使うには、設定済みのクライアントを渡します。

```php
use AsyncAws\S3\S3Client;

$adapter = Storage::fromDsn('s3://my-bucket', [
    's3_client' => new S3Client([
        'endpoint' => 'http://localhost:9000',
        'pathStyleEndpoint' => true,
        'accessKeyId' => 'minioadmin',
        'accessKeySecret' => 'minioadmin',
    ]),
]);
```

## S3 API マッピング

| StorageAdapterInterface | S3 API |
|------------------------|--------|
| `write()` / `writeStream()` | `PutObject` |
| `read()` / `readStream()` | `GetObject` |
| `delete()` | `DeleteObject` |
| `deleteMultiple()` | `DeleteObjects` |
| `fileExists()` | `HeadObject` |
| `directoryExists()` | `ListObjectsV2`（prefix 存在判定） |
| `createDirectory()` | `PutObject`（空マーカー） |
| `deleteDirectory()` | `ListObjectsV2` + `DeleteObjects` |
| `copy()` | `CopyObject` |
| `move()` | `CopyObject` + `DeleteObject` |
| `metadata()` | `HeadObject` |
| `publicUrl()` | URL 構築（API 呼び出しなし） |
| `temporaryUrl()` | プリサイン URL 生成（GET） |
| `temporaryUploadUrl()` | プリサイン URL 生成（PUT） |
| `temporaryUploadForm()` | POST ポリシーの生成と署名（S3 API の呼び出しなし） |
| `setVisibility()` | `PutObjectAcl` |
| `listContents()` | `ListObjectsV2`（ページネーション対応） |

## 内部メソッドマッピング

| 内部メソッド | 説明 |
|-------------|------|
| `prefixPath(string $path)` | パスにプレフィックスを付与 |
| `stripPath(string $path)` | パスからプレフィックスを除去 |

## 例外処理

S3 固有のエラーは `AbstractStorageAdapter` の `execute()` ラッパーにより `StorageException` に変換されます。`read()` / `readStream()` / `metadata()` でオブジェクトが存在しない場合は、`ObjectNotFoundException` になります。

```php
use WPPack\Component\Storage\Exception\ObjectNotFoundException;
use WPPack\Component\Storage\Exception\StorageException;

try {
    $contents = $adapter->read('nonexistent.txt');
} catch (ObjectNotFoundException $e) {
    // オブジェクトが存在しない
} catch (StorageException $e) {
    // 接続エラー、認証エラー等
}
```

## 依存関係

- `wppack/storage` — Storage コアパッケージ
- `wppack/dsn` — DSN のパース
- `async-aws/s3` — AWS S3 SDK
