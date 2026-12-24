# StorageStreamWrapper

[English](../../../components/storage/stream-wrapper.md) | 日本語

**名前空間:** `WPPack\Component\Storage\StreamWrapper\`
**パッケージ:** `wppack/storage`

PHP の `stream_wrapper_register` を使い、`StorageAdapterInterface` を介したオブジェクトストレージへのアクセスを PHP 標準ファイル関数から透過的に行えるようにする仕組みです。WordPress コアや他プラグインが `file_exists()`、`file_get_contents()`、`fopen()` 等でファイルにアクセスする際、ストレージプロバイダを意識せずに動作します。

## 登録方法

```php
use WPPack\Component\Storage\Adapter\Storage;
use WPPack\Component\Storage\StreamWrapper\StorageStreamWrapper;

// アダプタを作成し、プロトコルを登録
$adapter = Storage::fromDsn('s3://my-bucket.s3.ap-northeast-1.amazonaws.com/uploads');
StorageStreamWrapper::register('s3', $adapter);

// 以降、s3:// プロトコルで PHP 標準関数が使用可能
file_put_contents('s3://path/to/file.txt', 'Hello, World!');
$contents = file_get_contents('s3://path/to/file.txt');
```

登録解除:

```php
StorageStreamWrapper::unregister('s3');
```

`register()` は、同じプロトコルの stream wrapper が登録済みの場合、それを置き換えます。登録したアダプタは `StorageStreamWrapper::getAdapter('s3')` で取得できます。

> [!NOTE]
> URL の stream wrapper として登録されるため、`allow_url_fopen` が無効な環境では `fopen()` や `file_get_contents()` を使えません。

### ルート名

第 3 引数にルート名を渡すと、パスの先頭にルート名を置く形になります。アダプタに渡るのは、ルート名を除いた残りです。

```php
StorageStreamWrapper::register('s3', $adapter, 'my-bucket');

// アダプタには "2024/01/photo.jpg" が渡る
file_put_contents('s3://my-bucket/2024/01/photo.jpg', $data);
```

ルート名の外のパス（例: `s3://other/a.txt`）は、どのファイルも指しません。読み書きは失敗し、`file_exists()` は `false` を返します。Media コンポーネントの Storage 連携は、この形でバケット名をルート名にしています。

## 対応 PHP 関数一覧

### ファイル操作

| 関数 | 説明 | 備考 |
|------|------|------|
| `file_exists()` | ファイル/ディレクトリの存在確認 | `url_stat` → `metadata()` / `directoryExists()` |
| `file_get_contents()` | ファイル内容を文字列で取得 | `stream_open` + `stream_read` |
| `file_put_contents()` | ファイルに文字列を書き込み | `stream_open` + `stream_write` + `stream_close`（flush） |
| `fopen()` | ファイルを開く | モードに応じたバッファ初期化 |
| `fread()` | ファイルから読み取り | `php://temp` バッファから読み取り |
| `fwrite()` | ファイルに書き込み | `php://temp` バッファに書き込み |
| `fclose()` | ファイルを閉じる | 書き込みモードの場合、バッファ内容をストレージに flush |
| `fseek()` | ファイルポインタを移動 | バッファ内のシーク |
| `ftell()` | ファイルポインタの現在位置を取得 | バッファ内の位置 |
| `feof()` | ファイル終端判定 | バッファの EOF |
| `ftruncate()` | ファイルを切り詰め | バッファの切り詰め |
| `unlink()` | ファイルを削除 | `delete()` |
| `rename()` | ファイルを移動/リネーム | `move()`。同じプロトコルの中だけ |
| `filesize()` | ファイルサイズを取得 | `url_stat` → `metadata()` |
| `is_file()` | ファイルかどうか判定 | `url_stat` の結果から判定 |
| `is_dir()` | ディレクトリかどうか判定 | `url_stat` → `metadata()` / `directoryExists()` |
| `touch()` | ファイルがなければ空のファイルを作成 | 既存のファイルの更新日時は変えない |
| `chmod()` / `chown()` / `chgrp()` | 何もせずに `true` を返す | オブジェクトにはパーミッションも所有者もない |

`flock()` は常に成功しますが、実際のロックは行いません。

### ディレクトリ操作

| 関数 | 説明 | 備考 |
|------|------|------|
| `mkdir()` | ディレクトリを作成 | `createDirectory()` に委譲 |
| `rmdir()` | ディレクトリを削除 | `deleteDirectory()` に委譲。空でないディレクトリも削除する |
| `opendir()` | ディレクトリを開く | `listContents()` で配下を再帰的に列挙し、直下のエントリ名を集める |
| `readdir()` | ディレクトリエントリを読み取り | 集めたエントリ名を順に返す |
| `closedir()` | ディレクトリを閉じる | エントリ名のリストを解放 |
| `rewinddir()` | ディレクトリを先頭に巻き戻す | 読み取り位置をリセット |

`opendir()` は配下の全オブジェクトを列挙するため、オブジェクトの多いディレクトリでは時間がかかります。

## fopen モード対応表

| モード | 説明 | 動作 |
|--------|------|------|
| `r` | 読み取り専用 | リモートからバッファにダウンロード。ファイルが存在しない場合は失敗 |
| `r+` | 読み書き | リモートからバッファにダウンロード。書き込み可。close 時に flush |
| `w` | 書き込み専用（切り詰め） | 空バッファで開始。close 時に flush |
| `w+` | 読み書き（切り詰め） | 空バッファで開始。読み取り・書き込み可。close 時に flush |
| `a` | 追記専用 | リモートからバッファにダウンロード（なければ空バッファ）、ポインタを末尾に移動。close 時に flush |
| `a+` | 追記読み書き | リモートからバッファにダウンロード（なければ空バッファ）、ポインタを末尾に移動。close 時に flush |
| `x` | 排他的書き込み | ファイルが存在する場合は失敗。空バッファで開始。close 時に flush |
| `x+` | 排他的読み書き | ファイルが存在する場合は失敗。空バッファで開始。close 時に flush |
| `c` | 書き込み専用 | 常に空バッファで開始し、既存の内容はダウンロードしない。close 時に flush |
| `c+` | 読み書き（既存保持） | ファイルが存在すればダウンロード、なければ空バッファ。close 時に flush |

> [!NOTE]
> 書き込みモードでは、`fclose()` の呼び出し時にバッファ内容がストレージに書き戻されます。`w`、`w+`、`x`、`x+` は何も書き込まなくても空のファイルを作成します。`r+`、`a`、`a+`、`c`、`c+` は、書き込みか切り詰めをしたときだけ書き戻します。

> [!WARNING]
> PHP のローカルファイルと異なり、`c` モードで書き込むと既存の内容は失われます。既存の内容を残して書き込むには `c+` を使ってください。

## バッファリング戦略

StorageStreamWrapper は `php://temp` をバッファとして使用します。

```mermaid
sequenceDiagram
    participant C as 呼び出し側
    participant W as StorageStreamWrapper
    participant T as php://temp
    participant S as ストレージ

    C->>W: fopen('s3://path/to/file.txt', 'r')
    W->>S: コンテンツをダウンロード
    W->>T: バッファに書き込み
    W->>T: ポインタを先頭にシーク

    C->>W: fread($fp, 1024)
    W->>T: バッファから読み取り

    C->>W: fwrite($fp, 'data')
    W->>T: バッファに書き込み

    C->>W: fclose($fp)
    opt 書き込みモードの場合
        W->>S: バッファ内容を writeStream() で flush
        W->>T: バッファを閉じる
    end
```

`fflush()` を呼ぶと、その時点のバッファ内容がストレージに書き込まれます。

> [!IMPORTANT]
> 書き戻しに失敗すると `E_USER_WARNING` が発生しますが、`fclose()` と `file_put_contents()` の戻り値には現れません。書き込みの失敗をコードで検出する必要がある場合は、アダプタの `write()` / `writeStream()` を直接使ってください。

書き戻しでは、拡張子から推測した Content-Type をアダプタに渡します。別の Content-Type やほかのメタデータを指定するには、アダプタの `write()` / `writeStream()` の `$metadata` を使います。

`php://temp` は小さいデータ（デフォルト 2MB 以下）をメモリ上に保持し、閾値を超えると自動的に一時ファイルにスワップするため、メモリ効率と性能のバランスが取れています。

## StatCache

`url_stat()` の呼び出し結果をキャッシュして、同一リクエスト内での重複 API コールを防止します。キャッシュはプロトコルごとに作られ、最大 1,000 件を保持します。

```php
use WPPack\Component\Storage\StreamWrapper\StorageStreamWrapper;

// キャッシュは自動的に使用される
file_exists('s3://path/to/file.txt');  // API コール発生
file_exists('s3://path/to/file.txt');  // キャッシュヒット（API コールなし）
filesize('s3://path/to/file.txt');     // キャッシュヒット

// キャッシュをクリア
StorageStreamWrapper::getStatCache('s3')?->clear(); // StatCache をクリア
clearstatcache();                                   // PHP 自身の stat キャッシュをクリア
```

`clearstatcache()` だけでは StatCache はクリアされません。stream wrapper の外でオブジェクトを変更した場合は、両方をクリアしてください。stream wrapper 経由の書き込み・`unlink()`・`rename()` は、対象のパスを StatCache から取り除きます。

キャッシュされるのは、存在するファイルの結果だけです。ディレクトリと、存在しないパスの結果はキャッシュされません。`opendir()` で列挙した直下のファイルは、stat の結果もキャッシュされます。

### ファイルとディレクトリの判定

`file_exists()`、`is_file()`、`is_dir()` などは、どれも `metadata()` でファイルを確認し、ファイルがなければ `directoryExists()` でディレクトリを確認します。

```php
// metadata() → ファイルではない → directoryExists()
is_dir('s3://uploads/2024/01');

// metadata() → ファイルが見つかればここで終わり
is_file('s3://uploads/2024/01/photo.jpg');
```

## mkdir / rmdir のアダプタ委譲

`mkdir()` と `rmdir()` はアダプタの `createDirectory()` / `deleteDirectory()` に委譲されます。

```php
// アダプタの createDirectory() に委譲
mkdir('s3://uploads/2024/01', 0777, true);

// アダプタの deleteDirectory() に委譲
rmdir('s3://uploads/2024/01');
```

実際の動作はアダプタ実装に依存します。オブジェクトストレージ（S3, GCS 等）では `createDirectory()` は空のプレフィックスマーカーオブジェクトを作成し、`deleteDirectory()` はプレフィックス配下の全オブジェクトを削除します。ローカルファイルシステムアダプタでは実際のディレクトリ操作を行います。

WordPress コアはアップロード時に `mkdir()` を呼び出すため、すべてのアダプタでこの操作が正しく処理される必要があります。

## マルチプロバイダ使用例

異なるストレージプロバイダを同時に異なるプロトコルで登録できます。

```php
use WPPack\Component\Storage\Adapter\Storage;
use WPPack\Component\Storage\StreamWrapper\StorageStreamWrapper;

// S3
$s3 = Storage::fromDsn('s3://my-bucket.s3.ap-northeast-1.amazonaws.com/uploads');
StorageStreamWrapper::register('s3', $s3);

// Azure Blob Storage
$azure = Storage::fromDsn('azure://myaccount.blob.core.windows.net/media/uploads', [
    'connection_string' => 'DefaultEndpointsProtocol=https;AccountName=myaccount;AccountKey=...;EndpointSuffix=core.windows.net',
]);
StorageStreamWrapper::register('azure', $azure);

// Google Cloud Storage
$gcs = Storage::fromDsn('gcs://my-bucket.storage.googleapis.com/uploads');
StorageStreamWrapper::register('gcs', $gcs);

// 各プロトコルで透過的にアクセス
file_put_contents('s3://path/to/file.txt', 'Hello from S3!');
file_put_contents('azure://path/to/file.txt', 'Hello from Azure!');
file_put_contents('gcs://path/to/file.txt', 'Hello from GCS!');

// プロバイダ間のコピーも PHP 標準関数で
$content = file_get_contents('s3://original.jpg');
file_put_contents('gcs://backup.jpg', $content);
```

## 主要クラス

### StorageStreamWrapper

```
WPPack\Component\Storage\StreamWrapper\StorageStreamWrapper
```

PHP の stream wrapper のメソッド（`stream_open()`、`url_stat()` など）を実装し、`stream_wrapper_register()` で任意のプロトコルを登録します。内部で `StorageAdapterInterface` を利用してストレージ操作を行います。

### StatCache

```
WPPack\Component\Storage\StreamWrapper\StatCache
```

`url_stat()` の結果をリクエストスコープでキャッシュし、API コールの重複を防止します。`StorageStreamWrapper::getStatCache()` で取得し、`clear()` でクリアできます。

## 関連ドキュメント

- [Storage コンポーネント](./README.md)
- [S3 Storage](./s3-storage.md)
- [Azure Storage](./azure-storage.md)
- [GCS Storage](./gcs-storage.md)
- [Media Storage 連携](../media/storage.md)
