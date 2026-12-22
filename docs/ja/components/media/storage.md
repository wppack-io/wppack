# Media Storage 連携

[English](../../../components/media/storage.md) | 日本語

**パッケージ:** `wppack/media`
**名前空間:** `WPPack\Component\Media\Storage\`

WordPress のメディアアップロード（`wp-content/uploads/`）をオブジェクトストレージ（S3, Azure Blob, GCS 等）に差し替えるための仕組みです。Storage コンポーネントの `StorageAdapterInterface` と `StorageStreamWrapper` を利用し、ストレージプロバイダに依存しない形で WordPress のメディア管理を統合します。

## 概要

Media Storage 連携は、WordPress のアップロードフローを以下のように書き換えます:

```
WordPress コアのアップロード処理
    │
    ├─ upload_dir フィルタ
    │     → UploadDirSubscriber
    │     → path/basedir を stream wrapper パスに書き換え
    │     → 例: s3://my-bucket/2024/01
    │
    ├─ file_put_contents() / fopen() + fwrite()
    │     → StorageStreamWrapper (s3:// プロトコル、ルート名はバケット名)
    │     → StorageAdapterInterface（キー: 2024/01/photo.jpg）
    │     → オブジェクトストレージ
    │
    ├─ wp_get_attachment_url()
    │     → AttachmentSubscriber
    │     → CDN URL または publicUrl() に変換
    │
    └─ wp_generate_attachment_metadata()
          → StorageImageEditor
          → ローカル temp にダウンロード → Imagick 処理
```

## Subscriber 群

Media Storage 連携は、WordPress フックを介して動作する 6 つの Subscriber で構成されます。各メソッドは EventDispatcher コンポーネントの `#[AsEventListener]` アトリビュートを持ちます。DI コンテナにサービスとして登録し、[EventDispatcher コンポーネント](../event-dispatcher/README.md)の `RegisterEventListenersPass` を追加すると、`EventDispatcher` の生成時に WordPress フックへ登録されます。S3StoragePlugin はこの設定を行います。

### UploadDirSubscriber

`upload_dir` フィルタをフックし、WordPress のアップロードパスを stream wrapper パスに書き換えます。

```php
use WPPack\Component\Media\Storage\Subscriber\UploadDirSubscriber;
```

**フィルタ:** `upload_dir`

| キー | 書き換え前 | 書き換え後 |
|------|-----------|-----------|
| `path` | `/var/www/html/wp-content/uploads/2024/01` | `s3://my-bucket/2024/01` |
| `basedir` | `/var/www/html/wp-content/uploads` | `s3://my-bucket` |
| `url` | `https://example.com/wp-content/uploads/2024/01` | `https://cdn.example.com/uploads/2024/01` |
| `baseurl` | `https://example.com/wp-content/uploads` | `https://cdn.example.com/uploads` |

`subdir`（日付ベースのサブディレクトリ: `/2024/01`）は WordPress コアの設定をそのまま維持します。URL はアダプタ（または `UrlResolver` の CDN URL）が返すもので、上の例はアダプタのルートが `uploads` の場合です。

### AttachmentSubscriber

WordPress のアタッチメント関連フックを包括的にハンドリングします。

```php
use WPPack\Component\Media\Storage\Subscriber\AttachmentSubscriber;
```

| フック | メソッド | 動作 |
|--------|---------|------|
| `wp_get_attachment_url` | `filterAttachmentUrl()` | URL を CDN URL またはストレージ公開 URL に変換 |
| `get_attached_file` | `filterGetAttachedFile()` | ローカルパスを stream wrapper パスに変換 |
| `delete_attachment` | `onDeleteAttachment()` | 元ファイルとサムネイルをストレージから削除 |
| `wp_generate_attachment_metadata` | `setFilesizeInMeta()` | メタデータに filesize がない場合、ストレージ上のファイルサイズを設定 |
| `wp_read_image_metadata` | `filterReadImageMetadata()` | stream wrapper パスの画像では、EXIF などの読み取り結果を `false` に置き換え |
| `wp_resource_hints` | `filterResourceHints()` | CDN ドメインを dns-prefetch に追加 |
| `pre_wp_unique_filename_file_list` | `filterUniqueFilenameFileList()` | ストレージ上のファイル一覧でユニークファイル名を生成 |

### ImageEditorSubscriber

WordPress の画像エディタリストに `StorageImageEditor` を優先的に差し込みます。

```php
use WPPack\Component\Media\Storage\Subscriber\ImageEditorSubscriber;
```

**フック:** `wp_image_editors`（priority: 9）

WordPress が画像をリサイズする際に `StorageImageEditor` が選択され、stream wrapper パスの画像を処理できるようになります。コンストラクタには、差し込むエディタのクラス名を渡します。

```php
use WPPack\Component\Media\Storage\ImageEditor\StorageImageEditor;

new ImageEditorSubscriber(StorageImageEditor::class);
```

### SideloadSubscriber

サイドロードされたファイル（URL からの取り込みなど）を、WordPress が `rename()` で移動する前にストレージへアップロードします。PHP はローカルパスから stream wrapper パスへの `rename()` に対応していないためです。

```php
use WPPack\Component\Media\Storage\Subscriber\SideloadSubscriber;
```

**フック:** `wp_handle_sideload_prefilter`

システムの一時ディレクトリにあるファイルを `tmp/` で始まるキーに保存し、`tmp_name` を stream wrapper パスに書き換えます。

### PrivateAttachmentSubscriber

非公開に設定されたアタッチメントの URL を、署名付き URL に置き換えます。

```php
use WPPack\Component\Media\Storage\Subscriber\PrivateAttachmentSubscriber;
```

| フック | メソッド | 動作 |
|--------|---------|------|
| `wp_get_attachment_url`（priority: 20） | `filterAttachmentUrl()` | アタッチメントの URL を署名付き URL に変換 |
| `wp_get_attachment_image_src` | `filterAttachmentImageSrc()` | 画像の URL を署名付き URL に変換 |
| `wp_calculate_image_srcset` | `filterImageSrcset()` | srcset の各 URL を署名付き URL に変換 |

詳細は[非公開アタッチメント](#非公開アタッチメント)を参照してください。

### PrivacyExportSubscriber

個人データのエクスポートファイルをストレージに保存します。`ZipArchive` は stream wrapper パスに書き込めないため、エクスポート中だけ `wp_privacy_exports_dir` をローカルの一時ディレクトリに切り替え、作成後にアップロードします。

```php
use WPPack\Component\Media\Storage\Subscriber\PrivacyExportSubscriber;
```

**フック:** `wp_privacy_personal_data_export_file`（priority: 5 と 20）、`wp_privacy_personal_data_export_file_created`（priority: 20）

## StorageImageEditor

`WP_Image_Editor_Imagick` を拡張し、stream wrapper パスの画像を処理するエディタです。

```php
use WPPack\Component\Media\Storage\ImageEditor\StorageImageEditor;
```

### 処理フロー

```
1. load()
   ├─ stream wrapper パスの画像を検出
   ├─ file_get_contents() でローカル一時ファイルにダウンロード
   └─ Imagick で一時ファイルをロード

2. resize() / crop() 等
   └─ Imagick が一時ファイル上で処理（親クラスの処理をそのまま利用）

3. _save()
   保存先に stream wrapper パスを指定した場合:
   ├─ Imagick が一時ファイルに保存
   ├─ 一時ファイルの内容を読み取り
   └─ file_put_contents() で stream wrapper 経由でストレージに書き戻し

4. __destruct()
   └─ 一時ファイルをクリーンアップ
```

> [!NOTE]
> Imagick は stream wrapper パスを直接開けないため、一時ファイルを経由する必要があります。

> [!WARNING]
> ストレージに書き戻すのは、`save()` に stream wrapper パスを渡したときだけです。保存先を指定しない `save()`・`make_subsize()`・`multi_resize()` と、`generate_filename()` で決めた保存先は、ダウンロードした一時ファイルと同じローカルの一時ディレクトリになります。これらで作られた画像はストレージに書き戻されません。

## StorageConfiguration

ストレージ接続の設定を保持する Value Object です。

```php
use WPPack\Component\Media\Storage\StorageConfiguration;

$config = new StorageConfiguration(
    protocol: 's3',           // stream wrapper のプロトコル
    bucket: 'my-bucket',      // バケット名（stream wrapper のルート名）
    cdnUrl: 'https://cdn.example.com',  // CDN URL（オプション、dns-prefetch に使う）
);
```

### キーとパス

ストレージのキーは、アダプタのルートからの相対パスです。`wp-content/uploads` のようなプレフィックスはアダプタが持ちます（例: DSN `s3://my-bucket.s3.ap-northeast-1.amazonaws.com/wp-content/uploads`）。Media コンポーネントはプレフィックスを付けません。

stream wrapper のパスは、バケット名をルート名として先頭に置きます。そのため、プロトコルは次のようにバケット名をルート名にして登録します。

```php
use WPPack\Component\Storage\StreamWrapper\StorageStreamWrapper;

StorageStreamWrapper::register('s3', $adapter, 'my-bucket');

// s3://my-bucket/2024/01/photo.jpg → アダプタのキー 2024/01/photo.jpg
```

キーとパスの変換は `StorageLocator` が行います。

```php
use WPPack\Component\Media\Storage\StorageLocator;

$locator = new StorageLocator($config);
$locator->path('2024/01/photo.jpg');           // => s3://my-bucket/2024/01/photo.jpg
$locator->key('s3://my-bucket/2024/01/photo.jpg'); // => 2024/01/photo.jpg
$locator->uploadKey('2024/01/photo.jpg');      // サイト 2 では => sites/2/2024/01/photo.jpg
```

プロバイダ固有の設定クラス（例: `S3StorageConfiguration`）から `toStorageConfiguration()` で変換できます:

```php
use WPPack\Plugin\S3StoragePlugin\Configuration\S3StorageConfiguration;

$s3Config = S3StorageConfiguration::fromEnvironmentOrOptions();
$storageConfig = $s3Config->toStorageConfiguration();
```

`fromEnvironmentOrOptions()` は以下の優先順位で設定を読み込みます:

1. `STORAGE_DSN` 定数または環境変数
2. サイトオプション `wppack_storage`（マルチサイトではネットワーク共通）のプライマリストレージの DSN

どちらもない場合は `RuntimeException` を投げます。

## UrlResolver

ストレージキーを公開 URL に変換するリゾルバです。CDN URL が設定されている場合はそちらを優先します。CDN URL は、アダプタのルートを指す URL です。

```php
use WPPack\Component\Media\Storage\UrlResolver;

$resolver = new UrlResolver(
    adapter: $storageAdapter,
    cdnUrl: 'https://cdn.example.com/uploads',
);

// CDN URL が設定されていれば:
$resolver->resolve('2024/01/photo.jpg');
// => https://cdn.example.com/uploads/2024/01/photo.jpg

// CDN URL が null の場合:
$resolver->resolve('2024/01/photo.jpg');
// => $adapter->publicUrl('2024/01/photo.jpg')
```

## 非公開アタッチメント

`PrivateAttachmentChecker` は、アタッチメントが非公開かどうかを post meta `_wppack_private_attachment` で管理します。

```php
use WPPack\Component\Media\Storage\PrivateAttachmentChecker;

$checker = new PrivateAttachmentChecker();
$checker->setPrivate($attachmentId, true);
$checker->isPrivate($attachmentId); // => true
```

非公開のアタッチメントでは、`PrivateAttachmentSubscriber` がアダプタの `temporaryUrl()` で署名付き URL を生成します。有効期限は 6 時間です。生成した URL は `SignedUrlCache` が transient に 5 時間キャッシュします。URL を生成できない場合は、元の URL をそのまま使います（ロガーを渡していれば警告を記録します）。

`PrivateAttachmentChecker` は印を付けるだけで、ストレージ上のオブジェクトの公開範囲は変更しません。S3StoragePlugin の `PrivateAttachmentAclSubscriber` は、アタッチメントのメタデータの生成時に、印の付いたアタッチメントの元ファイルとサムネイルの ACL を `private` にします。

## マルチサイト対応

マルチサイト環境では、ブログ ID に基づいてサブディレクトリを自動的に付与します。`UploadDirSubscriber` のパスと URL のほか、アタッチメントの URL・削除・署名付き URL・移行コマンドのキーも同じです。

| ブログ ID | パス | キー |
|-----------|------|------|
| 1（メインサイト） | `s3://my-bucket/2024/01/photo.jpg` | `2024/01/photo.jpg` |
| 2 | `s3://my-bucket/sites/2/2024/01/photo.jpg` | `sites/2/2024/01/photo.jpg` |
| 3 | `s3://my-bucket/sites/3/2024/01/photo.jpg` | `sites/3/2024/01/photo.jpg` |

WordPress のマルチサイトデフォルトのパス構造（`/sites/{blog_id}/`）をそのまま踏襲します。メインサイト（通常は blog_id = 1）にはサブディレクトリは付与されません。

## MigrateCommand

ローカルファイルシステムからオブジェクトストレージへメディアファイルを移行する WP-CLI コマンドです。`wppack/console` が必要です。

> [!IMPORTANT]
> このコマンドを登録するプラグインはありません（S3StoragePlugin も登録しません）。使うには、次のように自分で登録します。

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

コマンドは `wp_upload_dir()` の `basedir` からファイルを読みます。`UploadDirSubscriber` が有効な環境では `basedir` がストレージを指すため、ローカルのファイルは移行されません。`UploadDirSubscriber` を有効にする前に実行してください。

登録後は、次のように実行します。

```bash
# 全メディアを移行
wp media:migrate-storage

# ドライランで移行対象を確認
wp media:migrate-storage --dry-run

# バッチサイズを指定して移行
wp media:migrate-storage --batch-size=100
```

### 動作

1. `get_posts()` で全 attachment を取得（バッチ単位）
2. 各 attachment の元ファイルとサムネイルを収集
3. ローカルに存在し、ストレージに未存在のファイルのみ転送
4. `writeStream()` でストリーム転送（メモリ効率的）

転送に失敗したファイルがある場合、コマンドは失敗のステータスで終了します。再実行すると、未転送のファイルだけを転送します。`-scaled` 画像の元画像（メタデータの `original_image`）は移行の対象外です。また、転送時に Content-Type は指定しません。

### オプション

| オプション | 説明 | デフォルト |
|-----------|------|----------|
| `--dry-run` | 移行をシミュレート（ファイルはコピーしない） | 無効 |
| `--batch-size` | バッチあたりの処理 attachment 数 | 100 |

## 関連ドキュメント

- [Media コンポーネント](./README.md)
- [Storage コンポーネント](../storage/README.md)
- [StorageStreamWrapper](../storage/stream-wrapper.md)
- [S3StoragePlugin](../../plugins/s3-storage-plugin.md)
