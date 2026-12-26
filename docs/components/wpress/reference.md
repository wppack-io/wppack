# Wpress reference

English | [日本語](../../ja/components/wpress/reference.md)

The file format, the methods, the exceptions and how the operations work. For how to use them, see [Wpress](README.md).

## File format

`.wpress` is a binary format with a structure similar to tar. A header of 4,377 bytes and the contents of the file are repeated for each entry. There is no magic number and no global header. Unlike ZIP, it has no directory at the end, so it can be processed by reading from start to end.

```text
archive.wpress
├── package.json    site information, encryption and compression settings
├── uploads/        media
├── plugins/        plugins
├── themes/         themes
├── database.sql    database dump
└── [EOF]           4,377 NUL bytes
```

Paths of entries are relative to `wp-content/`. For example, `wp-content/uploads/a.jpg` is `uploads/a.jpg`.

### Header

| Field | Size | Contents |
|---|---|---|
| `name` | 255 bytes | File name (without the directory) |
| `size` | 14 bytes | Size of the contents (decimal ASCII) |
| `mtime` | 12 bytes | Unix timestamp of the modification (decimal ASCII) |
| `prefix` | 4,088 bytes | Path of the directory (`.` for the root) |
| `crc32` | 8 bytes | CRC32 checksum (optional) |

This component does not verify `crc32` and leaves it empty when writing.

### Specifications and other implementations

- [.wpress file format specification](../../specifications/wpress-format.md) (Japanese): details of the binary format
- [All-in-One WP Migration backup specification](../../specifications/all-in-one-wp-migration/all-in-one-wp-migration.md) (Japanese): `package.json` and the database dump
- [Specification by multisite scenario](../../specifications/all-in-one-wp-migration/multisite-scenarios.md) (Japanese): `multisite.json`

ServMask Inc. [describes](https://www.servmask.com/) `.wpress` as "our open source archive format". Independent implementations include Go ([yani-/wpress](https://github.com/yani-/wpress)), Python ([kugland/wpressarc](https://github.com/kugland/wpressarc)) and Rust (wpress-oxide).

## WpressArchive

Implements `\Countable`.

### Constructor

| Parameter | Type | Default | Description |
|---|---|---|---|
| `$path` | `string` | — | Path of the archive |
| `$flags` | `int` | `0` | `WpressArchive::CREATE` creates a new archive |
| `$password` | `?string` | `null` | Password for the encryption |

### Methods

| Method | Returns | Description |
|---|---|---|
| `getEntries()` | `\Generator<WpressEntry>` | Return all entries one at a time |
| `getEntry(string $path)` | `WpressEntry` | Get an entry |
| `count()` | `int` | Number of entries |
| `addFile(string $sourcePath, string $archivePath)` | `void` | Add a file |
| `addDirectory(string $sourceDir, string $archivePrefix)` | `void` | Add the files of a directory recursively |
| `addFromString(string $archivePath, string $content)` | `void` | Add a string as an entry |
| `deleteEntry(string $path)` | `void` | Delete an entry |
| `deleteEntries(string $pattern)` | `void` | Delete the entries that match a pattern |
| `extractTo(string $destination, ?string $filter = null)` | `void` | Extract |
| `close()` | `void` | Save the changes and close the file |

## WpressEntry

| Method | Returns | Description |
|---|---|---|
| `getPath()` | `string` | Path in the archive (`uploads/2024/01/image.jpg`) |
| `getName()` | `string` | File name (`image.jpg`) |
| `getPrefix()` | `string` | Path of the directory (`uploads/2024/01`). `.` for the root |
| `getSize()` | `int` | Size in the archive (bytes after encryption and compression) |
| `getMTime()` | `int` | Unix timestamp of the modification |
| `getContents()` | `string` | Contents, decrypted and decompressed. Can be called repeatedly |
| `getStream()` | `resource` | `php://temp` stream of the contents, decrypted and decompressed |

## Exceptions

The namespace is `WPPack\Component\Wpress\Exception`. All exceptions implement `ExceptionInterface`.

| Exception | When it is thrown |
|---|---|
| `ArchiveException` | The archive or a source file does not exist or cannot be opened. The archive is truncated. The path of an entry to extract contains `..`. The compressed data is invalid. The compression type is not supported |
| `EntryNotFoundException` | The entry passed to `getEntry()` does not exist |
| `EncryptionException` | Decryption fails (for example, a wrong password), or encryption fails |
| `InvalidArgumentException` | The file name (255 bytes) or directory path (4,088 bytes) of an added entry is too long. Thrown by `close()`. Not checked for `addFile()` to an encrypted or compressed archive |

## How the operations work

### Writing

| Operations before `close()` | What `close()` does |
|---|---|
| Additions only | Overwrites the EOF at the end with the new entries. Existing entries are not rewritten |
| With deletions | Writes the remaining and the added entries to a temporary file (`<path of the archive>.tmp`), and replaces the archive with `rename()` |
| None | Closes the file |

### Memory use

No operation loads the whole archive into memory.

| Operation | What it loads |
|---|---|
| `getEntries()` | The header of one entry at a time |
| `getEntry()`, `count()` | The first call scans all headers and builds an index of paths and positions. Later calls use the index |
| `getContents()`, `getStream()`, `extractTo()` | The whole contents of one entry |
| `addFile()`, `addDirectory()` | 8 KB at a time. With encryption or compression, the whole contents of one file |

## Internal classes

| Class | Description |
|---|---|
| `Header` | Reads and writes the header (`@internal`) |
| `ContentProcessor\ContentProcessorInterface` | Interface for encryption and compression |
| `ContentProcessor\PlainContentProcessor` | No conversion |
| `ContentProcessor\EncryptedContentProcessor` | Encryption and decryption |
| `ContentProcessor\CompressedContentProcessor` | Compression and decompression |
| `ContentProcessor\ChainContentProcessor` | Compression combined with encryption |
