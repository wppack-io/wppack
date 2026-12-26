# ストレージへの移行

[English](../../../components/media/storage-migration.md) | 日本語

ローカルのメディアファイルをオブジェクトストレージに移行する、WP-CLI コマンドの使い方を説明します。移行後の設定は[ストレージ連携](storage.md)を参照してください。

コマンドの実行には、`wppack/console` が必要です。

## 1. コマンドを登録する

> [!IMPORTANT]
> このコマンドを登録するプラグインはありません（S3StoragePlugin も登録しません）。次のように登録してください。

```php
use WPPack\Component\Console\CommandRegistry;
use WPPack\Component\Media\Storage\Command\MigrateCommand;
use WPPack\Component\Media\Storage\StorageConfiguration;
use WPPack\Component\Storage\Adapter\Storage;

$registry = new CommandRegistry();
$registry->add(new MigrateCommand(
    Storage::fromDsn('s3://my-bucket.s3.ap-northeast-1.amazonaws.com/wp-content/uploads'),
    new StorageConfiguration(protocol: 's3', bucket: 'my-bucket'),
));
$registry->register();
```

## 2. 移行する

`UploadDirSubscriber` を有効にする前に実行してください。コマンドは `wp_upload_dir()` の `basedir` からファイルを読み込みます。`UploadDirSubscriber` が有効な場合は `basedir` がストレージを指すため、ローカルのファイルは移行されません。

```bash
# 移行の対象を確認する
wp media:migrate-storage --dry-run

# すべてのメディアを移行する
wp media:migrate-storage

# 1 回に処理する件数を指定する
wp media:migrate-storage --batch-size=50
```

| オプション | デフォルト | 説明 |
|---|---|---|
| `--dry-run` | 無効 | ファイルをコピーせずに、移行の対象を表示する |
| `--batch-size` | `100` | 1 回に処理する添付ファイルの件数 |

## 動作

1. すべての添付ファイルを、`--batch-size` の件数ずつ取得します。
2. 添付ファイルごとに、元ファイルとサムネイルを対象とします。
3. ローカルに存在し、ストレージに存在しないファイルだけを、`writeStream()` でストリーム転送します。

- 転送に失敗したファイルがある場合、コマンドは失敗のステータスで終了します。再実行すると、転送されていないファイルだけを転送します。
- `-scaled` 画像の元画像（メタデータの `original_image`）は、移行の対象外です。
- Content-Type は、ファイルの拡張子から決まります。
