# Stream wrapper

English | [日本語](../../ja/components/storage/stream-wrapper.md)

Once `StorageStreamWrapper` is registered, PHP functions such as `file_get_contents()` and `fopen()` read and write the files of a storage.

## Register

```php
use WPPack\Component\Storage\Adapter\Storage;
use WPPack\Component\Storage\StreamWrapper\StorageStreamWrapper;

$storage = Storage::fromDsn('s3://my-bucket.s3.ap-northeast-1.amazonaws.com/uploads');
StorageStreamWrapper::register('s3', $storage);

file_put_contents('s3://path/to/file.txt', 'Hello, World!');
$contents = file_get_contents('s3://path/to/file.txt');
```

| Method | Description |
|---|---|
| `register(string $protocol, StorageAdapterInterface $adapter, string $root = '')` | Register a protocol. A stream wrapper that is already registered is replaced |
| `unregister(string $protocol)` | Remove the registration |
| `getAdapter(string $protocol)` | Get the registered adapter |
| `getStatCache(string $protocol)` | Get the [stat cache](#stat-cache) |

It is registered as a URL stream wrapper, so `fopen()` and `file_get_contents()` cannot be used where `allow_url_fopen` is disabled.

### Include the bucket name in the path

With a root name as the third argument, paths start with that name. The adapter is given the path without it. The [Storage integration of Media](../media/storage.md) uses the bucket name in this way.

```php
StorageStreamWrapper::register('s3', $storage, 'my-bucket');

// Path given to the adapter: 2024/01/photo.jpg
file_put_contents('s3://my-bucket/2024/01/photo.jpg', $data);
```

Reading and writing a path that does not start with the root name, such as `s3://other/a.txt`, fails, and `file_exists()` returns `false`.

### Register several storages

```php
$s3 = Storage::fromDsn('s3://my-bucket.s3.ap-northeast-1.amazonaws.com/uploads');
StorageStreamWrapper::register('s3', $s3);

$gcs = Storage::fromDsn('gcs://my-bucket.storage.googleapis.com/uploads');
StorageStreamWrapper::register('gcs', $gcs);

// Copy from S3 to GCS
file_put_contents('gcs://backup.jpg', file_get_contents('s3://original.jpg'));
```

## Supported functions

### Files

| Function | Behavior |
|---|---|
| `file_get_contents()` / `file_put_contents()` | Read or write the whole file |
| `fopen()` / `fread()` / `fwrite()` / `fclose()` | Read and write through a [buffer](#when-data-is-written) |
| `fseek()` / `ftell()` / `feof()` / `ftruncate()` | Operate on the buffer |
| `fflush()` | Writes the current contents of the buffer to the storage |
| `file_exists()` / `is_file()` / `is_dir()` / `filesize()` | Check with `metadata()`, and if there is no file, with `directoryExists()` |
| `unlink()` | Delete |
| `rename()` | Move, only within the same protocol |
| `touch()` | Creates an empty file if there is none. Does not change the modification time of an existing file |
| `chmod()` / `chown()` / `chgrp()` | Do nothing and return `true` |
| `flock()` | Always succeeds, without locking |

### Directories

| Function | Behavior |
|---|---|
| `mkdir()` | Calls `createDirectory()` of the adapter |
| `rmdir()` | Calls `deleteDirectory()` of the adapter. Also deletes directories that are not empty |
| `opendir()` | Lists all files below the directory and extracts the names of the first level. Slow if there are many files |
| `readdir()` / `rewinddir()` / `closedir()` | Operate on the extracted names |

For how the adapters handle directories, see [Directories](usage.md#directories). WordPress core calls `mkdir()` on uploads.

## When data is written

A file opened with `fopen()` is loaded into a `php://temp` buffer, and `fclose()` writes it to the storage. `php://temp` keeps data of more than 2 MB in a temporary file.

```mermaid
sequenceDiagram
    participant C as Caller
    participant W as StorageStreamWrapper
    participant T as php://temp
    participant S as Storage

    C->>W: fopen('s3://path/to/file.txt', 'r+')
    W->>S: Download the contents
    W->>T: Write to the buffer

    C->>W: fread($fp, 1024)
    W->>T: Read from the buffer

    C->>W: fwrite($fp, 'data')
    W->>T: Write to the buffer

    C->>W: fclose($fp)
    opt If something was written or truncated
        W->>S: Write the buffer with writeStream()
    end
    W->>T: Close the buffer
```

The Content-Type is set from the file name extension. To set another Content-Type or other metadata, use `write()` or `writeStream()` of the adapter.

> [!IMPORTANT]
> If writing to the storage fails, an `E_USER_WARNING` is raised, but the return values of `fclose()` and `file_put_contents()` do not show it. If the code must detect the failure, use `write()` or `writeStream()` of the adapter.

### Modes of fopen()

| Mode | Buffer at the start | If the file does not exist | If nothing is written |
|---|---|---|---|
| `r` | Existing contents (read-only) | Fails | — |
| `r+` | Existing contents | Fails | Not saved |
| `w`, `w+` | Empty | Created | An empty file is saved |
| `a`, `a+` | Existing contents (position at the end) | Created | Not saved |
| `x`, `x+` | Empty (fails if the file exists) | Created | An empty file is saved |
| `c` | Empty | Created | Not saved |
| `c+` | Existing contents | Created | Not saved |

Modes with `+`, and `r`, can also read.

> [!WARNING]
> Unlike with local files, writing in mode `c` loses the existing contents. To keep them, use `c+`.

## Stat cache

The results of functions such as `file_exists()` and `filesize()` are cached until the end of the request, up to 1,000 per protocol.

```php
file_exists('s3://path/to/file.txt');  // Calls the API
file_exists('s3://path/to/file.txt');  // Uses the cache
filesize('s3://path/to/file.txt');     // Uses the cache
```

- Only results for files that exist are cached, not those for directories and paths that do not exist.
- The results for the first-level files listed by `opendir()` are cached as well.
- Writing, `unlink()` and `rename()` through the stream wrapper remove the path from the cache.

If you change files in another way than the stream wrapper, such as with the adapter, clear both this cache and that of PHP. `clearstatcache()` alone does not clear the cache of the stream wrapper.

```php
use WPPack\Component\Storage\StreamWrapper\StorageStreamWrapper;

StorageStreamWrapper::getStatCache('s3')?->clear();
clearstatcache();
```
