# Storage コンポーネント

[English](../../../components/storage/README.md) | 日本語

**パッケージ:** `wppack/storage`
**名前空間:** `WPPack\Component\Storage\`
**Category:** Data

WordPress のアップロードストレージ（`wp-content/uploads/`）を S3・GCS・Azure Blob 等のオブジェクトストレージに差し替えるための抽象化レイヤーです。Cache / Mailer と同じ Adapter / Bridge パターンを採用し、コアパッケージはストレージプロバイダに依存しません。

## Filesystem コンポーネントとの違い

| | Storage | Filesystem |
|---|---------|------------|
| **対象** | オブジェクトストレージ（S3, GCS, Azure Blob 等） | ローカルファイルシステム |
| **概念モデル** | 汎用ストレージ抽象化 | ディレクトリ階層・パーミッション |
| **API** | `write` / `read` / `delete` / `publicUrl` / `temporaryUrl` / `temporaryUploadUrl` / `setVisibility` | `get_contents` / `put_contents` / `mkdir` / `chmod` |
| **WordPress API** | なし（独自抽象化） | `WP_Filesystem_Base` ラッパー |
| **ユースケース** | メディアファイル、アップロード、アセット配信 | ローカル設定ファイル、テンプレート、ログ |

**使い分けの指針:**
- メディアファイルを S3 等に保存したい → **Storage**
- ローカルファイルの読み書き → **Filesystem**

## インストール

```bash
composer require wppack/storage
```

バックエンドごとの Bridge パッケージ:

```bash
composer require wppack/s3-storage      # Amazon S3
composer require wppack/azure-storage   # Azure Blob Storage
composer require wppack/gcs-storage     # Google Cloud Storage
```

## 基本コンセプト

### Before（S3 直接利用）

```php
// 従来 — async-aws/s3 を直接利用、プロバイダに強く依存
$s3Client = new S3Client(['region' => 'ap-northeast-1']);
$s3Client->putObject(new PutObjectRequest([
    'Bucket' => 'my-bucket',
    'Key' => 'uploads/2024/01/photo.jpg',
    'Body' => $contents,
    'ContentType' => 'image/jpeg',
]));
```

### After（WPPack Storage）

```php
use WPPack\Component\Storage\Adapter\Storage;

// DSN は S3 の実際の URL 形式をそのまま利用
$adapter = Storage::fromDsn('s3://my-bucket.s3.ap-northeast-1.amazonaws.com/uploads');

// プロバイダ非依存の API
$adapter->write('2024/01/photo.jpg', $contents, ['Content-Type' => 'image/jpeg']);
```

## StorageAdapterInterface

ストレージ操作のコントラクト。すべてのアダプタ（S3, GCS, Azure 等）がこのインターフェースを実装します。

```php
interface StorageAdapterInterface
{
    public function getName(): string;

    // 書き込み
    public function write(string $path, string $contents, array $metadata = []): void;
    public function writeStream(string $path, mixed $resource, array $metadata = []): void;

    // 読み取り
    public function read(string $path): string;           // ObjectNotFoundException
    public function readStream(string $path): mixed;      // ObjectNotFoundException

    // 削除
    public function delete(string $path): void;
    public function deleteMultiple(array $paths): void;

    // ファイル存在確認
    public function fileExists(string $path): bool;

    // ディレクトリ操作
    public function directoryExists(string $path): bool;
    public function createDirectory(string $path): void;
    public function deleteDirectory(string $path): void;

    // コピー / 移動
    public function copy(string $source, string $destination): void;
    public function move(string $source, string $destination): void;

    // メタデータ
    public function metadata(string $path): ObjectMetadata;  // ObjectNotFoundException

    // URL
    public function publicUrl(string $path): string;
    public function temporaryUrl(string $path, \DateTimeInterface $expiration): string;  // UnsupportedOperationException
    public function temporaryUploadUrl(string $path, \DateTimeInterface $expiration, array $options = []): string;  // UnsupportedOperationException

    // 公開範囲
    public function setVisibility(string $path, Visibility $visibility): void;  // UnsupportedOperationException

    // 一覧
    /** @return iterable<ObjectMetadata> */
    public function listContents(string $path = '', bool $deep = false): iterable;
}
```

## 基本操作

### ファイルの保存と取得

```php
use WPPack\Component\Storage\Adapter\Storage;

$adapter = Storage::fromDsn('s3://my-bucket.s3.ap-northeast-1.amazonaws.com');

// コンテンツを直接保存
$adapter->write('documents/report.pdf', $pdfContents, [
    'Content-Type' => 'application/pdf',
]);

// コンテンツを取得
$contents = $adapter->read('documents/report.pdf');
```

### ストリーム操作（大ファイル）

```php
// ストリームで保存（メモリ効率が良い）
$stream = fopen('/path/to/large-video.mp4', 'r');
$adapter->writeStream('videos/large-video.mp4', $stream, [
    'Content-Type' => 'video/mp4',
]);

// ストリームで取得
$stream = $adapter->readStream('videos/large-video.mp4');
// $stream を直接レスポンスに渡す等
```

### 存在確認とメタデータ

```php
if ($adapter->fileExists('images/photo.jpg')) {
    $metadata = $adapter->metadata('images/photo.jpg');
    echo $metadata->size;         // バイト数
    echo $metadata->mimeType;     // 'image/jpeg'
    echo $metadata->lastModified?->format(\DATE_ATOM); // DateTimeImmutable
}
```

`ObjectMetadata` のプロパティは `path`、`size`、`lastModified`、`mimeType`、`isDirectory` です。`size`、`lastModified`、`mimeType` は `null` のことがあります。

### URL 生成

```php
// 公開 URL（CDN URL が設定されていればそちらを返す）
$publicUrl = $adapter->publicUrl('images/photo.jpg');

// 署名付き一時 URL（有効期限付き）
$signedUrl = $adapter->temporaryUrl('private/document.pdf', new \DateTimeImmutable('+1 hour'));

// 署名付き一時アップロード URL（クライアントからの直接アップロード用）
$uploadUrl = $adapter->temporaryUploadUrl('uploads/photo.jpg', new \DateTimeImmutable('+1 hour'), [
    'Content-Type' => 'image/jpeg',
    'Content-Length' => 1024000,
]);
```

`temporaryUploadUrl()` の `$options` の扱いはアダプタによって異なります。どの値が実際に検証されるかは、各 Bridge のページを参照してください。

### 公開範囲

```php
use WPPack\Component\Storage\Visibility;

$adapter->setVisibility('images/photo.jpg', Visibility::PRIVATE);
$adapter->setVisibility('images/photo.jpg', Visibility::PUBLIC);
```

| アダプタ | 動作 |
|---------|------|
| S3 | オブジェクトの ACL を `public-read` / `private` に変更 |
| GCS | 定義済み ACL `publicRead` / `private` を適用 |
| Azure | 非対応（`UnsupportedOperationException`） |
| ローカル | 何もしない |

### コピー・移動・削除

```php
$adapter->copy('source.txt', 'backup/source.txt');
$adapter->move('temp/upload.jpg', 'images/photo.jpg');
$adapter->delete('temp/upload.jpg');
$adapter->deleteMultiple(['old-1.txt', 'old-2.txt', 'old-3.txt']);
```

存在しないオブジェクトを `delete()` した場合、S3 とローカルでは何も起きません。Azure と GCS では `StorageException` になります。

### ディレクトリ操作

```php
// ディレクトリの存在確認
if ($adapter->directoryExists('uploads/2024/01')) {
    // ディレクトリが存在する
}

// ディレクトリの作成
$adapter->createDirectory('uploads/2024/02');

// ディレクトリの削除
$adapter->deleteDirectory('uploads/old');
```

> [!NOTE]
> ディレクトリ操作の実際の動作はアダプタ依存です。オブジェクトストレージ（S3, GCS 等）ではディレクトリは仮想的な概念であり、`createDirectory()` は空のプレフィックスマーカーを作成し、`deleteDirectory()` はプレフィックス配下の全オブジェクトを削除します。`directoryExists()` は指定プレフィックスにオブジェクトが存在するかで判定します。ローカルファイルシステムアダプタでは実際のディレクトリ操作を行います。

### 一覧取得

```php
// 直下のオブジェクトのみ（非再帰）
foreach ($adapter->listContents('uploads/2024/') as $object) {
    if ($object->isDirectory) {
        continue;           // 例: 'uploads/2024/01/'
    }

    echo $object->path;     // 'uploads/2024/photo.jpg'
    echo $object->size;     // 1234567
}

// 再帰的に全オブジェクトを列挙
foreach ($adapter->listContents('uploads/2024/', deep: true) as $object) {
    echo $object->path;     // 'uploads/2024/01/photo.jpg'
}
```

ディレクトリを指定するときは、パスの末尾に `/` を付けます。S3・Azure・GCS のアダプタはパスをそのままプレフィックスとして検索するため、`uploads/2024` は `uploads/2024-old/` にも一致します。

非再帰の一覧では、サブディレクトリが `isDirectory` が `true` の項目として返ります。ただし GCS アダプタはサブディレクトリを返しません。

> [!NOTE]
> 一覧は遅延評価です。S3・Azure・GCS では、`foreach` の途中で起きたエラーは `StorageException` に変換されず、プロバイダの SDK の例外のまま投げられます。

## アダプタアーキテクチャ

Cache / Mailer コンポーネントと同じ **Adapter / Bridge パターン** を採用しています。

### 全体構成

```
wppack/storage（コア）
├── Adapter/
│   ├── StorageAdapterInterface      ← ストレージコントラクト
│   ├── AbstractStorageAdapter       ← テンプレートメソッド基底クラス
│   ├── StorageAdapterFactoryInterface ← ファクトリコントラクト
│   ├── StorageAdapterDefinition     ← アダプタの設定項目の定義
│   ├── StorageAdapterField          ← 設定項目 1 つの定義
│   ├── LocalStorageAdapter           ← ローカルファイルシステムアダプタ
│   ├── LocalStorageAdapterFactory   ← ローカルファクトリ
│   └── Storage                      ← ファクトリレジストリ（DSN → アダプタ）
├── ObjectMetadata                   ← メタデータ VO
├── Visibility                       ← 公開範囲の enum
├── Exception/
├── StreamWrapper/
│   ├── StorageStreamWrapper         ← PHP stream wrapper
│   └── StatCache                    ← stat キャッシュ
└── Test/
    └── InMemoryStorageAdapter       ← テスト用アダプタ

wppack/s3-storage（Bridge）
├── S3StorageAdapter                 ← AbstractStorageAdapter 実装
├── S3PresignedPost                  ← 署名付きアップロードフォーム
└── S3StorageAdapterFactory          ← StorageAdapterFactoryInterface 実装

wppack/azure-storage（Bridge）
├── AzureStorageAdapter              ← AbstractStorageAdapter 実装
├── AzureBlobClientInterface         ← Azure Blob クライアントのコントラクト
├── AzureBlobClient                  ← Azure SDK を使うクライアント
└── AzureStorageAdapterFactory       ← StorageAdapterFactoryInterface 実装

wppack/gcs-storage（Bridge）
├── GcsStorageAdapter                ← AbstractStorageAdapter 実装
└── GcsStorageAdapterFactory         ← StorageAdapterFactoryInterface 実装
```

### AbstractStorageAdapter

テンプレートメソッドパターンの基底クラス。`execute()` ラッパーで、`StorageException` と `UnsupportedOperationException` 以外の例外を `StorageException` に変換します。元の例外は `getPrevious()` で取得できます。

```php
abstract class AbstractStorageAdapter implements StorageAdapterInterface
{
    // サブクラスはこれらを実装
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

    // デフォルト実装あり（オーバーライド可）
    protected function doDeleteMultiple(array $paths): void { /* 各パスを doDelete */ }
    protected function doMove(string $source, string $destination): void { /* copy + delete */ }
    protected function doTemporaryUrl(...): string { throw UnsupportedOperationException; }
    protected function doTemporaryUploadUrl(...): string { throw UnsupportedOperationException; }
    protected function doSetVisibility(...): void { throw UnsupportedOperationException; }
}
```

### DSN 形式

各プロバイダの URL 形式をそのまま DSN として使えます:

```
local:///path/to/storage
s3://{bucket}.s3.{region}.amazonaws.com/{prefix}
azure://{account}:{account_key}@{account}.blob.core.windows.net/{container}/{prefix}
gcs://{bucket}.storage.googleapis.com/{prefix}
```

```php
// ローカルファイルシステム
'local:///var/www/html/wp-content/uploads'

// Amazon S3
's3://my-bucket.s3.ap-northeast-1.amazonaws.com/uploads'

// Azure Blob Storage
'azure://myaccount:ACCOUNT_KEY@myaccount.blob.core.windows.net/mycontainer/uploads'

// Google Cloud Storage
'gcs://my-bucket.storage.googleapis.com/uploads'
```

DSN のパースには [DSN コンポーネント](../dsn.md)の `Dsn` を使います。ユーザー名・パスワード・クエリの値は URL デコードされるため、`+`、`@`、`&` などを含む値は URL エンコードして書きます。

`local://` は公開ベース URL をクエリ `public_url` で受け取ります。指定しない場合、`publicUrl()` はファイルシステムのパスを返します。`..` を含むパスは `StorageException` になります。

### Storage（レジストリ）

```php
use WPPack\Component\Storage\Adapter\LocalStorageAdapterFactory;
use WPPack\Component\Storage\Adapter\Storage;
use WPPack\Component\Storage\Bridge\S3\S3StorageAdapterFactory;

// 1. 静的メソッド（FACTORY_CLASSES から自動検出）
$adapter = Storage::fromDsn('local:///var/www/uploads');
$adapter = Storage::fromDsn('s3://my-bucket.s3.ap-northeast-1.amazonaws.com/uploads');

// 2. コンストラクタ注入（カスタムファクトリを追加可能）
$storage = new Storage([
    new LocalStorageAdapterFactory(),
    new S3StorageAdapterFactory(),
    new MyCustomStorageAdapterFactory(),
]);
$adapter = $storage->fromString('custom://...');
```

`fromDsn()` / `fromString()` の第 2 引数 `$options` には、DSN に書かない設定やクライアントのインスタンスを渡せます。使えるキーは各 Bridge のページを参照してください。

### カスタムファクトリ

`StorageAdapterFactoryInterface` を実装します。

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

`definitions()` は、設定画面などで使うアダプタの設定項目を返します。`StorageAdapterDefinition` はスキーム、ラベル、`StorageAdapterField` のリストを持ち、`buildDsn()` で項目の値から DSN を組み立て、`parseDsn()` で DSN から値を読み戻します。

## テスト

### InMemoryStorageAdapter

テスト用のインメモリ実装。`StorageAdapterInterface` を完全に実装しており、ユニットテストで外部サービスに依存せずに利用できます。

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
> `InMemoryStorageAdapter` は `temporaryUrl()` / `temporaryUploadUrl()` をサポートしません（`UnsupportedOperationException` をスロー）。`setVisibility()` で設定した値は `getVisibility()` で確認できます。

## 例外設計

```
ExceptionInterface                   extends \Throwable
├── StorageException                 extends \RuntimeException
│   └── ObjectNotFoundException      extends StorageException
├── UnsupportedOperationException    extends \LogicException
├── InvalidArgumentException         extends \InvalidArgumentException
└── UnsupportedSchemeException       extends \LogicException
```

| 例外 | 発生条件 |
|------|---------|
| `ObjectNotFoundException` | `read()` / `readStream()` / `metadata()` で対象が存在しない |
| `StorageException` | プロバイダ固有のエラー（接続失敗、認証エラー等） |
| `UnsupportedOperationException` | `temporaryUrl()` / `temporaryUploadUrl()` / `setVisibility()` を非対応アダプタで呼び出した |
| `InvalidArgumentException` | DSN からバケット名などの必須の値を決められない、または Azure の DSN に認証情報がない |
| `UnsupportedSchemeException` | DSN のスキームに対応するファクトリが見つからない |

DSN の書式が不正な場合は、DSN コンポーネントの `WPPack\Component\Dsn\Exception\InvalidDsnException` が投げられます。

## 対応バックエンド

| バックエンド | Bridge パッケージ | スキーム | 依存 |
|------------|-----------------|---------|------|
| ローカルファイルシステム | `wppack/storage`（コア） | `local://` | なし |
| Amazon S3 | [`wppack/s3-storage`](s3-storage.md) | `s3://` | `async-aws/s3` |
| Azure Blob Storage | [`wppack/azure-storage`](azure-storage.md) | `azure://` | `azure-oss/storage` |
| Google Cloud Storage | [`wppack/gcs-storage`](gcs-storage.md) | `gcs://` | `google/cloud-storage` |

## 主要クラス一覧

| クラス | パッケージ | 説明 |
|-------|-----------|------|
| `Adapter\StorageAdapterInterface` | wppack/storage | ストレージコントラクト |
| `Adapter\AbstractStorageAdapter` | wppack/storage | テンプレートメソッド基底（例外統一） |
| `Adapter\StorageAdapterFactoryInterface` | wppack/storage | ファクトリコントラクト |
| `Adapter\LocalStorageAdapter` | wppack/storage | ローカルファイルシステムアダプタ |
| `Adapter\LocalStorageAdapterFactory` | wppack/storage | ローカルファクトリ |
| `Adapter\Storage` | wppack/storage | ファクトリレジストリ（DSN → アダプタ） |
| `Adapter\StorageAdapterDefinition` | wppack/storage | アダプタの設定項目の定義（DSN の組み立てと読み戻し） |
| `Adapter\StorageAdapterField` | wppack/storage | 設定項目 1 つの定義 |
| `ObjectMetadata` | wppack/storage | メタデータ Value Object |
| `Visibility` | wppack/storage | 公開範囲の enum（`PUBLIC` / `PRIVATE`） |
| `Test\InMemoryStorageAdapter` | wppack/storage | テスト用インメモリ実装 |
| `Bridge\S3\S3StorageAdapter` | wppack/s3-storage | S3 アダプタ |
| `Bridge\S3\S3StorageAdapterFactory` | wppack/s3-storage | S3 ファクトリ |
| `Bridge\S3\S3PresignedPost` | wppack/s3-storage | 署名付きアップロードフォームの URL とフィールド |
| `Bridge\Azure\AzureStorageAdapter` | wppack/azure-storage | Azure Blob アダプタ |
| `Bridge\Azure\AzureStorageAdapterFactory` | wppack/azure-storage | Azure Blob ファクトリ |
| `Bridge\Azure\AzureBlobClientInterface` | wppack/azure-storage | Azure Blob クライアントのコントラクト |
| `Bridge\Azure\AzureBlobClient` | wppack/azure-storage | Azure SDK を使うクライアント |
| `Bridge\Gcs\GcsStorageAdapter` | wppack/gcs-storage | GCS アダプタ |
| `Bridge\Gcs\GcsStorageAdapterFactory` | wppack/gcs-storage | GCS ファクトリ |
| `StreamWrapper\StorageStreamWrapper` | wppack/storage | PHP stream wrapper (`stream_wrapper_register`) |
| `StreamWrapper\StatCache` | wppack/storage | URL stat キャッシュ |

## Stream Wrapper

`StorageStreamWrapper` は PHP の `stream_wrapper_register` を使い、`StorageAdapterInterface` を介したオブジェクトストレージへのアクセスを PHP 標準ファイル関数（`file_exists`, `file_get_contents`, `fopen` 等）から透過的に行えるようにします。

```php
use WPPack\Component\Storage\Adapter\Storage;
use WPPack\Component\Storage\StreamWrapper\StorageStreamWrapper;

$adapter = Storage::fromDsn('s3://my-bucket.s3.ap-northeast-1.amazonaws.com/uploads');
StorageStreamWrapper::register('s3', $adapter);

// PHP 標準関数がそのまま使える
file_put_contents('s3://path/to/file.txt', 'Hello, World!');
$contents = file_get_contents('s3://path/to/file.txt');
```

詳細は [Stream Wrapper ドキュメント](stream-wrapper.md) を参照してください。

## 依存関係

### 必須
- `wppack/dsn` — DSN のパース
- `wppack/mime` — ローカルアダプタと stream wrapper の MIME タイプ判定

### Bridge パッケージ利用時
- Amazon S3: `wppack/s3-storage`（`async-aws/s3` が必要。[詳細](s3-storage.md)）
- Azure Blob Storage: `wppack/azure-storage`（`azure-oss/storage` が必要。[詳細](azure-storage.md)）
- Google Cloud Storage: `wppack/gcs-storage`（`google/cloud-storage` が必要。[詳細](gcs-storage.md)）
