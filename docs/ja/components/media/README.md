# Media

[English](../../../components/media/README.md) | 日本語

WordPress のメディアを扱うコンポーネントです。添付ファイルを操作する `AttachmentManager` と、アップロードの保存先をオブジェクトストレージに変更する[ストレージ連携](storage.md)を提供します。

## 目的別の案内

| 目的 | ページ |
|---|---|
| 添付ファイルを登録、取得、削除する | このページの[最初の添付ファイルを登録する](#最初の添付ファイルを登録する)、[添付ファイルを操作する](#添付ファイルを操作する) |
| アップロードを S3、Azure Blob Storage、GCS などに保存する | [ストレージ連携](storage.md) |
| 既存のファイルをオブジェクトストレージに移行する | [ストレージへの移行](storage-migration.md) |
| ストレージ連携のフックとクラスを調べる | [ストレージ連携のリファレンス](storage-reference.md) |
| アップロードや画像の表示のフックを使用する | [Media Named Hook アトリビュート](../hook/media.md) |

## インストール

```bash
composer require wppack/media
```

## 最初の添付ファイルを登録する

```php
use WPPack\Component\Media\AttachmentManager;
use WPPack\Component\Media\Exception\AttachmentException;
use WPPack\Component\PostType\PostRepository;

$attachment = new AttachmentManager(new PostRepository());

try {
    $id = $attachment->insert([
        'post_title' => 'My Image',
        'post_mime_type' => 'image/jpeg',
        'post_status' => 'inherit',
    ], '2024/01/photo.jpg');
} catch (AttachmentException $e) {
    // 登録に失敗した場合の処理
}
```

`AttachmentException` は `RuntimeException` を継承しています。元の `WP_Error` のコードとメッセージは、`getWpErrorCodes()` と `getWpErrorMessages()` で取得できます。

DI コンテナを使用する場合は、`AttachmentManagerInterface` を型宣言に使用します。

## 添付ファイルを操作する

```php
// JavaScript 向けのデータを取得する
$data = $attachment->prepareForJs($id);

// ファイルのパスを取得する
$file = $attachment->getFile($id);

// メタデータを生成し、保存する
$metadata = $attachment->generateMetadata($id, $file);
$attachment->updateMetadata($id, $metadata);

// メタデータの値で検索する
$existingId = $attachment->findByMeta('_wp_attached_file', '2024/01/photo.jpg');

// 削除する
$attachment->delete($id, force: true);
```

`generateMetadata()` が呼び出す `wp_generate_attachment_metadata()` は、管理画面以外では読み込まれていない場合があります。その場合は、先に `wp-admin/includes/image.php` を読み込んでください。

## AttachmentManager のメソッド

| メソッド | WordPress 関数 | 戻り値 | 説明 |
|---|---|---|---|
| `insert()` | `wp_insert_attachment()` | `int`（失敗時は `AttachmentException`） | 添付ファイルを登録する |
| `delete()` | `wp_delete_attachment()` | `?\WP_Post` | 添付ファイルを削除する |
| `prepareForJs()` | `wp_prepare_attachment_for_js()` | `?array` | JavaScript 向けのデータを返す |
| `getFile()` | `get_attached_file()` | `?string` | ファイルのパスを返す |
| `generateMetadata()` | `wp_generate_attachment_metadata()` | `array` | メタデータを生成する |
| `updateMetadata()` | `wp_update_attachment_metadata()` | `bool` | メタデータを更新する |
| `getMetadata()` | `wp_get_attachment_metadata()` | `?array` | メタデータを返す |
| `findByMeta()` | `get_posts()`（`PostRepositoryInterface::findOneByMeta()` を使用） | `?int` | メタデータの値で添付ファイルを検索する |
