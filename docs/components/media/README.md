# Media

English | [日本語](../../ja/components/media/README.md)

Works with WordPress media. It provides `AttachmentManager`, which manages attachments, and the [storage integration](storage.md), which saves uploads to object storage.

## Where to start

| Goal | Page |
|---|---|
| Register, get and delete attachments | [Registering your first attachment](#registering-your-first-attachment) and [Working with attachments](#working-with-attachments) on this page |
| Save uploads to S3, Azure Blob Storage, GCS and others | [Storage integration](storage.md) |
| Migrate existing files to object storage | [Migrating to object storage](storage-migration.md) |
| Look up the hooks and classes of the storage integration | [Storage integration reference](storage-reference.md) |
| Use the hooks for uploads and image output | [Media named hook attributes](../hook/media.md) |

## Installation

```bash
composer require wppack/media
```

## Registering your first attachment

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
    // Handle the failure
}
```

`AttachmentException` extends `RuntimeException`. `getWpErrorCodes()` and `getWpErrorMessages()` return the codes and messages of the original `WP_Error`.

With a DI container, use `AttachmentManagerInterface` in type declarations.

## Working with attachments

```php
// Get the data for JavaScript
$data = $attachment->prepareForJs($id);

// Get the file path
$file = $attachment->getFile($id);

// Generate and save the metadata
$metadata = $attachment->generateMetadata($id, $file);
$attachment->updateMetadata($id, $metadata);

// Search by a metadata value
$existingId = $attachment->findByMeta('_wp_attached_file', '2024/01/photo.jpg');

// Delete
$attachment->delete($id, force: true);
```

`generateMetadata()` calls `wp_generate_attachment_metadata()`, which may not be loaded outside the admin. In that case, load `wp-admin/includes/image.php` first.

## AttachmentManager methods

| Method | WordPress function | Returns | Description |
|---|---|---|---|
| `insert()` | `wp_insert_attachment()` | `int` (`AttachmentException` on failure) | Register an attachment |
| `delete()` | `wp_delete_attachment()` | `?\WP_Post` | Delete an attachment |
| `prepareForJs()` | `wp_prepare_attachment_for_js()` | `?array` | Get the data for JavaScript |
| `getFile()` | `get_attached_file()` | `?string` | Get the file path |
| `generateMetadata()` | `wp_generate_attachment_metadata()` | `array` | Generate the metadata |
| `updateMetadata()` | `wp_update_attachment_metadata()` | `bool` | Update the metadata |
| `getMetadata()` | `wp_get_attachment_metadata()` | `?array` | Get the metadata |
| `findByMeta()` | `get_posts()` (through `PostRepositoryInterface::findOneByMeta()`) | `?int` | Search for an attachment by a metadata value |
