# StorageStreamWrapper

English | [日本語](../../ja/components/storage/stream-wrapper.md)

**Namespace:** `WPPack\Component\Storage\StreamWrapper\`
**Package:** `wppack/storage`

`StorageStreamWrapper` uses PHP's `stream_wrapper_register` to give the standard PHP file functions transparent access to object storage through `StorageAdapterInterface`. When WordPress core or other plugins access files with `file_exists()`, `file_get_contents()`, `fopen()`, and so on, they work without knowing about the storage provider.

## Registration

```php
use WPPack\Component\Storage\Adapter\Storage;
use WPPack\Component\Storage\StreamWrapper\StorageStreamWrapper;

// Create an adapter and register the protocol
$adapter = Storage::fromDsn('s3://my-bucket.s3.ap-northeast-1.amazonaws.com/uploads');
StorageStreamWrapper::register('s3', $adapter);

// From here on, the standard PHP functions work with the s3:// protocol
file_put_contents('s3://path/to/file.txt', 'Hello, World!');
$contents = file_get_contents('s3://path/to/file.txt');
```

To unregister:

```php
StorageStreamWrapper::unregister('s3');
```

If a stream wrapper is already registered for the same protocol, `register()` replaces it. `StorageStreamWrapper::getAdapter('s3')` returns the registered adapter.

> [!NOTE]
> The wrapper is registered as a URL stream wrapper, so `fopen()` and `file_get_contents()` do not work where `allow_url_fopen` is disabled.

### Root

When you pass a root as the third argument, paths start with the root. The adapter receives the rest of the path without the root.

```php
StorageStreamWrapper::register('s3', $adapter, 'my-bucket');

// The adapter receives "2024/01/photo.jpg"
file_put_contents('s3://my-bucket/2024/01/photo.jpg', $data);
```

A path outside the root (for example, `s3://other/a.txt`) names no file. Reads and writes fail, and `file_exists()` returns `false`. The storage integration of the Media component uses this form, with the bucket name as the root.

## Supported PHP functions

### File operations

| Function | Description | Notes |
|------|------|------|
| `file_exists()` | Checks that a file or directory exists | `url_stat` → `metadata()` / `directoryExists()` |
| `file_get_contents()` | Gets the contents of a file as a string | `stream_open` + `stream_read` |
| `file_put_contents()` | Writes a string to a file | `stream_open` + `stream_write` + `stream_close` (flush) |
| `fopen()` | Opens a file | Initializes the buffer according to the mode |
| `fread()` | Reads from a file | Reads from the `php://temp` buffer |
| `fwrite()` | Writes to a file | Writes to the `php://temp` buffer |
| `fclose()` | Closes a file | In a write mode, flushes the buffer to the storage |
| `fseek()` | Moves the file pointer | Seeks in the buffer |
| `ftell()` | Gets the current position of the file pointer | Position in the buffer |
| `feof()` | Checks for the end of the file | EOF of the buffer |
| `ftruncate()` | Truncates a file | Truncates the buffer |
| `unlink()` | Deletes a file | `delete()` |
| `rename()` | Moves or renames a file | `move()`; only within the same protocol |
| `filesize()` | Gets the size of a file | `url_stat` → `metadata()` |
| `is_file()` | Checks whether the path is a file | Determined from the result of `url_stat` |
| `is_dir()` | Checks whether the path is a directory | `url_stat` → `metadata()` / `directoryExists()` |
| `touch()` | Creates an empty file if there is none | Does not change the modification time of an existing file |
| `chmod()` / `chown()` / `chgrp()` | Do nothing and return `true` | Objects have no permissions or owner |

`flock()` always succeeds but does not really lock.

### Directory operations

| Function | Description | Notes |
|------|------|------|
| `mkdir()` | Creates a directory | Delegates to `createDirectory()` |
| `rmdir()` | Deletes a directory | Delegates to `deleteDirectory()`; also deletes directories that are not empty |
| `opendir()` | Opens a directory | Lists everything below recursively with `listContents()` and collects the names of the direct entries |
| `readdir()` | Reads a directory entry | Returns the collected entry names in order |
| `closedir()` | Closes a directory | Releases the list of entry names |
| `rewinddir()` | Rewinds a directory to the beginning | Resets the read position |

`opendir()` lists every object below the directory, so it takes time for directories with many objects.

## fopen modes

| Mode | Description | Behavior |
|--------|------|------|
| `r` | Read only | Downloads to the buffer. Fails if the file does not exist |
| `r+` | Read and write | Downloads to the buffer. Writable. Flushes on close |
| `w` | Write only (truncate) | Starts with an empty buffer. Flushes on close |
| `w+` | Read and write (truncate) | Starts with an empty buffer. Readable and writable. Flushes on close |
| `a` | Append only | Downloads to the buffer (an empty buffer if there is no file) and moves the pointer to the end. Flushes on close |
| `a+` | Append and read | Downloads to the buffer (an empty buffer if there is no file) and moves the pointer to the end. Flushes on close |
| `x` | Exclusive write | Fails if the file exists. Starts with an empty buffer. Flushes on close |
| `x+` | Exclusive read and write | Fails if the file exists. Starts with an empty buffer. Flushes on close |
| `c` | Write only | Always starts with an empty buffer and does not download the existing contents. Flushes on close |
| `c+` | Read and write (keeps contents) | Downloads the file if it exists, or else starts with an empty buffer. Flushes on close |

> [!NOTE]
> In the write modes, the buffer is written back to the storage when `fclose()` is called. `w`, `w+`, `x`, and `x+` create an empty file even if you write nothing. `r+`, `a`, `a+`, `c`, and `c+` write back only after a write or a truncation.

> [!WARNING]
> Unlike with local files in PHP, writing in the `c` mode loses the existing contents. Use `c+` to write while keeping them.

## Buffering

StorageStreamWrapper uses `php://temp` as its buffer.

```mermaid
sequenceDiagram
    participant C as Your code
    participant W as StorageStreamWrapper
    participant T as php://temp
    participant S as Storage

    C->>W: fopen('s3://path/to/file.txt', 'r')
    W->>S: Download the contents
    W->>T: Write them to the buffer
    W->>T: Seek to the beginning

    C->>W: fread($fp, 1024)
    W->>T: Read from the buffer

    C->>W: fwrite($fp, 'data')
    W->>T: Write to the buffer

    C->>W: fclose($fp)
    opt In a write mode
        W->>S: Flush the buffer with writeStream()
        W->>T: Close the buffer
    end
```

`fflush()` writes the contents of the buffer at that moment to the storage.

> [!IMPORTANT]
> A failed write-back raises an `E_USER_WARNING`, but it does not show in the return value of `fclose()` or `file_put_contents()`. When your code needs to detect write failures, use `write()` / `writeStream()` of the adapter directly.

The write-back passes a Content-Type guessed from the file extension to the adapter. To specify another Content-Type or other metadata, use `$metadata` of `write()` / `writeStream()` of the adapter.

`php://temp` keeps small data (2 MB or less by default) in memory and swaps to a temporary file above that threshold, which balances memory use and performance.

## StatCache

StatCache caches the results of `url_stat()` and prevents duplicate API calls in the same request. There is one cache per protocol, and it holds up to 1,000 entries.

```php
use WPPack\Component\Storage\StreamWrapper\StorageStreamWrapper;

// The cache is used automatically
file_exists('s3://path/to/file.txt');  // API call
file_exists('s3://path/to/file.txt');  // Cache hit (no API call)
filesize('s3://path/to/file.txt');     // Cache hit

// Clear the cache
StorageStreamWrapper::getStatCache('s3')?->clear(); // Clears StatCache
clearstatcache();                                   // Clears PHP's own stat cache
```

`clearstatcache()` alone does not clear StatCache. When objects change outside the stream wrapper, clear both. Writes, `unlink()`, and `rename()` through the stream wrapper remove the path from StatCache.

Only the results for existing files are cached. Results for directories and for paths that do not exist are not cached. For the direct files listed by `opendir()`, the stat results are cached too.

### Telling files from directories

`file_exists()`, `is_file()`, `is_dir()`, and similar functions all check for a file with `metadata()` first, and if there is no file, check for a directory with `directoryExists()`.

```php
// metadata() → not a file → directoryExists()
is_dir('s3://uploads/2024/01');

// metadata() → stops here if a file is found
is_file('s3://uploads/2024/01/photo.jpg');
```

## Delegation of mkdir / rmdir to the adapter

`mkdir()` and `rmdir()` delegate to `createDirectory()` / `deleteDirectory()` of the adapter.

```php
// Delegates to createDirectory() of the adapter
mkdir('s3://uploads/2024/01', 0777, true);

// Delegates to deleteDirectory() of the adapter
rmdir('s3://uploads/2024/01');
```

What really happens depends on the adapter. In object storage (S3, GCS, etc.), `createDirectory()` creates an empty prefix marker object, and `deleteDirectory()` deletes every object under the prefix. The local file system adapter works on real directories.

WordPress core calls `mkdir()` on upload, so every adapter must handle this operation correctly.

## Using several providers

You can register different storage providers with different protocols at the same time.

```php
use WPPack\Component\Storage\Adapter\Storage;
use WPPack\Component\Storage\StreamWrapper\StorageStreamWrapper;

// S3
$s3 = Storage::fromDsn('s3://my-bucket.s3.ap-northeast-1.amazonaws.com/uploads');
StorageStreamWrapper::register('s3', $s3);

// Azure Blob Storage
$azure = Storage::fromDsn('azure://myaccount.blob.core.windows.net/media/uploads', [
    'connection_string' => 'DefaultEndpointsProtocol=https;AccountName=myaccount;AccountKey=...;EndpointSuffix=core.windows.net',
]);
StorageStreamWrapper::register('azure', $azure);

// Google Cloud Storage
$gcs = Storage::fromDsn('gcs://my-bucket.storage.googleapis.com/uploads');
StorageStreamWrapper::register('gcs', $gcs);

// Transparent access through each protocol
file_put_contents('s3://path/to/file.txt', 'Hello from S3!');
file_put_contents('azure://path/to/file.txt', 'Hello from Azure!');
file_put_contents('gcs://path/to/file.txt', 'Hello from GCS!');

// Copy between providers with the standard PHP functions
$content = file_get_contents('s3://original.jpg');
file_put_contents('gcs://backup.jpg', $content);
```

## Main classes

### StorageStreamWrapper

```
WPPack\Component\Storage\StreamWrapper\StorageStreamWrapper
```

Implements the methods of a PHP stream wrapper (`stream_open()`, `url_stat()`, etc.) and registers any protocol with `stream_wrapper_register()`. It uses `StorageAdapterInterface` internally for the storage operations.

### StatCache

```
WPPack\Component\Storage\StreamWrapper\StatCache
```

Caches the results of `url_stat()` for the length of the request and prevents duplicate API calls. Get it with `StorageStreamWrapper::getStatCache()` and clear it with `clear()`.

## Related documentation

- [Storage component](./README.md)
- [S3 Storage](./s3-storage.md)
- [Azure Storage](./azure-storage.md)
- [GCS Storage](./gcs-storage.md)
- [Media storage integration](../media/storage.md)
