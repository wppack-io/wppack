# Working with archives

English | [日本語](../../ja/components/wpress/archives.md)

How to read, extract, add and delete entries with `WpressArchive`.

## Open an archive

```php
use WPPack\Component\Wpress\WpressArchive;

// Open an existing archive
$archive = new WpressArchive('/path/to/backup.wpress');

// Create a new archive
$archive = new WpressArchive('/path/to/new.wpress', WpressArchive::CREATE);

// Open an encrypted archive
$archive = new WpressArchive('/path/to/encrypted.wpress', password: 'secret');
```

- With `WpressArchive::CREATE`, the contents of an existing file at the same path are deleted.
- Without `CREATE`, an `ArchiveException` is thrown if the file does not exist.
- Write permission for the file is required even if you only read it.

## Read entries

### Get one entry

```php
$entry = $archive->getEntry('database.sql');
$sql = $entry->getContents();
```

If the entry does not exist, an `EntryNotFoundException` is thrown.

`getStream()` returns the contents as a `php://temp` stream. Both `getContents()` and `getStream()` load the whole entry into memory.

### Get all entries

```php
foreach ($archive->getEntries() as $entry) {
    echo $entry->getPath();     // uploads/2024/01/image.jpg
    echo $entry->getName();     // image.jpg
    echo $entry->getPrefix();   // uploads/2024/01
    echo $entry->getSize();     // 102400
    echo $entry->getMTime();    // 1706140800
}

echo count($archive); // Number of entries
```

`getEntries()` returns the entries one at a time, so memory use stays low even for archives with many entries.

## Extract

```php
// All entries
$archive->extractTo('/path/to/destination');

// Only entries whose path starts with themes/ (written to /path/to/wp-content/themes/)
$archive->extractTo('/path/to/wp-content', filter: 'themes/');
```

- Directories are created automatically. The full path in the archive is recreated under the destination, even with `filter`.
- Encrypted and compressed entries are written with their original contents.
- The modification time is the one recorded in the archive.
- If the path of an entry contains `..`, an `ArchiveException` is thrown to prevent writing outside the destination. The entries before it have already been extracted.

## Add

```php
// A file
$archive->addFile('/path/to/image.jpg', 'uploads/2024/01/image.jpg');

// All files in a directory
$archive->addDirectory('/var/www/html/wp-content/uploads/', 'uploads');

// A string
$archive->addFromString('package.json', json_encode($meta));

$archive->close();
```

- The source files are read by `close()`. Do not delete them before that.
- Before `close()`, the results of `getEntries()`, `getEntry()` and `count()` do not include the added entries.
- An entry with the same path is not replaced; a second one is added. To replace an entry, delete it first.

```php
$archive->deleteEntry('package.json');
$archive->addFromString('package.json', json_encode($meta));
$archive->close();
```

## Delete

```php
// By path
$archive->deleteEntry('debug.log');

// By pattern
$archive->deleteEntries('cache/*');
$archive->deleteEntries('*.log');

$archive->close();
```

Patterns are in the format of `fnmatch()`. `*` also matches `/`, so `*.log` matches the `.log` files of every directory, and `cache/*` also matches files in subdirectories.

## Close

`close()` writes the additions and deletions to the file and closes it. Call it even if you only read. After `close()`, the instance cannot be used. To continue, open the archive again.
