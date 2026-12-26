# Wpress

English | [日本語](../../ja/components/wpress/README.md)

Reads and writes the backup files of All-in-One WP Migration (`.wpress`). It extracts, creates and inspects archives, and adds and deletes entries, without the plugin.

> **Copyright and attribution**
> The `.wpress` format and All-in-One WP Migration are software developed and copyrighted by ServMask Inc. (Copyright (C) 2014-2025 ServMask Inc.). The original plugin is distributed under the GPLv3 license. This component is an independent implementation of the `.wpress` format. It is not official software of ServMask Inc. and is not affiliated with it.

## Where to start

| Goal | Page |
|---|---|
| Extract or inspect a backup | [Read an archive](#read-an-archive) on this page |
| Create the archive of a site | [Create an archive](#create-an-archive) on this page |
| Extract only a part, add and delete entries | [Working with archives](archives.md) |
| Use encrypted or compressed archives | [Encryption and compression](encryption.md) |
| Read and write `package.json` and `multisite.json` | [Metadata](metadata.md) |
| Look up the file format, methods, exceptions and memory use | [Reference](reference.md) |
| Create the database dump | [DatabaseExport](../database-export/README.md) |

## Installation

```bash
composer require wppack/wpress
```

These PHP extensions are needed only for the features listed.

| Extension | Feature |
|---|---|
| `ext-openssl` | Encryption (AES-256-CBC) |
| `ext-zlib` | gzip compression |
| `ext-bz2` | bzip2 compression |

## Read an archive

This example extracts every file.

```php
use WPPack\Component\Wpress\WpressArchive;

$archive = new WpressArchive('/path/to/backup.wpress');
$archive->extractTo('/path/to/destination');
$archive->close();
```

You can also inspect an archive without extracting it. This example prints information about the site and the 10 largest entries.

```php
use WPPack\Component\Wpress\Metadata\PackageMetadata;
use WPPack\Component\Wpress\WpressArchive;

$archive = new WpressArchive('/path/to/backup.wpress');

$meta = PackageMetadata::fromJson($archive->getEntry('package.json')->getContents());

echo "Site: {$meta->siteUrl}\n";
echo "WordPress: {$meta->wordPress?->version}\n";
echo "PHP: {$meta->php?->version}\n";
echo "Database: {$meta->database?->version} ({$meta->database?->charset})\n";
echo 'Encrypted: ' . ($meta->encrypted ? 'yes' : 'no') . "\n";
echo 'Compression: ' . ($meta->compression?->enabled ? $meta->compression->type : 'none') . "\n";
echo 'Entries: ' . count($archive) . "\n";

$sizes = [];
foreach ($archive->getEntries() as $entry) {
    $sizes[$entry->getPath()] = $entry->getSize();
}
arsort($sizes);

foreach (array_slice($sizes, 0, 10, true) as $path => $size) {
    printf("%s (%s bytes)\n", $path, number_format($size));
}

$archive->close();
```

## Create an archive

This example creates an archive with `package.json`, the files of `wp-content` and a database dump. `package.json` comes first, which is the convention of All-in-One WP Migration.

```php
use WPPack\Component\Wpress\Metadata\DatabaseInfo;
use WPPack\Component\Wpress\Metadata\PackageMetadata;
use WPPack\Component\Wpress\Metadata\PhpInfo;
use WPPack\Component\Wpress\Metadata\PluginInfo;
use WPPack\Component\Wpress\Metadata\WordPressInfo;
use WPPack\Component\Wpress\WpressArchive;

$meta = new PackageMetadata(
    siteUrl: get_site_url(),
    homeUrl: get_home_url(),
    plugin: new PluginInfo(version: '1.0.0'),
    wordPress: new WordPressInfo(
        version: get_bloginfo('version'),
        absolute: ABSPATH,
        content: WP_CONTENT_DIR,
    ),
    database: new DatabaseInfo(
        version: $wpdb->db_version(),
        charset: $wpdb->charset,
        prefix: $wpdb->prefix,
    ),
    php: new PhpInfo(version: PHP_VERSION),
);

$archive = new WpressArchive('/tmp/export.wpress', WpressArchive::CREATE);

$archive->addFromString('package.json', json_encode($meta, JSON_PRETTY_PRINT));
$archive->addDirectory(WP_CONTENT_DIR . '/uploads/', 'uploads');
$archive->addDirectory(WP_CONTENT_DIR . '/plugins/', 'plugins');
$archive->addDirectory(WP_CONTENT_DIR . '/themes/', 'themes');
$archive->addFile('/tmp/database.sql', 'database.sql');

$archive->close(); // The entries are written here
```

> [!IMPORTANT]
> Additions and deletions are not written to the file until you call `close()`.

## Requirements

PHP 8.2 or later, WordPress 7.2 or later
