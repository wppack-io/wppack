# WPPack Media

[![codecov](https://img.shields.io/codecov/c/github/wppack-io/wppack?component=media)](https://codecov.io/github/wppack-io/wppack)

Media library and attachment management for WordPress: a wrapper for the attachment functions, and replacement of the uploads directory with object storage.

## Installation

```bash
composer require wppack/media
```

## Usage

### AttachmentManager

```php
use WPPack\Component\Media\AttachmentManager;
use WPPack\Component\Media\Exception\AttachmentException;
use WPPack\Component\PostType\PostRepository;

$attachment = new AttachmentManager(new PostRepository());

try {
    $id = $attachment->insert(['post_title' => 'Photo', 'post_mime_type' => 'image/jpeg', 'post_status' => 'inherit'], '2024/01/photo.jpg');
} catch (AttachmentException $e) {
    // handle failure
}
$data = $attachment->prepareForJs($id);
$file = $attachment->getFile($id);
$metadata = $attachment->generateMetadata($id, $file);
$attachment->updateMetadata($id, $metadata);
$existingId = $attachment->findByMeta('_wp_attached_file', '2024/01/photo.jpg');
```

## Storage Integration

The Media component includes built-in support for replacing WordPress uploads with any object storage backend via `StorageAdapterInterface`. Subscriber classes hook into WordPress upload/attachment lifecycle to transparently redirect file operations through the Storage component's stream wrapper.

Key classes:

- `Storage\Subscriber\UploadDirSubscriber` - Rewrites `upload_dir` paths to stream wrapper paths
- `Storage\Subscriber\AttachmentSubscriber` - Handles attachment URLs, file paths, deletion, and metadata
- `Storage\Subscriber\ImageEditorSubscriber` - Registers `StorageImageEditor` for remote image processing
- `Storage\ImageEditor\StorageImageEditor` - Downloads to local temp, processes with Imagick, writes back
- `Storage\Command\MigrateCommand` - WP-CLI command to migrate local uploads to object storage (requires `wppack/console`)
- `Storage\StorageConfiguration` - Storage connection configuration value object
- `Storage\UrlResolver` - Resolves storage keys to CDN or public URLs

For a ready-made S3 setup, install `wppack/s3-storage-plugin`. See the [Storage Integration documentation](../../../docs/components/media/storage.md) for details.

## Documentation

See [docs/components/media/](../../../docs/components/media/) for full documentation.

## License

MIT
