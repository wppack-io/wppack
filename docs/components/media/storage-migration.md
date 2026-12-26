# Migrating to object storage

English | [日本語](../../ja/components/media/storage-migration.md)

How to use the WP-CLI command that migrates local media files to object storage. For the setup after the migration, see [Storage integration](storage.md).

The command requires `wppack/console`.

## 1. Register the command

> [!IMPORTANT]
> No plugin registers this command (S3StoragePlugin does not register it either). Register it as follows.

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

## 2. Migrate

Run the command before you activate `UploadDirSubscriber`. The command reads files from `basedir` of `wp_upload_dir()`. While `UploadDirSubscriber` is active, `basedir` points to the storage, so local files are not migrated.

```bash
# Check what would be migrated
wp media:migrate-storage --dry-run

# Migrate all media
wp media:migrate-storage

# Set the number of attachments per batch
wp media:migrate-storage --batch-size=50
```

| Option | Default | Description |
|---|---|---|
| `--dry-run` | Off | Show what would be migrated, without copying files |
| `--batch-size` | `100` | Number of attachments processed per batch |

## Behavior

1. All attachments are fetched, `--batch-size` at a time.
2. For each attachment, the original file and the thumbnails are migrated.
3. Only files that exist locally and not in the storage are transferred, as a stream with `writeStream()`.

- If a file fails to transfer, the command exits with a failure status. Running it again transfers only the files that have not been transferred.
- The original of a `-scaled` image (`original_image` in the metadata) is not migrated.
- The Content-Type is determined from the file extension.
