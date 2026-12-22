# Wpress component

English | [日本語](../../ja/components/wpress/README.md)

**Package:** `wppack/wpress`
**Namespace:** `WPPack\Component\Wpress\`
**Category:** Utility

This component works with the `.wpress` archive format used by All-in-One WP Migration. It reads and writes `.wpress` files and adds and deletes entries through an interface similar to `ZipArchive`.

> **Copyright and attribution**
> The `.wpress` format and All-in-One WP Migration are software developed and copyrighted by ServMask Inc. (Copyright (C) 2014-2025 ServMask Inc.). The original plugin is distributed under the GPLv3 license. This component is an independent implementation of the `.wpress` format. It is not official software of ServMask Inc. and is not affiliated with it.

## Installation

```bash
composer require wppack/wpress
```

PHP 8.2 or later and WordPress 7.2 or later (`wordpress/core-implementation: ^7.2`) are required. No other library is used. Encryption needs `ext-openssl`, gzip compression needs `ext-zlib`, and bzip2 compression needs `ext-bz2`.

## Basic concepts

### Before (the traditional approach)

```php
// Reading a .wpress file — parse the binary format by hand
$handle = fopen('backup.wpress', 'rb');
while (!feof($handle)) {
    $data = fread($handle, 4377);
    $header = unpack('a255name/a14size/a12mtime/a4088prefix/a8crc32', $data);
    $header = array_map('trim', $header);
    if ($header['name'] === '') break;

    $content = fread($handle, (int) $header['size']);
    file_put_contents("/dest/{$header['prefix']}/{$header['name']}", $content);
}
fclose($handle);
```

### After (WPPack)

```php
use WPPack\Component\Wpress\WpressArchive;

$archive = new WpressArchive('backup.wpress');
$archive->extractTo('/dest');
$archive->close();
```

## Why the `.wpress` format

### An open source archive format

`.wpress` is an open source archive format. ServMask Inc., the developer of All-in-One WP Migration (AI1WM), describes it on its website as "our open source archive format".

> "Export your site into one tidy bundle using WPRESS, our open source archive format."
> — [servmask.com](https://www.servmask.com/)

The AI1WM plugin itself is published under GPLv3, and the format specification can be read completely from its source code. Independent implementations exist in several languages, including Go ([yani-/wpress](https://github.com/yani-/wpress)), Python ([kugland/wpressarc](https://github.com/kugland/wpressarc)), and Rust (wpress-oxide).

### The de facto standard for WordPress migration

AI1WM is the most widely used WordPress migration plugin, with more than 5 million active installations. Working with the `.wpress` format directly makes the following possible:

- **Use existing backups**: read and extract the `.wpress` backups that people already have, without depending on the AI1WM plugin
- **Avoid vendor lock-in**: create, edit, and inspect backups from code
- **Build toolchains**: add `.wpress` operations to CI/CD pipelines and custom scripts

### Designed for low-memory environments

`.wpress` is designed so that large sites can be processed as a stream in constrained PHP environments such as shared hosting:

- **Sequential structure**: a tar-like repetition of "header + content" that can be processed by reading from start to end (unlike ZIP, there is no central directory at the end)
- **Encryption and compression in chunks**: AES-256-CBC encryption and gzip / bzip2 compression work on 512KB chunks, so the format lets even large files be processed chunk by chunk
- **WordPress metadata**: `package.json` holds the site URL, WordPress version, database information, and so on, which keeps the information needed for a migration in one place

## The `.wpress` file format

`.wpress` is a binary archive format specific to All-in-One WP Migration. It has a sequential structure close to tar: a fixed-length header (4377 bytes) followed by the file content, repeated. There is no magic number and no global header.

```
archive.wpress
├── package.json    ← metadata (site information, encryption settings)
├── uploads/        ← media files
├── plugins/        ← plugin files
├── themes/         ← theme files
├── database.sql    ← database dump
└── [EOF Block]     ← 4377 NUL bytes
```

File paths are relative to `wp-content/` (`wp-content/uploads/a.jpg` is `uploads/a.jpg`).

### Header structure

| Field | Size | Content |
|-----------|--------|------|
| `name` | 255 bytes | File name (base name only) |
| `size` | 14 bytes | File size (decimal ASCII) |
| `mtime` | 12 bytes | Unix timestamp (decimal ASCII) |
| `prefix` | 4088 bytes | Directory path (`.` for the root) |
| `crc32` | 8 bytes | CRC32 checksum (optional) |

This component does not verify `crc32` and leaves it empty when writing.

> [!NOTE]
> For the detailed binary format, see the [.wpress file format specification](../../specifications/wpress-format.md) (Japanese).

## WpressArchive

The main class for working with `.wpress` files. Like `ZipArchive`, one class opens, reads, adds, and deletes. It implements `\Countable`, so `count()` returns the number of entries.

### Opening an archive

```php
use WPPack\Component\Wpress\WpressArchive;

// Open an existing archive
$archive = new WpressArchive('/path/to/backup.wpress');

// Create a new archive
$archive = new WpressArchive('/path/to/new.wpress', WpressArchive::CREATE);

// With a password (encrypted archive)
$archive = new WpressArchive('/path/to/encrypted.wpress', password: 'secret');
```

| Parameter | Type | Default | Description |
|-----------|------|----------|------|
| `$path` | `string` | — | Path of the archive file |
| `$flags` | `int` | `0` | `WpressArchive::CREATE` creates a new archive |
| `$password` | `?string` | `null` | Encryption password |

- With `WpressArchive::CREATE`, an existing file at the same path is emptied and created again.
- Without `CREATE`, a missing file raises `ArchiveException`. The file is opened in read-write mode even if you only read it, so write permission is required.

### Reading entries

#### Listing entries (generator)

`getEntries()` returns a generator. It yields one entry at a time, so memory use stays low even for archives with tens of thousands of entries:

```php
$archive = new WpressArchive('/path/to/backup.wpress');

foreach ($archive->getEntries() as $entry) {
    echo $entry->getPath();     // uploads/2024/01/image.jpg
    echo $entry->getName();     // image.jpg
    echo $entry->getPrefix();   // uploads/2024/01
    echo $entry->getSize();     // 102400
    echo $entry->getMTime();    // 1706140800
}
```

#### Getting a specific entry

`getEntry()` provides random access through a lazy index. The first call scans the archive and builds an index of header offsets; later calls reuse it:

```php
$entry = $archive->getEntry('database.sql');
$sql = $entry->getContents();

// EntryNotFoundException if the entry does not exist
try {
    $entry = $archive->getEntry('nonexistent.txt');
} catch (\WPPack\Component\Wpress\Exception\EntryNotFoundException $e) {
    // The entry was not found
}
```

#### Number of entries

```php
echo count($archive); // 1234
echo $archive->count(); // same result
```

### WpressEntry

Represents a single entry in the archive. The content is read only when you access it.

```php
$entry = $archive->getEntry('database.sql');

// Metadata (available immediately)
$entry->getPath();    // 'database.sql'
$entry->getName();    // 'database.sql' (base name)
$entry->getPrefix();  // '.' (for an entry at the root)
$entry->getSize();    // number of bytes after encryption/compression
$entry->getMTime();   // Unix timestamp

// Reading the content (read from the file handle on access)
$contents = $entry->getContents();  // as a string (decrypted and decompressed automatically)

// As a stream
$stream = $entry->getStream();      // php://temp stream resource
while (!feof($stream)) {
    $chunk = fread($stream, 8192);
    // ... process the chunk
}
fclose($stream);
```

> [!NOTE]
> `getContents()` can be called several times for the same entry. Each call seeks in the file handle and reads again. `getStream()` calls `getContents()` internally, so either way the whole entry is loaded into memory.

### Extracting entries

```php
$archive = new WpressArchive('/path/to/backup.wpress');

// Extract all entries
$archive->extractTo('/path/to/destination');

// Extract only entries under a path (prefix match)
$archive->extractTo('/path/to/destination', filter: 'uploads/');

// Extract only the themes (written under /path/to/wp-content/themes/)
$archive->extractTo('/path/to/wp-content', filter: 'themes/');
```

What happens during extraction:

- The directory structure is created automatically (`mkdir` recursive)
- The full path in the archive is recreated under the destination, even with a filter
- Entries are written one at a time, each after it is loaded into memory completely
- The original modification time (mtime) is restored
- Encrypted/compressed entries are decrypted and decompressed automatically

An entry whose path contains `..` would be written outside the destination, so `extractTo()` throws an `ArchiveException` when it reaches one. The entries before it have already been extracted.

### Adding entries

```php
$archive = new WpressArchive('/path/to/backup.wpress');

// Add a file
$archive->addFile('/absolute/path/to/image.jpg', 'uploads/2024/01/image.jpg');

// Add a whole directory (scanned recursively)
$archive->addDirectory('/var/www/html/wp-content/uploads/', 'uploads');

// Add an entry from a string (for small data such as package.json)
$archive->addFromString('package.json', json_encode($meta));

// Save (changes are not final until you call close())
$archive->close();
```

Added files are read when `close()` runs. Do not delete the source files before that. `getEntries()`, `getEntry()`, and `count()` do not include the additions.

If an entry with the same path already exists, it is not replaced; a second one is added. To replace an entry, call `deleteEntry()` first:

```php
$archive->deleteEntry('package.json');
$archive->addFromString('package.json', json_encode($meta));
```

#### How appending is optimized

When you only add entries (no deletions), the archive seeks to the position of the EOF marker and writes over it, so existing entries are not rewritten.

### Deleting entries

```php
$archive = new WpressArchive('/path/to/backup.wpress');

// Delete a specific entry
$archive->deleteEntry('debug.log');

// Delete by pattern (fnmatch format)
$archive->deleteEntries('cache/*');

// Delete with several patterns
$archive->deleteEntries('*.log');
$archive->deleteEntries('upgrade/*');

$archive->close();
```

The `*` in `deleteEntries()` also matches `/`. `*.log` matches `.log` files in every directory, and `cache/*` also matches files in subdirectories.

Deletion uses a deferred rewrite. `deleteEntry()` / `deleteEntries()` only mark entries for deletion, and the actual rewrite happens in `close()`:

1. Copy every entry that is not marked for deletion to a temporary file (`<archive path>.tmp`)
2. Write any newly added entries to it as well
3. Replace the archive atomically with `rename()`

### Lifecycle

```php
$archive = new WpressArchive('backup.wpress');

// Clean up with close() even if you only read
$archive->close();

// Without changes, close() only closes the file handle (no I/O)
```

> [!IMPORTANT]
> Additions and deletions are not written to the file unless you call `close()`. After `close()` you cannot use the same instance. Open the archive again to continue working on it.

## Encryption and compression

The component supports the encrypted/compressed archives exported by the premium version of All-in-One WP Migration.

### Reading an encrypted archive

```php
// Open the archive with its password
$archive = new WpressArchive('encrypted-backup.wpress', password: 'my-secret');

// Entries are decrypted automatically
$entry = $archive->getEntry('database.sql');
$sql = $entry->getContents(); // plaintext SQL

// package.json and multisite.json are always plaintext (readable without a password)
$archive2 = new WpressArchive('encrypted-backup.wpress');
$meta = $archive2->getEntry('package.json')->getContents(); // OK
```

`getContents()` on an encrypted entry without a password does not throw; it returns the data still encrypted.

### Reading an archive that is only compressed

A compressed archive without encryption needs no password. Entries are decompressed according to the settings in `package.json`:

```php
$archive = new WpressArchive('compressed-backup.wpress');
$sql = $archive->getEntry('database.sql')->getContents(); // decompressed SQL
```

### Creating an encrypted archive

```php
$archive = new WpressArchive('encrypted.wpress', WpressArchive::CREATE, password: 'secret');

// package.json is always written as plaintext (required by the format)
$archive->addFromString('package.json', json_encode([
    'SiteURL' => 'https://example.com',
    'HomeURL' => 'https://example.com',
    'Encrypted' => true,
]));

// Other entries are encrypted automatically
$archive->addFile('/path/to/dump.sql', 'database.sql');
$archive->close();
```

`CREATE` with a password always means encryption only. Whether to compress is decided by the `package.json` present when the archive is opened. To create a compressed archive, save only `package.json` first and then open the archive again:

```php
$archive = new WpressArchive('compressed.wpress', WpressArchive::CREATE);
$archive->addFromString('package.json', json_encode([
    'SiteURL' => 'https://example.com',
    'HomeURL' => 'https://example.com',
    'Encrypted' => true,
    'Compression' => ['Enabled' => true, 'Type' => 'gzip'],
]));
$archive->close();

$archive = new WpressArchive('compressed.wpress', password: 'secret');
$archive->addFile('/path/to/dump.sql', 'database.sql');
$archive->close();
```

### The four combinations of encryption and compression

When you open an archive, the ContentProcessor is chosen from the `Encrypted` and `Compression` fields of `package.json`. Encrypted archives need `password`:

| `Encrypted` | `Compression.Enabled` | Processing | Chunk format |
|-------------|----------------------|------|------------------|
| `false` | `false` | None (plaintext) | Raw data |
| `true` | `false` | AES-256-CBC | `[IV][encrypted data]` |
| `false` | `true` | gzip / bzip2 | `[size][compressed data]` |
| `true` | `true` | Compress → encrypt | `[size][IV][encrypted compressed data]` |

- **Encryption**: AES-256-CBC, the key is `substr(sha1($password, true), 0, 16)`, with a random IV for each chunk
- **Compression**: `gzcompress()` / `bzcompress()` at level 9
- **Chunk size**: processed in units of 512KB (524,288 bytes)
- **Excluded**: entries whose file name is `package.json` or `multisite.json` are always plaintext, in any directory

## Metadata value objects

These value objects give type-safe access to the structure of `package.json` and `multisite.json`. All of them are immutable and implement `\JsonSerializable`. The JSON keys are PascalCase, compatible with AI1WM (only `ServerInfo` uses `.htaccess` and `web.config`). `fromArray()` creates an object from an array. `PackageMetadata` and `MultisiteMetadata` also have `fromJson()`, which throws `\JsonException` for invalid JSON.

### PackageMetadata (package.json)

Represents the metadata of an archive: site URL, WordPress version, database information, encryption settings, and so on:

```php
use WPPack\Component\Wpress\Metadata\PackageMetadata;
use WPPack\Component\Wpress\WpressArchive;

// Read from an archive
$archive = new WpressArchive('backup.wpress');
$json = $archive->getEntry('package.json')->getContents();
$meta = PackageMetadata::fromJson($json);

echo $meta->siteUrl;                    // https://example.com
echo $meta->homeUrl;                    // https://example.com
echo $meta->wordPress->version;         // 6.4.2
echo $meta->wordPress->absolute;        // /var/www/html/
echo $meta->database->charset;          // utf8mb4
echo $meta->database->prefix;           // wp_
echo $meta->php->version;               // 8.1.0
echo $meta->plugin->version;            // 7.102 (AI1WM version)
echo $meta->template;                   // flavor (active theme)
echo $meta->stylesheet;                 // flavor-child

// Encryption/compression information
if ($meta->encrypted) {
    echo "Encrypted: " . $meta->encryptedSignature;
}
if ($meta->compression?->enabled) {
    echo "Compression: " . $meta->compression->type; // gzip or bzip2
}
```

#### Building PackageMetadata

```php
use WPPack\Component\Wpress\Metadata\PackageMetadata;
use WPPack\Component\Wpress\Metadata\WordPressInfo;
use WPPack\Component\Wpress\Metadata\DatabaseInfo;
use WPPack\Component\Wpress\Metadata\PhpInfo;
use WPPack\Component\Wpress\Metadata\PluginInfo;
use WPPack\Component\Wpress\Metadata\ServerInfo;

$meta = new PackageMetadata(
    siteUrl: get_site_url(),
    homeUrl: get_home_url(),
    internalSiteUrl: get_option('siteurl'),
    internalHomeUrl: get_option('home'),
    plugin: new PluginInfo(version: '7.102'),
    wordPress: new WordPressInfo(
        version: get_bloginfo('version'),
        absolute: ABSPATH,
        content: WP_CONTENT_DIR,
        plugins: WP_PLUGIN_DIR,
        themes: [get_theme_root()],
        uploads: wp_upload_dir()['basedir'],
        uploadsUrl: wp_upload_dir()['baseurl'],
    ),
    database: new DatabaseInfo(
        version: $wpdb->db_version(),
        charset: $wpdb->charset,
        collate: $wpdb->collate,
        prefix: $wpdb->prefix,
    ),
    php: new PhpInfo(
        version: PHP_VERSION,
        system: PHP_OS,
        integer: PHP_INT_SIZE,
    ),
    plugins: get_option('active_plugins', []),
    template: get_option('template'),
    stylesheet: get_option('stylesheet'),
    server: new ServerInfo(
        htaccess: file_exists(ABSPATH . '.htaccess')
            ? base64_encode(file_get_contents(ABSPATH . '.htaccess'))
            : null,
    ),
);

// Serialize to JSON
$json = json_encode($meta, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);

// Write to the archive
$archive->addFromString('package.json', $json);
```

#### PackageMetadata fields

| Property | Type | JSON key | Description |
|-----------|------|----------|------|
| `siteUrl` | `string` | `SiteURL` | `site_url()` |
| `homeUrl` | `string` | `HomeURL` | `home_url()` |
| `internalSiteUrl` | `?string` | `InternalSiteURL` | Raw value in the database |
| `internalHomeUrl` | `?string` | `InternalHomeURL` | Raw value in the database |
| `replace` | `?ReplaceInfo` | `Replace` | User-defined replacements |
| `noSpamComments` | `?bool` | `NoSpamComments` | Exclude spam comments |
| `noPostRevisions` | `?bool` | `NoPostRevisions` | Exclude revisions |
| `noMedia` | `?bool` | `NoMedia` | Exclude media |
| `noThemes` | `?bool` | `NoThemes` | Exclude themes |
| `noInactiveThemes` | `?bool` | `NoInactiveThemes` | Exclude inactive themes |
| `noMustUsePlugins` | `?bool` | `NoMustUsePlugins` | Exclude must-use plugins |
| `noPlugins` | `?bool` | `NoPlugins` | Exclude plugins |
| `noInactivePlugins` | `?bool` | `NoInactivePlugins` | Exclude inactive plugins |
| `noCache` | `?bool` | `NoCache` | Exclude the cache |
| `noDatabase` | `?bool` | `NoDatabase` | Exclude the database |
| `noEmailReplace` | `?bool` | `NoEmailReplace` | Do not replace email domains |
| `plugin` | `?PluginInfo` | `Plugin` | AI1WM version information |
| `wordPress` | `?WordPressInfo` | `WordPress` | WordPress environment |
| `database` | `?DatabaseInfo` | `Database` | Database information |
| `php` | `?PhpInfo` | `PHP` | PHP environment |
| `plugins` | `?list<string>` | `Plugins` | Active plugins |
| `template` | `?string` | `Template` | Active template |
| `stylesheet` | `?string` | `Stylesheet` | Active stylesheet |
| `uploads` | `?string` | `Uploads` | `upload_path` option |
| `uploadsUrl` | `?string` | `UploadsURL` | `upload_url_path` option |
| `server` | `?ServerInfo` | `Server` | .htaccess / web.config (base64) |
| `encrypted` | `?bool` | `Encrypted` | Encryption flag |
| `encryptedSignature` | `?string` | `EncryptedSignature` | Signature for verifying the password |
| `compression` | `?CompressionInfo` | `Compression` | Compression settings |

> [!NOTE]
> `json_encode()` omits the `null` fields of `PackageMetadata`. This keeps the output compatible with the AI1WM format.

#### Sub-objects

**WordPressInfo**:

| Property | JSON key | Description |
|-----------|----------|------|
| `version` | `Version` | WordPress version |
| `absolute` | `Absolute` | `ABSPATH` |
| `content` | `Content` | `WP_CONTENT_DIR` |
| `plugins` | `Plugins` | `WP_PLUGIN_DIR` |
| `themes` | `Themes` | Array of theme root paths |
| `uploads` | `Uploads` | Upload directory |
| `uploadsUrl` | `UploadsURL` | Upload URL |

**DatabaseInfo**:

| Property | JSON key | Description |
|-----------|----------|------|
| `version` | `Version` | MySQL/MariaDB version |
| `charset` | `Charset` | Character set |
| `collate` | `Collate` | Collation |
| `prefix` | `Prefix` | Table prefix |
| `excludedTables` | `ExcludedTables` | Excluded tables |
| `includedTables` | `IncludedTables` | Included tables |

**PhpInfo**:

| Property | JSON key | Description |
|-----------|----------|------|
| `version` | `Version` | PHP version |
| `system` | `System` | OS name (`PHP_OS`) |
| `integer` | `Integer` | Integer size (`PHP_INT_SIZE`) |

**PluginInfo**:

| Property | JSON key | Description |
|-----------|----------|------|
| `version` | `Version` | Version of the AI1WM plugin |

**ServerInfo**:

| Property | JSON key | Description |
|-----------|----------|------|
| `htaccess` | `.htaccess` | Content of `.htaccess` (base64) |
| `webConfig` | `web.config` | Content of `web.config` (base64) |

**ReplaceInfo**:

| Property | JSON key | Description |
|-----------|----------|------|
| `oldValues` | `OldValues` | List of values to replace |
| `newValues` | `NewValues` | List of replacement values |

**CompressionInfo**:

| Property | JSON key | Description |
|-----------|----------|------|
| `enabled` | `Enabled` | Whether compression is enabled |
| `type` | `Type` | `gzip` or `bzip2` |

### MultisiteMetadata (multisite.json)

Represents the metadata of a multisite installation:

```php
use WPPack\Component\Wpress\Metadata\MultisiteMetadata;
use WPPack\Component\Wpress\WpressArchive;

// Read from an archive
$archive = new WpressArchive('multisite-backup.wpress');
$json = $archive->getEntry('multisite.json')->getContents();
$multisite = MultisiteMetadata::fromJson($json);

echo $multisite->network;   // true
echo count($multisite->sites);  // number of sites

foreach ($multisite->sites as $site) {
    echo $site->blogId;     // 1, 2, 3, ...
    echo $site->siteUrl;    // https://example.com
    echo $site->domain;     // example.com
    echo $site->path;       // /
    echo $site->template;   // theme name
    echo $site->wordPress->uploads;     // upload path
    echo $site->wordPress->uploadsUrl;  // upload URL
}

// Network-activated plugins
foreach ($multisite->plugins as $plugin) {
    echo $plugin; // sitewide-plugin/sitewide-plugin.php
}

// Super admins
foreach ($multisite->admins as $admin) {
    echo $admin; // admin, superadmin
}
```

#### Building MultisiteMetadata

```php
use WPPack\Component\Wpress\Metadata\MultisiteMetadata;
use WPPack\Component\Wpress\Metadata\SiteInfo;
use WPPack\Component\Wpress\Metadata\SiteWordPressInfo;

$multisite = new MultisiteMetadata(
    network: true,
    sites: [
        new SiteInfo(
            blogId: 1,
            siteId: 1,
            langId: 0,
            siteUrl: 'https://example.com',
            homeUrl: 'https://example.com',
            domain: 'example.com',
            path: '/',
            plugins: ['akismet/akismet.php'],
            template: 'flavor',
            stylesheet: 'flavor-child',
            wordPress: new SiteWordPressInfo(
                uploads: '/var/www/html/wp-content/uploads',
                uploadsUrl: 'https://example.com/wp-content/uploads',
            ),
        ),
        new SiteInfo(
            blogId: 2,
            siteId: 1,
            siteUrl: 'https://example.com/blog',
            homeUrl: 'https://example.com/blog',
            domain: 'example.com',
            path: '/blog/',
            wordPress: new SiteWordPressInfo(
                uploads: '/var/www/html/wp-content/uploads/sites/2',
                uploadsUrl: 'https://example.com/wp-content/uploads/sites/2',
            ),
        ),
    ],
    plugins: ['sitewide-plugin/sitewide-plugin.php'],
    admins: ['admin', 'superadmin'],
);

$json = json_encode($multisite, JSON_PRETTY_PRINT);
$archive->addFromString('multisite.json', $json);
```

#### MultisiteMetadata fields

| Property | Type | JSON key | Description |
|-----------|------|----------|------|
| `network` | `bool` | `Network` | `true` = export of the whole network, `false` = export of selected subsites |
| `networks` | `list<array>` | `Networks` | List of networks (plain arrays) |
| `sites` | `list<SiteInfo>` | `Sites` | List of sites |
| `plugins` | `list<string>` | `Plugins` | Network-activated plugins |
| `admins` | `list<string>` | `Admins` | User names of the super admins |

#### SiteInfo fields

| Property | JSON key | Description |
|-----------|----------|------|
| `blogId` | `BlogID` | Blog ID (main site = 1) |
| `siteId` | `SiteID` | Network ID |
| `langId` | `LangID` | Language ID |
| `siteUrl` | `SiteURL` | Site URL |
| `homeUrl` | `HomeURL` | Home URL |
| `domain` | `Domain` | Domain |
| `path` | `Path` | Path |
| `plugins` | `Plugins` | Plugins active on this site |
| `template` | `Template` | Active template |
| `stylesheet` | `Stylesheet` | Active stylesheet |
| `uploads` | `Uploads` | `upload_path` option |
| `uploadsUrl` | `UploadsURL` | `upload_url_path` option |
| `wordPress` | `WordPress` | `SiteWordPressInfo` (Uploads / UploadsURL) |

## Use cases

### Inspecting a backup archive

```php
use WPPack\Component\Wpress\WpressArchive;
use WPPack\Component\Wpress\Metadata\PackageMetadata;

$archive = new WpressArchive('backup.wpress');

// Check the metadata
$meta = PackageMetadata::fromJson(
    $archive->getEntry('package.json')->getContents()
);

echo "Site: {$meta->siteUrl}\n";
echo "WP: {$meta->wordPress?->version}\n";
echo "PHP: {$meta->php?->version}\n";
echo "DB: {$meta->database?->version} ({$meta->database?->charset})\n";
echo "Entries: " . count($archive) . "\n";

if ($meta->encrypted) {
    echo "⚠ The archive is encrypted\n";
}
if ($meta->compression?->enabled) {
    echo "Compression: {$meta->compression->type}\n";
}

// List the largest entries
$entries = [];
foreach ($archive->getEntries() as $entry) {
    $entries[] = ['path' => $entry->getPath(), 'size' => $entry->getSize()];
}
usort($entries, fn($a, $b) => $b['size'] <=> $a['size']);

echo "\nTop 10 largest entries:\n";
foreach (array_slice($entries, 0, 10) as $e) {
    printf("  %s (%s)\n", $e['path'], number_format($e['size']));
}

$archive->close();
```

### Restoring part of an archive

```php
use WPPack\Component\Wpress\WpressArchive;

$archive = new WpressArchive('backup.wpress');

// Restore only the themes
$archive->extractTo(WP_CONTENT_DIR, filter: 'themes/');

// Get only the database dump
$sql = $archive->getEntry('database.sql')->getContents();
file_put_contents('/tmp/restore.sql', $sql);

$archive->close();
```

### Editing an archive (removing unneeded files)

```php
use WPPack\Component\Wpress\WpressArchive;

$archive = new WpressArchive('backup.wpress');

// Remove caches and logs to make the archive smaller
$archive->deleteEntries('cache/*');
$archive->deleteEntries('*.log');
$archive->deleteEntry('debug.log');

$archive->close();
```

### Creating a complete new archive

```php
use WPPack\Component\Wpress\WpressArchive;
use WPPack\Component\Wpress\Metadata\PackageMetadata;
use WPPack\Component\Wpress\Metadata\WordPressInfo;
use WPPack\Component\Wpress\Metadata\DatabaseInfo;
use WPPack\Component\Wpress\Metadata\PhpInfo;
use WPPack\Component\Wpress\Metadata\PluginInfo;

// 1. Build package.json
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

// 2. Create the archive
$archive = new WpressArchive('/tmp/export.wpress', WpressArchive::CREATE);

// 3. Write package.json first (the AI1WM convention)
$archive->addFromString('package.json', json_encode($meta, JSON_PRETTY_PRINT));

// 4. Add the contents of wp-content
$archive->addDirectory(WP_CONTENT_DIR . '/uploads/', 'uploads');
$archive->addDirectory(WP_CONTENT_DIR . '/plugins/', 'plugins');
$archive->addDirectory(WP_CONTENT_DIR . '/themes/', 'themes');

// 5. Add the database dump
$archive->addFile('/tmp/database.sql', 'database.sql');

// 6. Save
$archive->close();
```

## Error handling

All exceptions implement `ExceptionInterface`:

```php
use WPPack\Component\Wpress\Exception\ExceptionInterface;
use WPPack\Component\Wpress\Exception\ArchiveException;
use WPPack\Component\Wpress\Exception\EntryNotFoundException;
use WPPack\Component\Wpress\Exception\EncryptionException;
use WPPack\Component\Wpress\Exception\InvalidArgumentException;
use WPPack\Component\Wpress\WpressArchive;

try {
    $archive = new WpressArchive('backup.wpress', password: 'wrong-password');
    $entry = $archive->getEntry('database.sql');
    $content = $entry->getContents(); // EncryptionException is thrown here
} catch (EncryptionException $e) {
    echo "Wrong password: " . $e->getMessage();
} catch (EntryNotFoundException $e) {
    echo "Entry not found: " . $e->getMessage();
} catch (ArchiveException $e) {
    echo "Archive error: " . $e->getMessage();
} catch (ExceptionInterface $e) {
    // Catches every Wpress exception
}
```

| Exception | Cause |
|------|---------|
| `ArchiveException` | The archive or a source file is missing or cannot be opened, the archive is truncated, an entry to extract has `..` in its path, compressed data is invalid, decompression fails, or the compression type is not supported |
| `EntryNotFoundException` | `getEntry()` does not find the path |
| `EncryptionException` | Decryption fails (wrong password) or encryption fails |
| `InvalidArgumentException` | The file name (255 bytes) or directory path (4088 bytes) of an added entry is too long. Thrown by `close()`. Not checked by `addFile()` on an encrypted/compressed archive |

## Design notes

### Memory efficiency

The archive of a typical WordPress site contains thousands to tens of thousands of files. The whole archive is never loaded into memory, but some operations load one entire entry:

| Operation | Approach |
|------|------|
| `getEntries()` | **Generator**: yields entries one at a time. Does not keep a full index in memory |
| `getEntry()` / `count()` | Builds an index lazily (scans only headers, does not read content) |
| `getContents()` / `getStream()` / `extractTo()` | Loads one entire entry into memory |
| `addFile()` | Plaintext is written as a stream in 8KB chunks. With encryption/compression, the whole file is loaded into memory |
| `addDirectory()` | Walks the tree with a `RecursiveDirectoryIterator` |
| Encryption/compression | Converts in 512KB chunks. The data before and after conversion is held in memory for the entire entry |

### Write optimization

| Operation | Behavior |
|------|------|
| Additions only | Seeks to the EOF marker and writes over it (no full rewrite) |
| With deletions | `close()` copies to a temp file, then replaces the archive atomically with `rename()` |
| No changes | `close()` only closes the file handle |

## Main classes

| Class | Description |
|-------|------|
| `WpressArchive` | Reads, writes, and modifies `.wpress` archives (main facade) |
| `WpressEntry` | A single entry in the archive (lazy content access) |
| `Header` | Packs/unpacks the 4377-byte binary header (`@internal`) |
| `ContentProcessor\ContentProcessorInterface` | Strategy interface for encryption/compression |
| `ContentProcessor\PlainContentProcessor` | Pass-through (default) |
| `ContentProcessor\EncryptedContentProcessor` | AES-256-CBC encryption/decryption |
| `ContentProcessor\CompressedContentProcessor` | gzip/bzip2 compression/decompression |
| `ContentProcessor\ChainContentProcessor` | Combines compression and then encryption |
| `Metadata\PackageMetadata` | Type-safe value object for `package.json` |
| `Metadata\MultisiteMetadata` | Type-safe value object for `multisite.json` |
| `Metadata\WordPressInfo` | WordPress environment |
| `Metadata\DatabaseInfo` | Database information |
| `Metadata\PhpInfo` | PHP environment |
| `Metadata\PluginInfo` | AI1WM plugin version |
| `Metadata\ServerInfo` | .htaccess / web.config |
| `Metadata\ReplaceInfo` | URL replacement settings |
| `Metadata\CompressionInfo` | Compression settings |
| `Metadata\SiteInfo` | Information about one site of a multisite |
| `Metadata\SiteWordPressInfo` | WordPress information for each site |

## WpressArchive API reference

| Method | Return value | Description |
|---------|--------|------|
| `__construct($path, $flags, $password)` | — | Opens or creates an archive |
| `getEntries()` | `Generator<WpressEntry>` | Returns all entries as a generator |
| `getEntry($path)` | `WpressEntry` | Returns the entry at the path |
| `count()` | `int` | Number of entries |
| `addFile($sourcePath, $archivePath)` | `void` | Adds a file |
| `addDirectory($sourceDir, $archivePrefix)` | `void` | Adds a directory recursively |
| `addFromString($archivePath, $content)` | `void` | Adds an entry from a string |
| `deleteEntry($path)` | `void` | Marks an entry for deletion |
| `deleteEntries($pattern)` | `void` | Marks the entries matching a pattern for deletion |
| `extractTo($destination, $filter)` | `void` | Extracts entries to disk |
| `close()` | `void` | Saves the changes and closes the file |

## WpressEntry API reference

| Method | Return value | Description |
|---------|--------|------|
| `getPath()` | `string` | Full path (`prefix/name`) |
| `getName()` | `string` | File name (base name only) |
| `getPrefix()` | `string` | Directory path |
| `getSize()` | `int` | Content size (after encryption/compression) |
| `getMTime()` | `int` | Unix timestamp of the last modification |
| `getContents()` | `string` | Returns the content as a string (decrypted and decompressed automatically) |
| `getStream()` | `resource` | Returns the content as a `php://temp` stream |

## Related specifications

- [.wpress file format specification](../../specifications/wpress-format.md) (Japanese) — details of the binary format
- [All-in-One WP Migration backup specification](../../specifications/all-in-one-wp-migration/all-in-one-wp-migration.md) (Japanese) — package.json / DB dump specification
- [Specification by multisite scenario](../../specifications/all-in-one-wp-migration/multisite-scenarios.md) (Japanese) — multisite.json / specification for each scenario

## Dependencies

### Required
- PHP 8.2 or later
- WordPress 7.2 or later (`wordpress/core-implementation: ^7.2`)

### Optional (for encryption/compression)
- `ext-openssl` — AES-256-CBC encryption
- `ext-zlib` — gzip compression
- `ext-bz2` — bzip2 compression
