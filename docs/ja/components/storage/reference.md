# Storage リファレンス

[English](../../../components/storage/reference.md) | 日本語

アダプタのメソッド、独自のアダプタの作成方法、例外、クラスの一覧です。

## StorageAdapterInterface

すべてのアダプタが実装するインターフェースです。使い方は[ファイルの操作](usage.md)を参照してください。

| メソッド | 戻り値 | 説明 |
|---|---|---|
| `getName()` | `string` | アダプタの名前（`s3` など） |
| `write(string $path, string $contents, array $metadata = [])` | `void` | 文字列を保存する |
| `writeStream(string $path, mixed $resource, array $metadata = [])` | `void` | ストリームの内容を保存する |
| `read(string $path)` | `string` | 内容を取得する |
| `readStream(string $path)` | `resource` | 内容をストリームで取得する |
| `delete(string $path)` | `void` | 削除する |
| `deleteMultiple(array $paths)` | `void` | 複数を削除する |
| `fileExists(string $path)` | `bool` | ファイルが存在するか |
| `createDirectory(string $path)` | `void` | ディレクトリを作成する |
| `deleteDirectory(string $path)` | `void` | ディレクトリと配下のファイルを削除する |
| `directoryExists(string $path)` | `bool` | ディレクトリが存在するか |
| `copy(string $source, string $destination)` | `void` | コピーする |
| `move(string $source, string $destination)` | `void` | 移動する |
| `metadata(string $path)` | `ObjectMetadata` | サイズ、更新日時などを取得する |
| `publicUrl(string $path)` | `string` | 公開 URL |
| `temporaryUrl(string $path, \DateTimeInterface $expiration)` | `string` | 期限付きの URL |
| `temporaryUploadUrl(string $path, \DateTimeInterface $expiration, array $options = [])` | `string` | 期限付きのアップロード URL |
| `setVisibility(string $path, Visibility $visibility)` | `void` | 公開範囲を変更する |
| `listContents(string $path = '', bool $deep = false)` | `iterable<ObjectMetadata>` | 一覧を取得する |

## Storage（ファクトリの一覧）

`Storage` は、DSN のスキームに対応するファクトリを選択し、アダプタを作成します。

| メソッド | 説明 |
|---|---|
| `Storage::fromDsn(string $dsn, array $options = [])` | インストール済みの標準のファクトリを使用する（静的メソッド） |
| `__construct(iterable $factories)` | 使用するファクトリを指定する |
| `fromString(string $dsn, array $options = [])` | DSN の文字列からアダプタを作成する |
| `create(Dsn $dsn, array $options = [])` | `Dsn` オブジェクトからアダプタを作成する |

## 独自のアダプタの作成

1. `AbstractStorageAdapter` を継承したアダプタを作成します。
2. `StorageAdapterFactoryInterface` を実装したファクトリを作成します。
3. ファクトリを `Storage` のコンストラクタに渡します。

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

`StorageException` と `UnsupportedOperationException` 以外の例外を、`StorageException` に変換する基底クラスです。元の例外は `getPrevious()` で取得できます。

次のメソッドは、サブクラスで実装します。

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

次のメソッドには、デフォルトの実装があります。必要に応じて上書きします。

| メソッド | デフォルトの動作 |
|---|---|
| `doDeleteMultiple()` | `doDelete()` を 1 件ずつ呼び出す |
| `doMove()` | コピーしてから、元のファイルを削除する |
| `doTemporaryUrl()` / `doTemporaryUploadUrl()` / `doSetVisibility()` | `UnsupportedOperationException` をスローする |

### StorageAdapterFactoryInterface

| メソッド | 戻り値 | 説明 |
|---|---|---|
| `supports(Dsn $dsn)` | `bool` | この DSN に対応するか |
| `create(Dsn $dsn, array $options = [])` | `StorageAdapterInterface` | アダプタを作成する |
| `definitions()` | `list<StorageAdapterDefinition>` | 設定画面などに表示する設定項目を返す（静的メソッド） |

`StorageAdapterDefinition` は、スキーム、ラベル、設定項目（`StorageAdapterField`）を保持します。`buildDsn()` は設定項目の値から DSN を作成し、`parseDsn()` は DSN から値を取得します。

## 例外

名前空間は `WPPack\Component\Storage\Exception` です。すべての例外が `ExceptionInterface` を実装しています。

| 例外 | 継承元 | 発生条件 |
|---|---|---|
| `StorageException` | `\RuntimeException` | 接続エラー、認証エラーなど、ストレージのエラー |
| `ObjectNotFoundException` | `StorageException` | `read()`、`readStream()`、`metadata()` でファイルが存在しない |
| `UnsupportedOperationException` | `\LogicException` | アダプタが対応していない `temporaryUrl()`、`temporaryUploadUrl()`、`setVisibility()` の呼び出し |
| `InvalidArgumentException` | `\InvalidArgumentException` | DSN にバケット名などの必須の値がない。Azure の DSN に認証情報がない |
| `UnsupportedSchemeException` | `\LogicException` | DSN のスキームに対応するファクトリがない |

## クラス

名前空間は `WPPack\Component\Storage` です。

| クラス | パッケージ | 説明 |
|---|---|---|
| `Adapter\Storage` | `wppack/storage` | DSN からアダプタを作成する |
| `Adapter\StorageAdapterInterface` | `wppack/storage` | アダプタのインターフェース |
| `Adapter\AbstractStorageAdapter` | `wppack/storage` | アダプタの基底クラス |
| `Adapter\StorageAdapterFactoryInterface` | `wppack/storage` | ファクトリのインターフェース |
| `Adapter\StorageAdapterDefinition` | `wppack/storage` | アダプタの設定項目 |
| `Adapter\StorageAdapterField` | `wppack/storage` | 1 つの設定項目 |
| `Adapter\LocalStorageAdapter` | `wppack/storage` | ローカルファイルシステムのアダプタ |
| `Adapter\LocalStorageAdapterFactory` | `wppack/storage` | ローカルファイルシステムのファクトリ |
| `ObjectMetadata` | `wppack/storage` | ファイルのメタデータ |
| `Visibility` | `wppack/storage` | 公開範囲の enum（`PUBLIC`、`PRIVATE`） |
| `StreamWrapper\StorageStreamWrapper` | `wppack/storage` | PHP の stream wrapper |
| `StreamWrapper\StatCache` | `wppack/storage` | stat のキャッシュ |
| `Test\InMemoryStorageAdapter` | `wppack/storage` | テスト用のアダプタ |
| `Bridge\S3\S3StorageAdapter` | `wppack/s3-storage` | S3 のアダプタ |
| `Bridge\S3\S3StorageAdapterFactory` | `wppack/s3-storage` | S3 のファクトリ |
| `Bridge\S3\S3PresignedPost` | `wppack/s3-storage` | アップロードフォームの URL とフィールド |
| `Bridge\Azure\AzureStorageAdapter` | `wppack/azure-storage` | Azure Blob Storage のアダプタ |
| `Bridge\Azure\AzureStorageAdapterFactory` | `wppack/azure-storage` | Azure Blob Storage のファクトリ |
| `Bridge\Azure\AzureBlobClientInterface` | `wppack/azure-storage` | Azure Blob のクライアントのインターフェース |
| `Bridge\Azure\AzureBlobClient` | `wppack/azure-storage` | Azure SDK を使用するクライアント |
| `Bridge\Gcs\GcsStorageAdapter` | `wppack/gcs-storage` | GCS のアダプタ |
| `Bridge\Gcs\GcsStorageAdapterFactory` | `wppack/gcs-storage` | GCS のファクトリ |
