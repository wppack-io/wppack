# Stream Wrapper

[English](../../../components/storage/stream-wrapper.md) | 日本語

`StorageStreamWrapper` を登録すると、`file_get_contents()` や `fopen()` などの PHP の関数で、ストレージのファイルを読み書きできます。

## 登録する

```php
use WPPack\Component\Storage\Adapter\Storage;
use WPPack\Component\Storage\StreamWrapper\StorageStreamWrapper;

$storage = Storage::fromDsn('s3://my-bucket.s3.ap-northeast-1.amazonaws.com/uploads');
StorageStreamWrapper::register('s3', $storage);

file_put_contents('s3://path/to/file.txt', 'Hello, World!');
$contents = file_get_contents('s3://path/to/file.txt');
```

| メソッド | 説明 |
|---|---|
| `register(string $protocol, StorageAdapterInterface $adapter, string $root = '')` | プロトコルを登録する。登録済みの stream wrapper は置き換えられる |
| `unregister(string $protocol)` | 登録を解除する |
| `getAdapter(string $protocol)` | 登録したアダプタを取得する |
| `getStatCache(string $protocol)` | [stat のキャッシュ](#stat-のキャッシュ)を取得する |

URL の stream wrapper として登録されるため、`allow_url_fopen` が無効な環境では、`fopen()` と `file_get_contents()` を使用できません。

### パスにバケット名を含める

第 3 引数にルート名を指定すると、パスの先頭にルート名を含める形式になります。アダプタには、ルート名を除いたパスが渡されます。Media の [Storage 連携](../media/storage.md)は、この形式でバケット名を使用します。

```php
StorageStreamWrapper::register('s3', $storage, 'my-bucket');

// アダプタに渡されるパス: 2024/01/photo.jpg
file_put_contents('s3://my-bucket/2024/01/photo.jpg', $data);
```

ルート名で始まらないパス（例: `s3://other/a.txt`）の読み書きは失敗し、`file_exists()` は `false` を返します。

### 複数のストレージを登録する

```php
$s3 = Storage::fromDsn('s3://my-bucket.s3.ap-northeast-1.amazonaws.com/uploads');
StorageStreamWrapper::register('s3', $s3);

$gcs = Storage::fromDsn('gcs://my-bucket.storage.googleapis.com/uploads');
StorageStreamWrapper::register('gcs', $gcs);

// S3 から GCS にコピーする
file_put_contents('gcs://backup.jpg', file_get_contents('s3://original.jpg'));
```

## 対応する関数

### ファイル

| 関数 | 動作 |
|---|---|
| `file_get_contents()` / `file_put_contents()` | ファイル全体を読み書きする |
| `fopen()` / `fread()` / `fwrite()` / `fclose()` | [バッファ](#書き込みのタイミング)を通して読み書きする |
| `fseek()` / `ftell()` / `feof()` / `ftruncate()` | バッファを操作する |
| `fflush()` | その時点のバッファの内容をストレージに書き込む |
| `file_exists()` / `is_file()` / `is_dir()` / `filesize()` | `metadata()` で確認し、ファイルがない場合は `directoryExists()` で確認する |
| `unlink()` | 削除する |
| `rename()` | 移動する。同じプロトコルの中に限る |
| `touch()` | ファイルがない場合に、空のファイルを作成する。既存のファイルの更新日時は変更しない |
| `chmod()` / `chown()` / `chgrp()` | 何もせずに `true` を返す |
| `flock()` | 常に成功する。ロックは行わない |

### ディレクトリ

| 関数 | 動作 |
|---|---|
| `mkdir()` | アダプタの `createDirectory()` を呼び出す |
| `rmdir()` | アダプタの `deleteDirectory()` を呼び出す。空でないディレクトリも削除する |
| `opendir()` | 配下のすべてのファイルを列挙し、直下の名前を取り出す。ファイルが多い場合は時間がかかる |
| `readdir()` / `rewinddir()` / `closedir()` | 取り出した名前を操作する |

各アダプタのディレクトリの扱いは、[ディレクトリの操作](usage.md#ディレクトリの操作)を参照してください。WordPress コアは、アップロード時に `mkdir()` を呼び出します。

## 書き込みのタイミング

`fopen()` で開いたファイルは `php://temp` のバッファに読み込まれ、`fclose()` でストレージに書き込まれます。`php://temp` は、2 MB を超えるデータを一時ファイルに保存します。

```mermaid
sequenceDiagram
    participant C as 呼び出し側
    participant W as StorageStreamWrapper
    participant T as php://temp
    participant S as ストレージ

    C->>W: fopen('s3://path/to/file.txt', 'r+')
    W->>S: 内容をダウンロード
    W->>T: バッファに書き込み

    C->>W: fread($fp, 1024)
    W->>T: バッファから読み取り

    C->>W: fwrite($fp, 'data')
    W->>T: バッファに書き込み

    C->>W: fclose($fp)
    opt 書き込みまたは切り詰めがあった場合
        W->>S: バッファの内容を writeStream() で書き込み
    end
    W->>T: バッファを閉じる
```

Content-Type は、ファイル名の拡張子から設定されます。別の Content-Type やほかのメタデータを指定する場合は、アダプタの `write()` または `writeStream()` を使用します。

> [!IMPORTANT]
> ストレージへの書き込みに失敗すると `E_USER_WARNING` が発生しますが、`fclose()` と `file_put_contents()` の戻り値には反映されません。失敗をコードで検出する必要がある場合は、アダプタの `write()` または `writeStream()` を使用してください。

### fopen() のモード

| モード | 開始時のバッファ | ファイルがない場合 | 書き込みがない場合 |
|---|---|---|---|
| `r` | 既存の内容（読み取り専用） | 失敗する | — |
| `r+` | 既存の内容 | 失敗する | 保存しない |
| `w`, `w+` | 空 | 作成する | 空のファイルを保存する |
| `a`, `a+` | 既存の内容（位置は末尾） | 作成する | 保存しない |
| `x`, `x+` | 空（ファイルがある場合は失敗する） | 作成する | 空のファイルを保存する |
| `c` | 空 | 作成する | 保存しない |
| `c+` | 既存の内容 | 作成する | 保存しない |

`+` の付いたモードと `r` では、読み取りもできます。

> [!WARNING]
> ローカルのファイルと異なり、`c` で書き込むと既存の内容は失われます。既存の内容を保持する場合は、`c+` を使用してください。

## stat のキャッシュ

`file_exists()` や `filesize()` の結果は、プロトコルごとに最大 1,000 件、リクエストの終了までキャッシュされます。

```php
file_exists('s3://path/to/file.txt');  // API を呼び出す
file_exists('s3://path/to/file.txt');  // キャッシュを使用する
filesize('s3://path/to/file.txt');     // キャッシュを使用する
```

- キャッシュされるのは、存在するファイルの結果だけです。ディレクトリと、存在しないパスの結果はキャッシュされません。
- `opendir()` で列挙した直下のファイルの結果も、キャッシュされます。
- stream wrapper を通した書き込み、`unlink()`、`rename()` では、対象のパスのキャッシュが削除されます。

アダプタなど、stream wrapper 以外の方法でファイルを変更した場合は、PHP のキャッシュと両方を削除します。`clearstatcache()` だけでは、stream wrapper のキャッシュは削除されません。

```php
use WPPack\Component\Storage\StreamWrapper\StorageStreamWrapper;

StorageStreamWrapper::getStatCache('s3')?->clear();
clearstatcache();
```
