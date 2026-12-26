# Encryption and compression

English | [日本語](../../ja/components/wpress/encryption.md)

How to read and write the encrypted and compressed archives that the premium version of All-in-One WP Migration exports.

## Read

### Encrypted archives

Open the archive with `password`, and the contents are decrypted automatically. If they are also compressed, they are decompressed as well.

```php
use WPPack\Component\Wpress\WpressArchive;

$archive = new WpressArchive('/path/to/encrypted.wpress', password: 'secret');
$sql = $archive->getEntry('database.sql')->getContents();
```

If the password is wrong, an `EncryptionException` is thrown when the contents are read. Without a password, no exception is thrown and the data is returned still encrypted.

`package.json` and `multisite.json` are never encrypted or compressed, so they can be read without a password.

### Archives that are only compressed

No password is needed. The contents are decompressed automatically, following the settings in `package.json`.

```php
$archive = new WpressArchive('/path/to/compressed.wpress');
$sql = $archive->getEntry('database.sql')->getContents();
```

## Create

### With encryption

Pass `CREATE` and `password`. Entries are encrypted automatically. Set `Encrypted` in `package.json` to `true`.

```php
$archive = new WpressArchive('/path/to/encrypted.wpress', WpressArchive::CREATE, password: 'secret');

$archive->addFromString('package.json', json_encode([
    'SiteURL' => 'https://example.com',
    'HomeURL' => 'https://example.com',
    'Encrypted' => true,
]));
$archive->addFile('/path/to/dump.sql', 'database.sql');
$archive->close();
```

### With compression

Whether to compress is decided by the `package.json` in the archive when it is opened. So save only `package.json` first, open the archive again, and then add the other entries.

```php
$archive = new WpressArchive('/path/to/compressed.wpress', WpressArchive::CREATE);
$archive->addFromString('package.json', json_encode([
    'SiteURL' => 'https://example.com',
    'HomeURL' => 'https://example.com',
    'Encrypted' => true,
    'Compression' => ['Enabled' => true, 'Type' => 'gzip'],
]));
$archive->close();

$archive = new WpressArchive('/path/to/compressed.wpress', password: 'secret');
$archive->addFile('/path/to/dump.sql', 'database.sql');
$archive->close();
```

`Type` is `gzip` or `bzip2`.

## Data format

The contents are processed in chunks of 512 KB (524,288 bytes). `Encrypted` and `Compression.Enabled` in `package.json` decide how.

| `Encrypted` | `Compression.Enabled` | Processing | Chunk format |
|---|---|---|---|
| `false` | `false` | None | Raw data |
| `true` | `false` | Encrypt | `[IV][encrypted data]` |
| `false` | `true` | Compress | `[size][compressed data]` |
| `true` | `true` | Compress, then encrypt | `[size][IV][encrypted compressed data]` |

- Encryption: AES-256-CBC. The key is `substr(sha1($password, true), 0, 16)`, and the IV is random for each chunk
- Compression: `gzcompress()` or `bzcompress()` at level 9
- Excluded: entries whose file name is `package.json` or `multisite.json`, in any directory
