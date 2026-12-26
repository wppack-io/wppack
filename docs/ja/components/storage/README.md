# Storage

[English](../../../components/storage/README.md) | 日本語

Amazon S3、Google Cloud Storage、Azure Blob Storage、ローカルのファイルを、同じ API で読み書きするコンポーネントです。保存先は DSN で切り替えることができ、コードはストレージのサービスに依存しません。

このパッケージだけでは、WordPress のアップロード先は変わりません。`wp-content/uploads/` をオブジェクトストレージに置き換える場合は、[Media の Storage 連携](../media/storage.md)を使用します。設定ファイルやログなど、ローカルのファイルだけを扱う場合は、`WP_Filesystem` を使用する [Filesystem](../filesystem/README.md) を使用します。

## 目的別の案内

| 目的 | ページ |
|---|---|
| ファイルの読み書き、URL の生成、一覧の取得、エラーの処理 | [ファイルの操作](usage.md) |
| Amazon S3、MinIO、Cloudflare R2 に接続する | [Amazon S3](s3-storage.md) |
| Azure Blob Storage に接続する | [Azure Blob Storage](azure-storage.md) |
| Google Cloud Storage に接続する | [Google Cloud Storage](gcs-storage.md) |
| `file_get_contents('s3://...')` のように PHP の関数でアクセスする | [Stream Wrapper](stream-wrapper.md) |
| 独自のアダプタを作成する、メソッドと例外を調べる | [リファレンス](reference.md) |

## インストール

```bash
composer require wppack/storage
```

オブジェクトストレージを使用する場合は、対応するパッケージもインストールします。

```bash
composer require wppack/s3-storage      # Amazon S3
composer require wppack/azure-storage   # Azure Blob Storage
composer require wppack/gcs-storage     # Google Cloud Storage
```

## 基本的な使い方

`Storage::fromDsn()` でアダプタを取得し、ファイルを読み書きします。

```php
use WPPack\Component\Storage\Adapter\Storage;

$storage = Storage::fromDsn('s3://my-bucket.s3.ap-northeast-1.amazonaws.com/uploads');

$storage->write('documents/report.pdf', $pdfContents, [
    'Content-Type' => 'application/pdf',
]);

$contents = $storage->read('documents/report.pdf');
$url = $storage->publicUrl('documents/report.pdf');
```

パスは、DSN で指定したプレフィックス（この例では `uploads`）からの相対パスです。

## 保存先の指定（DSN）

| 保存先 | DSN | パッケージ |
|---|---|---|
| ローカルファイルシステム | `local:///path/to/storage` | `wppack/storage` |
| Amazon S3 | `s3://{bucket}.s3.{region}.amazonaws.com/{prefix}` | [`wppack/s3-storage`](s3-storage.md) |
| Azure Blob Storage | `azure://{account}:{account_key}@{account}.blob.core.windows.net/{container}/{prefix}` | [`wppack/azure-storage`](azure-storage.md) |
| Google Cloud Storage | `gcs://{bucket}.storage.googleapis.com/{prefix}` | [`wppack/gcs-storage`](gcs-storage.md) |

```php
'local:///var/www/html/wp-content/uploads?public_url=https://example.com/wp-content/uploads'
's3://my-bucket.s3.ap-northeast-1.amazonaws.com/uploads'
'azure://myaccount:ACCOUNT_KEY@myaccount.blob.core.windows.net/mycontainer/uploads'
'gcs://my-bucket.storage.googleapis.com/uploads'
```

- ユーザー名、パスワード、クエリの値は URL デコードされます。`+`、`@`、`&` などを含む値は、URL エンコードして指定します。
- `public_url` は、`publicUrl()` が返す URL のベースです。`local://` で省略すると、`publicUrl()` はファイルシステムのパスを返します。
- DSN に含めない設定やクライアントのインスタンスは、`fromDsn()` の第 2 引数 `$options` で渡します。使用できるキーは、各サービスのページを参照してください。
- 書式が不正な DSN では、[DSN コンポーネント](../dsn.md)の `InvalidDsnException` がスローされます。

## テスト

`InMemoryStorageAdapter` は、ファイルをメモリに保持するテスト用のアダプタです。外部のサービスに接続せずにテストできます。

```php
use WPPack\Component\Storage\Test\InMemoryStorageAdapter;

$storage = new InMemoryStorageAdapter();

$storage->write('test.txt', 'hello world');
assert($storage->read('test.txt') === 'hello world');

$storage->delete('test.txt');
assert($storage->fileExists('test.txt') === false);
```

`temporaryUrl()` と `temporaryUploadUrl()` には対応していません（`UnsupportedOperationException`）。`setVisibility()` で設定した値は、`getVisibility()` で取得できます。
