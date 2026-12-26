# Storage integration reference

English | [日本語](../../ja/components/media/storage-reference.md)

Lists the subscribers and classes of the storage integration. For how to use them, see [Storage integration](storage.md).

## Subscribers

The namespace is `WPPack\Component\Media\Storage\Subscriber`. `#[AsEventListener]` of [EventDispatcher](../event-dispatcher/README.md) registers each method on a WordPress hook. The priority is `10` unless stated otherwise.

### UploadDirSubscriber

Changes the upload paths to stream wrapper paths on the `upload_dir` filter.

| Key | Before | After |
|---|---|---|
| `path` | `/var/www/html/wp-content/uploads/2024/01` | `s3://my-bucket/2024/01` |
| `basedir` | `/var/www/html/wp-content/uploads` | `s3://my-bucket` |
| `url` | `https://example.com/wp-content/uploads/2024/01` | `https://cdn.example.com/uploads/2024/01` |
| `baseurl` | `https://example.com/wp-content/uploads` | `https://cdn.example.com/uploads` |

`subdir` (the date-based subdirectory, such as `/2024/01`) does not change. The URLs are the values of `UrlResolver`. In this example, `cdnUrl` of `UrlResolver` is `https://cdn.example.com/uploads`.

### AttachmentSubscriber

Handles the hooks related to attachments.

| Hook | Method | Behavior |
|---|---|---|
| `wp_get_attachment_url` | `filterAttachmentUrl()` | Converts the URL to the CDN URL or the public URL of the storage |
| `get_attached_file` | `filterGetAttachedFile()` | Converts the local path to a stream wrapper path |
| `delete_attachment` | `onDeleteAttachment()` | Deletes the original file and the thumbnails from the storage |
| `wp_generate_attachment_metadata` | `setFilesizeInMeta()` | Sets the size of the file in the storage if the metadata has no `filesize` |
| `wp_read_image_metadata` | `filterReadImageMetadata()` | For images with a stream wrapper path, replaces the EXIF and other data that was read with `false` |
| `wp_resource_hints` | `filterResourceHints()` | Adds the CDN domain to `dns-prefetch` |
| `pre_wp_unique_filename_file_list` | `filterUniqueFilenameFileList()` | Uses the list of files in the storage to generate unique file names |

### SideloadSubscriber

Uploads sideloaded files (such as files imported from a URL) to the storage on the `wp_handle_sideload_prefilter` filter. WordPress moves these files with `rename()`, and PHP does not support `rename()` from a local path to a stream wrapper path.

It saves a file in the system temporary directory under a key that starts with `tmp/`, and changes `tmp_name` to the stream wrapper path.

### PrivateAttachmentSubscriber

Replaces the URLs of [private attachments](storage.md#private-attachments) with signed URLs.

| Hook | Method | Behavior |
|---|---|---|
| `wp_get_attachment_url` (priority 20) | `filterAttachmentUrl()` | Converts the attachment URL |
| `wp_get_attachment_image_src` | `filterAttachmentImageSrc()` | Converts the image URL |
| `wp_calculate_image_srcset` | `filterImageSrcset()` | Converts each URL in the `srcset` |

### PrivacyExportSubscriber

Saves personal data export files to the storage. `ZipArchive` cannot write to a stream wrapper path, so `wp_privacy_exports_dir` points to a local temporary directory during the export only, and the file is uploaded after it is created.

| Hook | Priority | Behavior |
|---|---|---|
| `wp_privacy_personal_data_export_file` | 5 | Changes the export directory to a local temporary directory |
| `wp_privacy_personal_data_export_file` | 20 | Restores the export directory |
| `wp_privacy_personal_data_export_file_created` | 20 | Uploads the file and deletes the temporary directory |

## StorageLocator

Converts between storage keys and stream wrapper paths.

```php
use WPPack\Component\Media\Storage\StorageLocator;

$locator = new StorageLocator($config);
$locator->path('2024/01/photo.jpg');               // => s3://my-bucket/2024/01/photo.jpg
$locator->key('s3://my-bucket/2024/01/photo.jpg'); // => 2024/01/photo.jpg
$locator->uploadKey('2024/01/photo.jpg');          // On blog ID 2 => sites/2/2024/01/photo.jpg
```

## Provider-specific configuration classes

`toStorageConfiguration()` converts the `S3StorageConfiguration` of S3StoragePlugin to a `StorageConfiguration`.

```php
use WPPack\Plugin\S3StoragePlugin\Configuration\S3StorageConfiguration;

$s3Config = S3StorageConfiguration::fromEnvironmentOrOptions();
$storageConfig = $s3Config->toStorageConfiguration();
```

`fromEnvironmentOrOptions()` looks for the settings in this order. If neither exists, a `RuntimeException` is thrown.

1. The `STORAGE_DSN` constant or environment variable
2. The DSN of the primary storage in the site option `wppack_storage` (shared by the network on a multisite)

## Other classes

The namespace is `WPPack\Component\Media\Storage`.

| Class | Description |
|---|---|
| `StorageConfiguration` | [Connection settings](storage.md#1-define-the-connection) |
| `UrlResolver` | [Conversion from keys to public URLs](storage.md#3-define-the-conversion-to-public-urls) |
| `PrivateAttachmentChecker` | [Saves and checks the private mark](storage.md#private-attachments) |
| `SignedUrlCache` | Cache of signed URLs |
| `Command\MigrateCommand` | [Migration command](storage-migration.md) |
