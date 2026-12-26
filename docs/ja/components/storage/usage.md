# ファイルの操作

[English](../../../components/storage/usage.md) | 日本語

すべてのアダプタに共通する操作を説明します。以下の `$storage` は、`Storage::fromDsn()` で取得したアダプタです。

## 読み書き

```php
$storage->write('documents/report.pdf', $pdfContents, [
    'Content-Type' => 'application/pdf',
]);

$contents = $storage->read('documents/report.pdf');
```

第 3 引数はメタデータです。`Content-Type` 以外のキーの扱いは、[S3](s3-storage.md#書き込み時のメタデータ)、[Azure](azure-storage.md#書き込み時のメタデータ)、[GCS](gcs-storage.md#書き込み時のメタデータ)で異なります。

### 大きなファイル

ストリームで読み書きすると、ファイル全体を文字列としてメモリに保持しません。

```php
$stream = fopen('/path/to/large-video.mp4', 'r');
$storage->writeStream('videos/large-video.mp4', $stream, [
    'Content-Type' => 'video/mp4',
]);

$stream = $storage->readStream('videos/large-video.mp4');
```

## 存在の確認とメタデータ

```php
if ($storage->fileExists('images/photo.jpg')) {
    $metadata = $storage->metadata('images/photo.jpg');

    echo $metadata->size;                                // バイト数
    echo $metadata->mimeType;                            // image/jpeg
    echo $metadata->lastModified?->format(\DATE_ATOM);   // DateTimeImmutable
}
```

`ObjectMetadata` のプロパティは `path`、`size`、`lastModified`、`mimeType`、`isDirectory` です。`size`、`lastModified`、`mimeType` は `null` の場合があります。

## URL の生成

```php
// 公開 URL
$url = $storage->publicUrl('images/photo.jpg');

// 期限付きの URL（非公開のファイルの表示用）
$url = $storage->temporaryUrl('private/document.pdf', new \DateTimeImmutable('+1 hour'));

// 期限付きのアップロード URL（ブラウザなどから直接アップロードする場合）
$url = $storage->temporaryUploadUrl('images/photo.jpg', new \DateTimeImmutable('+1 hour'), [
    'Content-Type' => 'image/jpeg',
    'Content-Length' => 1024000,
]);
```

`temporaryUploadUrl()` の `$options` のうち、アップロード時に検証される値はサービスによって異なります。

| アダプタ | 検証される値 |
|---|---|
| S3 | なし。検証するには[アップロードフォーム](s3-storage.md#アップロードフォーム)を使用する |
| Azure | なし |
| GCS | `Content-Type` |
| ローカル | `temporaryUrl()`、`temporaryUploadUrl()` ともに非対応（`UnsupportedOperationException`） |

## 公開範囲の変更

```php
use WPPack\Component\Storage\Visibility;

$storage->setVisibility('images/photo.jpg', Visibility::PRIVATE);
$storage->setVisibility('images/photo.jpg', Visibility::PUBLIC);
```

| アダプタ | 動作 |
|---|---|
| S3 | オブジェクトの ACL を `public-read` または `private` に変更する |
| GCS | 定義済み ACL の `publicRead` または `private` を適用する |
| Azure | 非対応（`UnsupportedOperationException`） |
| ローカル | 何もしない |

## コピー、移動、削除

```php
$storage->copy('source.txt', 'backup/source.txt');
$storage->move('temp/upload.jpg', 'images/photo.jpg');
$storage->delete('images/old.jpg');
$storage->deleteMultiple(['old-1.txt', 'old-2.txt', 'old-3.txt']);
```

存在しないファイルを `delete()` に渡した場合、S3 とローカルでは何も起こりません。Azure と GCS では、`StorageException` がスローされます。

## ディレクトリの操作

```php
$storage->createDirectory('uploads/2024/02');

if ($storage->directoryExists('uploads/2024/01')) {
    // ...
}

$storage->deleteDirectory('uploads/old');
```

オブジェクトストレージには、実際のディレクトリがありません。S3、Azure、GCS では次のように動作します。

| メソッド | 動作 |
|---|---|
| `createDirectory()` | 名前が `/` で終わる空のオブジェクトを作成する |
| `directoryExists()` | プレフィックスに一致するオブジェクトがあるかを確認する |
| `deleteDirectory()` | プレフィックスに一致するすべてのオブジェクトを削除する |

## 一覧の取得

```php
// 直下だけ
foreach ($storage->listContents('uploads/2024/') as $object) {
    if ($object->isDirectory) {
        continue;           // uploads/2024/01/
    }

    echo $object->path;     // uploads/2024/photo.jpg
    echo $object->size;     // 1234567
}

// 下位のディレクトリも含める
foreach ($storage->listContents('uploads/2024/', deep: true) as $object) {
    echo $object->path;     // uploads/2024/01/photo.jpg
}
```

- パスの末尾に `/` を付けます。S3、Azure、GCS ではパスがプレフィックスとして検索されるため、`uploads/2024` は `uploads/2024-old/` にも一致します。
- 直下だけの一覧では、サブディレクトリは `isDirectory` が `true` の項目として返されます。GCS では、サブディレクトリは返されません。
- 一覧は `foreach` の実行中に取得されます。S3、Azure、GCS で取得中に発生したエラーは、`StorageException` ではなく、各 SDK の例外としてスローされます。

## パスのプレフィックス

DSN のパスは、すべての操作に適用されるプレフィックスになります。Azure では、先頭のセグメントがコンテナ名、残りがプレフィックスです。一覧で返されるパスには、プレフィックスは含まれません。

```php
$storage = Storage::fromDsn('s3://my-bucket.s3.ap-northeast-1.amazonaws.com/uploads');

$storage->write('2024/01/photo.jpg', $contents);   // S3 のキー: uploads/2024/01/photo.jpg
$storage->listContents('2024/01/');                // 検索するプレフィックス: uploads/2024/01/
```

## エラーの処理

```php
use WPPack\Component\Storage\Exception\ObjectNotFoundException;
use WPPack\Component\Storage\Exception\StorageException;

try {
    $contents = $storage->read('documents/report.pdf');
} catch (ObjectNotFoundException $e) {
    // ファイルが存在しない
} catch (StorageException $e) {
    // 接続エラー、認証エラーなど
    $original = $e->getPrevious(); // SDK の例外
}
```

`ObjectNotFoundException` は、`read()`、`readStream()`、`metadata()` でファイルが存在しない場合にスローされます。`StorageException` のサブクラスのため、先に `catch` します。すべての例外は[リファレンス](reference.md#例外)を参照してください。

ローカルの `read()` や `write()` では、パスに `..` を含めると `StorageException` がスローされます。
