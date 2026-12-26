# ストレージ連携のリファレンス

[English](../../../components/media/storage-reference.md) | 日本語

ストレージ連携のサブスクライバーとクラスの一覧です。使い方は[ストレージ連携](storage.md)を参照してください。

## サブスクライバー

名前空間は `WPPack\Component\Media\Storage\Subscriber` です。各メソッドは、[EventDispatcher](../event-dispatcher/README.md) の `#[AsEventListener]` で WordPress のフックに登録されます。優先度の記載がないものは `10` です。

### UploadDirSubscriber

`upload_dir` フィルターで、アップロード先のパスを stream wrapper のパスに変更します。

| キー | 変更前 | 変更後 |
|---|---|---|
| `path` | `/var/www/html/wp-content/uploads/2024/01` | `s3://my-bucket/2024/01` |
| `basedir` | `/var/www/html/wp-content/uploads` | `s3://my-bucket` |
| `url` | `https://example.com/wp-content/uploads/2024/01` | `https://cdn.example.com/uploads/2024/01` |
| `baseurl` | `https://example.com/wp-content/uploads` | `https://cdn.example.com/uploads` |

`subdir`（`/2024/01` のような日付のサブディレクトリ）は変更しません。URL は `UrlResolver` の値です。この例は、`UrlResolver` の `cdnUrl` が `https://cdn.example.com/uploads` の場合です。

### AttachmentSubscriber

添付ファイルに関するフックを処理します。

| フック | メソッド | 動作 |
|---|---|---|
| `wp_get_attachment_url` | `filterAttachmentUrl()` | URL を、CDN の URL またはストレージの公開 URL に変換する |
| `get_attached_file` | `filterGetAttachedFile()` | ローカルのパスを stream wrapper のパスに変換する |
| `delete_attachment` | `onDeleteAttachment()` | 元ファイルとサムネイルをストレージから削除する |
| `wp_generate_attachment_metadata` | `setFilesizeInMeta()` | メタデータに `filesize` がない場合、ストレージのファイルのサイズを設定する |
| `wp_read_image_metadata` | `filterReadImageMetadata()` | stream wrapper のパスの画像では、EXIF などの読み取り結果を `false` に置き換える |
| `wp_resource_hints` | `filterResourceHints()` | CDN のドメインを `dns-prefetch` に追加する |
| `pre_wp_unique_filename_file_list` | `filterUniqueFilenameFileList()` | 一意のファイル名の生成に、ストレージのファイルの一覧を使用する |

### SideloadSubscriber

`wp_handle_sideload_prefilter` フィルターで、サイドロードしたファイル（URL から取り込んだファイルなど）をストレージにアップロードします。WordPress はファイルを `rename()` で移動しますが、PHP はローカルのパスから stream wrapper のパスへの `rename()` に対応していないためです。

システムの一時ディレクトリにあるファイルを、`tmp/` で始まるキーに保存し、`tmp_name` を stream wrapper のパスに変更します。

### PrivateAttachmentSubscriber

[非公開の添付ファイル](storage.md#非公開の添付ファイル)の URL を、署名付き URL に置き換えます。

| フック | メソッド | 動作 |
|---|---|---|
| `wp_get_attachment_url`（優先度 20） | `filterAttachmentUrl()` | 添付ファイルの URL を変換する |
| `wp_get_attachment_image_src` | `filterAttachmentImageSrc()` | 画像の URL を変換する |
| `wp_calculate_image_srcset` | `filterImageSrcset()` | `srcset` の各 URL を変換する |

### PrivacyExportSubscriber

個人データのエクスポートファイルをストレージに保存します。`ZipArchive` は stream wrapper のパスに書き込めないため、エクスポート中だけ `wp_privacy_exports_dir` をローカルの一時ディレクトリに変更し、作成後にアップロードします。

| フック | 優先度 | 動作 |
|---|---|---|
| `wp_privacy_personal_data_export_file` | 5 | エクスポート先をローカルの一時ディレクトリに変更する |
| `wp_privacy_personal_data_export_file` | 20 | エクスポート先を元に戻す |
| `wp_privacy_personal_data_export_file_created` | 20 | ファイルをアップロードし、一時ディレクトリを削除する |

## StorageLocator

ストレージのキーと stream wrapper のパスを変換します。

```php
use WPPack\Component\Media\Storage\StorageLocator;

$locator = new StorageLocator($config);
$locator->path('2024/01/photo.jpg');               // => s3://my-bucket/2024/01/photo.jpg
$locator->key('s3://my-bucket/2024/01/photo.jpg'); // => 2024/01/photo.jpg
$locator->uploadKey('2024/01/photo.jpg');          // ブログ ID 2 では => sites/2/2024/01/photo.jpg
```

## プロバイダ固有の設定クラス

S3StoragePlugin の `S3StorageConfiguration` は、`toStorageConfiguration()` で `StorageConfiguration` に変換できます。

```php
use WPPack\Plugin\S3StoragePlugin\Configuration\S3StorageConfiguration;

$s3Config = S3StorageConfiguration::fromEnvironmentOrOptions();
$storageConfig = $s3Config->toStorageConfiguration();
```

`fromEnvironmentOrOptions()` は、次の順に設定を検索します。どちらもない場合は、`RuntimeException` がスローされます。

1. `STORAGE_DSN` 定数または環境変数
2. サイトオプション `wppack_storage`（マルチサイトではネットワーク共通）のプライマリストレージの DSN

## そのほかのクラス

名前空間は `WPPack\Component\Media\Storage` です。

| クラス | 説明 |
|---|---|
| `StorageConfiguration` | [接続先の設定](storage.md#1-接続先を定義する) |
| `UrlResolver` | [キーから公開 URL への変換](storage.md#3-公開-url-の変換方法を定義する) |
| `PrivateAttachmentChecker` | [非公開の設定の保存と確認](storage.md#非公開の添付ファイル) |
| `SignedUrlCache` | 署名付き URL のキャッシュ |
| `Command\MigrateCommand` | [移行コマンド](storage-migration.md) |
