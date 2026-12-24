# Media storage integration

English | [日本語](../../ja/components/media/storage.md)

**Package:** `wppack/media`
**Namespace:** `WPPack\Component\Media\Storage\`

This integration moves WordPress media uploads (`wp-content/uploads/`) to object storage (S3, Azure Blob, GCS, etc.). It uses `StorageAdapterInterface` and `StorageStreamWrapper` of the Storage component, and integrates WordPress media management without depending on a storage provider.

## Overview

The media storage integration changes the WordPress upload flow as follows:

```mermaid
flowchart LR
    core["Upload processing<br/>in WordPress core"]
    core --> dir["upload_dir filter"] --> dirsub["UploadDirSubscriber"] --> path["Rewrites path/basedir to<br/>stream wrapper paths<br/>Example: s3://my-bucket/2024/01"]
    core --> write["file_put_contents()<br/>fopen() + fwrite()"] --> wrapper["StorageStreamWrapper<br/>(s3:// protocol, the root is the bucket name)"] --> adapter["StorageAdapterInterface<br/>(key: 2024/01/photo.jpg)"] --> storage[("Object storage")]
    core --> url["wp_get_attachment_url()"] --> attsub["AttachmentSubscriber"] --> cdn["Converts to the CDN URL<br/>or publicUrl()"]
    core --> meta["wp_generate_attachment_metadata()"] --> editor["GD / Imagick editor of WordPress"] -->|"reads the original, writes the thumbnails"| storage
```

## Subscribers

The media storage integration consists of five subscribers that work through WordPress hooks. Each method has the `#[AsEventListener]` attribute of the EventDispatcher component. When you register them as services in the DI container and add `RegisterEventListenersPass` of the [EventDispatcher component](../event-dispatcher/README.md), they are added to the WordPress hooks when `EventDispatcher` is created. S3StoragePlugin does this setup.

### UploadDirSubscriber

Hooks the `upload_dir` filter and rewrites the WordPress upload paths to stream wrapper paths.

```php
use WPPack\Component\Media\Storage\Subscriber\UploadDirSubscriber;
```

**Filter:** `upload_dir`

| Key | Before | After |
|------|-----------|-----------|
| `path` | `/var/www/html/wp-content/uploads/2024/01` | `s3://my-bucket/2024/01` |
| `basedir` | `/var/www/html/wp-content/uploads` | `s3://my-bucket` |
| `url` | `https://example.com/wp-content/uploads/2024/01` | `https://cdn.example.com/uploads/2024/01` |
| `baseurl` | `https://example.com/wp-content/uploads` | `https://cdn.example.com/uploads` |

`subdir` (the date-based subdirectory: `/2024/01`) keeps the value set by WordPress core. The URLs are the ones the adapter (or the CDN URL of `UrlResolver`) returns; the example above is for an adapter whose root is `uploads`.

### AttachmentSubscriber

Handles the WordPress hooks related to attachments.

```php
use WPPack\Component\Media\Storage\Subscriber\AttachmentSubscriber;
```

| Hook | Method | Behavior |
|--------|---------|------|
| `wp_get_attachment_url` | `filterAttachmentUrl()` | Converts the URL to the CDN URL or the public URL of the storage |
| `get_attached_file` | `filterGetAttachedFile()` | Converts the local path to a stream wrapper path |
| `delete_attachment` | `onDeleteAttachment()` | Deletes the original file and the thumbnails from the storage |
| `wp_generate_attachment_metadata` | `setFilesizeInMeta()` | Sets the size of the file in the storage when the metadata has no filesize |
| `wp_read_image_metadata` | `filterReadImageMetadata()` | For images with a stream wrapper path, replaces the EXIF and other data that was read with `false` |
| `wp_resource_hints` | `filterResourceHints()` | Adds the CDN domain to dns-prefetch |
| `pre_wp_unique_filename_file_list` | `filterUniqueFilenameFileList()` | Generates unique file names from the list of files in the storage |

### SideloadSubscriber

Uploads sideloaded files (such as imports from a URL) to the storage before WordPress moves them with `rename()`, because PHP does not support `rename()` from a local path to a stream wrapper path.

```php
use WPPack\Component\Media\Storage\Subscriber\SideloadSubscriber;
```

**Hook:** `wp_handle_sideload_prefilter`

It saves files in the system temporary directory under a key that starts with `tmp/`, and rewrites `tmp_name` to the stream wrapper path.

### PrivateAttachmentSubscriber

Replaces the URLs of attachments marked as private with signed URLs.

```php
use WPPack\Component\Media\Storage\Subscriber\PrivateAttachmentSubscriber;
```

| Hook | Method | Behavior |
|--------|---------|------|
| `wp_get_attachment_url` (priority: 20) | `filterAttachmentUrl()` | Converts the attachment URL to a signed URL |
| `wp_get_attachment_image_src` | `filterAttachmentImageSrc()` | Converts the image URL to a signed URL |
| `wp_calculate_image_srcset` | `filterImageSrcset()` | Converts each URL in the srcset to a signed URL |

See [Private attachments](#private-attachments) for details.

### PrivacyExportSubscriber

Saves personal data export files to the storage. `ZipArchive` cannot write to a stream wrapper path, so `wp_privacy_exports_dir` points to a local temporary directory only during the export, and the file is uploaded after it is created.

```php
use WPPack\Component\Media\Storage\Subscriber\PrivacyExportSubscriber;
```

**Hooks:** `wp_privacy_personal_data_export_file` (priority: 5 and 20), `wp_privacy_personal_data_export_file_created` (priority: 20)

## Image editing

The image editors of WordPress (`WP_Image_Editor_GD` and `WP_Image_Editor_Imagick`) read and write stream wrapper paths, so no extra setup is needed. Thumbnails and edited images are written to the storage, next to the original.

## StorageConfiguration

A value object that holds the settings of the storage connection.

```php
use WPPack\Component\Media\Storage\StorageConfiguration;

$config = new StorageConfiguration(
    protocol: 's3',           // Protocol of the stream wrapper
    bucket: 'my-bucket',      // Bucket name (root of the stream wrapper)
    cdnUrl: 'https://cdn.example.com',  // CDN URL (optional; used for dns-prefetch)
);
```

### Keys and paths

A storage key is a path relative to the root of the adapter. A prefix such as `wp-content/uploads` belongs to the adapter (for example, the DSN `s3://my-bucket.s3.ap-northeast-1.amazonaws.com/wp-content/uploads`). The Media component does not add a prefix.

Stream wrapper paths start with the bucket name as the root. For this reason, register the protocol with the bucket name as the root:

```php
use WPPack\Component\Storage\StreamWrapper\StorageStreamWrapper;

StorageStreamWrapper::register('s3', $adapter, 'my-bucket');

// s3://my-bucket/2024/01/photo.jpg → adapter key 2024/01/photo.jpg
```

`StorageLocator` converts between keys and paths.

```php
use WPPack\Component\Media\Storage\StorageLocator;

$locator = new StorageLocator($config);
$locator->path('2024/01/photo.jpg');           // => s3://my-bucket/2024/01/photo.jpg
$locator->key('s3://my-bucket/2024/01/photo.jpg'); // => 2024/01/photo.jpg
$locator->uploadKey('2024/01/photo.jpg');      // On site 2 => sites/2/2024/01/photo.jpg
```

A provider-specific configuration class (for example, `S3StorageConfiguration`) can be converted with `toStorageConfiguration()`:

```php
use WPPack\Plugin\S3StoragePlugin\Configuration\S3StorageConfiguration;

$s3Config = S3StorageConfiguration::fromEnvironmentOrOptions();
$storageConfig = $s3Config->toStorageConfiguration();
```

`fromEnvironmentOrOptions()` reads the settings in this order of precedence:

1. The `STORAGE_DSN` constant or environment variable
2. The DSN of the primary storage in the site option `wppack_storage` (shared by the whole network on a multisite)

It throws a `RuntimeException` when neither exists.

## UrlResolver

A resolver that converts a storage key to a public URL. When a CDN URL is configured, it takes precedence. The CDN URL is the URL of the root of the adapter.

```php
use WPPack\Component\Media\Storage\UrlResolver;

$resolver = new UrlResolver(
    adapter: $storageAdapter,
    cdnUrl: 'https://cdn.example.com/uploads',
);

// When a CDN URL is configured:
$resolver->resolve('2024/01/photo.jpg');
// => https://cdn.example.com/uploads/2024/01/photo.jpg

// When the CDN URL is null:
$resolver->resolve('2024/01/photo.jpg');
// => $adapter->publicUrl('2024/01/photo.jpg')
```

## Private attachments

`PrivateAttachmentChecker` keeps whether an attachment is private in the post meta `_wppack_private_attachment`.

```php
use WPPack\Component\Media\Storage\PrivateAttachmentChecker;

$checker = new PrivateAttachmentChecker();
$checker->setPrivate($attachmentId, true);
$checker->isPrivate($attachmentId); // => true
```

For a private attachment, `PrivateAttachmentSubscriber` generates a signed URL with `temporaryUrl()` of the adapter. The URL expires after 6 hours. `SignedUrlCache` caches the generated URL in a transient for 5 hours. When a URL cannot be generated, the original URL is used as is (and a warning is logged if a logger was passed).

`PrivateAttachmentChecker` only marks the attachment; it does not change the visibility of the objects in the storage. When the metadata of a marked attachment is generated, `PrivateAttachmentAclSubscriber` of S3StoragePlugin sets the ACL of the original file and the thumbnails to `private`.

## Multisite support

On a multisite, a subdirectory based on the blog ID is added automatically. This applies to the paths and URLs of `UploadDirSubscriber`, and also to attachment URLs, deletion, signed URLs, and the keys of the migration command.

| Blog ID | Path | Key |
|-----------|------|------|
| 1 (main site) | `s3://my-bucket/2024/01/photo.jpg` | `2024/01/photo.jpg` |
| 2 | `s3://my-bucket/sites/2/2024/01/photo.jpg` | `sites/2/2024/01/photo.jpg` |
| 3 | `s3://my-bucket/sites/3/2024/01/photo.jpg` | `sites/3/2024/01/photo.jpg` |

This follows the default path structure of a WordPress multisite (`/sites/{blog_id}/`). No subdirectory is added for the main site (usually blog_id = 1).

## MigrateCommand

A WP-CLI command that migrates media files from the local file system to object storage. It requires `wppack/console`.

> [!IMPORTANT]
> No plugin registers this command (S3StoragePlugin does not register it either). To use it, register it yourself as follows.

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

The command reads files from `basedir` of `wp_upload_dir()`. Where `UploadDirSubscriber` is active, `basedir` points to the storage, so local files are not migrated. Run the command before you activate `UploadDirSubscriber`.

After registering it, run it as follows.

```bash
# Migrate all media
wp media:migrate-storage

# Check what would be migrated with a dry run
wp media:migrate-storage --dry-run

# Migrate with a specific batch size
wp media:migrate-storage --batch-size=100
```

### Behavior

1. Gets all attachments with `get_posts()` (in batches)
2. Collects the original file and thumbnails of each attachment
3. Transfers only the files that exist locally and do not exist in the storage
4. Transfers as a stream with `writeStream()` (memory efficient)

If any file fails to transfer, the command exits with a failure status. Running it again transfers only the files that have not been transferred. The original image of a `-scaled` image (`original_image` in the metadata) is not migrated. The Content-Type is determined from the file extension.

### Options

| Option | Description | Default |
|-----------|------|----------|
| `--dry-run` | Simulates the migration (copies no files) | Off |
| `--batch-size` | Number of attachments processed per batch | 100 |

## Related documentation

- [Media component](./README.md)
- [Storage component](../storage/README.md)
- [StorageStreamWrapper](../storage/stream-wrapper.md)
- [S3StoragePlugin](../../plugins/s3-storage-plugin.md)
