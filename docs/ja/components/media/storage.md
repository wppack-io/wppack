# ストレージ連携

[English](../../../components/media/storage.md) | 日本語

WordPress のアップロード先（`wp-content/uploads/`）を、S3、Azure Blob Storage、GCS などのオブジェクトストレージに変更します。[Storage](../storage/README.md) コンポーネントを使用するため、ストレージのプロバイダには依存しません。

S3 を使用する場合は、必要な設定をすべて行う [S3StoragePlugin](../../plugins/s3-storage-plugin.md) を利用できます。

## 仕組み

WordPress のアップロード処理を、フックと stream wrapper で変更します。

```mermaid
flowchart LR
    core["WordPress コアの<br/>アップロード処理"]
    core --> dir["upload_dir フィルター"] --> dirsub["UploadDirSubscriber"] --> path["path と basedir を<br/>stream wrapper のパスに変更<br/>例: s3://my-bucket/2024/01"]
    core --> write["file_put_contents()<br/>fopen() + fwrite()"] --> wrapper["StorageStreamWrapper<br/>（s3:// プロトコル、ルート名はバケット名）"] --> adapter["StorageAdapterInterface<br/>（キー: 2024/01/photo.jpg）"] --> storage[("オブジェクトストレージ")]
    core --> url["wp_get_attachment_url()"] --> attsub["AttachmentSubscriber"] --> cdn["CDN の URL または<br/>publicUrl() に変換"]
    core --> meta["wp_generate_attachment_metadata()"] --> editor["WordPress の GD / Imagick エディター"] -->|"元画像を読み込み、サムネイルを書き込む"| storage
```

WordPress の画像エディター（`WP_Image_Editor_GD` と `WP_Image_Editor_Imagick`）は、stream wrapper のパスを読み書きできるため、追加の設定は不要です。サムネイルと編集した画像は、元画像と同じ場所に保存されます。

## 設定する

### 1. 接続先を定義する

```php
use WPPack\Component\Media\Storage\StorageConfiguration;

$config = new StorageConfiguration(
    protocol: 's3',
    bucket: 'my-bucket',
    cdnUrl: 'https://cdn.example.com/uploads',
);
```

| 引数 | デフォルト | 説明 |
|---|---|---|
| `protocol` | （必須） | stream wrapper のプロトコル |
| `bucket` | （必須） | バケット名。stream wrapper のルート名になる |
| `cdnUrl` | `null` | CDN の URL。`dns-prefetch` の出力に使用する |

### 2. stream wrapper を登録する

バケット名をルート名として、アダプターを登録します。

```php
use WPPack\Component\Storage\Adapter\Storage;
use WPPack\Component\Storage\StreamWrapper\StorageStreamWrapper;

$adapter = Storage::fromDsn('s3://my-bucket.s3.ap-northeast-1.amazonaws.com/wp-content/uploads');

StorageStreamWrapper::register('s3', $adapter, 'my-bucket');

// s3://my-bucket/2024/01/photo.jpg → アダプターのキー 2024/01/photo.jpg
```

ストレージのキーは、アダプターのルートからの相対パスです。`wp-content/uploads` のようなプレフィックスは、この例のようにアダプターの DSN で指定します。Media コンポーネントは、プレフィックスを追加しません。

### 3. 公開 URL の変換方法を定義する

`UrlResolver` は、ストレージのキーを公開 URL に変換します。CDN の URL には、アダプターのルートに対応する URL を指定します。

```php
use WPPack\Component\Media\Storage\UrlResolver;

$resolver = new UrlResolver(
    adapter: $adapter,
    cdnUrl: 'https://cdn.example.com/uploads',
);

$resolver->resolve('2024/01/photo.jpg');
// => https://cdn.example.com/uploads/2024/01/photo.jpg
```

`cdnUrl` を省略した場合は、`$adapter->publicUrl('2024/01/photo.jpg')` の値を返します。

### 4. サブスクライバーを登録する

WordPress のフックへの処理は、[5 つのサブスクライバー](storage-reference.md#サブスクライバー)が行います。DI コンテナにサービスとして登録し、[EventDispatcher](../event-dispatcher/README.md) の `RegisterEventListenersPass` を追加してください。`EventDispatcher` の生成時に、WordPress のフックに登録されます。

## 非公開の添付ファイル

`PrivateAttachmentChecker` で、添付ファイルを非公開に設定します。設定は、投稿メタ `_wppack_private_attachment` に保存されます。

```php
use WPPack\Component\Media\Storage\PrivateAttachmentChecker;

$checker = new PrivateAttachmentChecker();
$checker->setPrivate($attachmentId, true);
$checker->isPrivate($attachmentId); // => true
```

非公開の添付ファイルの URL は、`PrivateAttachmentSubscriber` がアダプターの `temporaryUrl()` で生成した署名付き URL に置き換えられます。

- 署名付き URL の有効期限は 6 時間です。`SignedUrlCache` が、生成した URL をトランジェントに 5 時間キャッシュします。
- URL を生成できない場合は、元の URL を使用します。ロガーを渡している場合は、警告を記録します。

`PrivateAttachmentChecker` は、ストレージのオブジェクトの公開範囲を変更しません。S3StoragePlugin では、`PrivateAttachmentAclSubscriber` が、添付ファイルのメタデータの生成時に、非公開に設定された添付ファイルの元ファイルとサムネイルの ACL を `private` にします。

## マルチサイト

マルチサイトでは、WordPress のデフォルトのパス構造と同じく、サイトごとのディレクトリ（`sites/{blog_id}/`）が自動的に追加されます。メインサイトには追加されません。

| ブログ ID | パス | キー |
|---|---|---|
| 1（メインサイト） | `s3://my-bucket/2024/01/photo.jpg` | `2024/01/photo.jpg` |
| 2 | `s3://my-bucket/sites/2/2024/01/photo.jpg` | `sites/2/2024/01/photo.jpg` |
| 3 | `s3://my-bucket/sites/3/2024/01/photo.jpg` | `sites/3/2024/01/photo.jpg` |

アップロード先のパスと URL のほか、添付ファイルの URL、削除、署名付き URL、[移行コマンド](storage-migration.md)のキーにも適用されます。
