# Filesystem

English | [日本語](../../ja/components/filesystem/README.md)

Reads, writes, copies, moves and deletes files through the `WP_Filesystem` of WordPress. `WP_Filesystem_Base` and `wp_upload_dir()` are available as classes, so a DI container can inject them.

## Where to start

| Goal | Page |
|---|---|
| Learn the basic usage | [Reading and writing files](#reading-and-writing-files) on this page |
| Register it in a DI container | [Registering in a DI container](#registering-in-a-di-container) on this page |
| Copy, move, delete or list files | [Working with files and directories](#working-with-files-and-directories) on this page |
| Get the path of the uploads directory | [Uploads directory](#uploads-directory) on this page |
| Write tests | [Testing](#testing) on this page |
| Register file-related hooks with attributes | [Filesystem in Hook](../hook/filesystem.md) |
| Look up the methods | [Reference](reference.md) |

## Installation

```bash
composer require wppack/filesystem
```

## Reading and writing files

Call `WP_Filesystem()` to initialize the global variable `$wp_filesystem`, and pass it to `Filesystem`.

```php
use WPPack\Component\Filesystem\Filesystem;

require_once ABSPATH . 'wp-admin/includes/file.php';
WP_Filesystem();

$filesystem = new Filesystem($GLOBALS['wp_filesystem']);

$filesystem->write('/path/to/file.txt', 'content');
$filesystem->append('/path/to/file.txt', 'more content');

$content = $filesystem->read('/path/to/file.txt');
```

`read()` returns `null` if the file cannot be read.

## Registering in a DI container

`WordPressServiceProvider` registers `$wp_filesystem` as `WP_Filesystem_Base`. Autowiring injects it into `Filesystem`.

```php
use WPPack\Component\DependencyInjection\WordPress\WordPressServiceProvider;
use WPPack\Component\Filesystem\Filesystem;

$builder->addServiceProvider(new WordPressServiceProvider());
$builder->register(Filesystem::class)->autowire();
```

Call `WP_Filesystem()` before you get `Filesystem`. If `$wp_filesystem` is not initialized, a `RuntimeException` is thrown.

## Working with files and directories

### Checking existence

```php
$filesystem->exists('/path/to/file.txt');     // File or directory
$filesystem->isFile('/path/to/file.txt');     // Files only
$filesystem->isDirectory('/path/to/dir');     // Directories only
```

### Copying, moving and deleting

```php
$filesystem->copy('/path/from.txt', '/path/to.txt');
$filesystem->move('/path/from.txt', '/path/to.txt');

$filesystem->delete('/path/to/file.txt');
$filesystem->deleteDirectory('/path/to/dir'); // Also deletes the files in it
```

If the destination already exists, it is not overwritten and the method returns `false`.

### Creating directories and setting permissions

```php
$filesystem->mkdir('/path/to/new-dir');
$filesystem->mkdir('/path/to/a/b/c', recursive: true);

$filesystem->chmod('/path/to/file.txt', 0644);
```

### Getting file information

```php
$size = $filesystem->size('/path/to/file.txt');           // Bytes
$mtime = $filesystem->lastModified('/path/to/file.txt');  // UNIX timestamp
$mime = $filesystem->mimeType('/path/to/file.txt');       // MIME type
```

Each of them returns `null` if the value is not available.

### Listing directories

```php
$files = $filesystem->files('/path/to/dir');            // File names only
$dirs = $filesystem->directories('/path/to/dir');       // Directory names only
$all = $filesystem->listContents('/path/to/dir');       // Both
$all = $filesystem->listContents('/path/to/dir', recursive: true);
```

Results are sorted by name. With `recursive: true`, paths are relative to the given directory, such as `sub/file.txt`. If the directory cannot be read, an empty array is returned.

## Uploads directory

`UploadPath` returns the values of `wp_upload_dir()`.

```php
use WPPack\Component\Filesystem\WordPress\UploadPath;

$uploadPath = new UploadPath();

$uploadPath->getBasePath();     // /var/www/html/wp-content/uploads
$uploadPath->getBaseUrl();      // https://example.com/wp-content/uploads

// Year/month subdirectory
$uploadPath->getCurrentPath();  // /var/www/html/wp-content/uploads/2024/01
$uploadPath->getCurrentUrl();   // https://example.com/wp-content/uploads/2024/01

// Your own subdirectory, created if it does not exist
$uploadPath->subdir('exports'); // /var/www/html/wp-content/uploads/exports
```

`subdir()` throws an `InvalidArgumentException` if the name contains `..` or a null byte.

## Testing

Use `WP_Filesystem_Direct` in tests.

```php
use PHPUnit\Framework\TestCase;
use WPPack\Component\Filesystem\Filesystem;

class FileOperationsTest extends TestCase
{
    private Filesystem $filesystem;
    private string $testDir;

    protected function setUp(): void
    {
        // Constants that WP_Filesystem() defines. Required if you do not call it
        if (!defined('FS_CHMOD_DIR')) {
            define('FS_CHMOD_DIR', 0755);
        }
        if (!defined('FS_CHMOD_FILE')) {
            define('FS_CHMOD_FILE', 0644);
        }

        require_once ABSPATH . 'wp-admin/includes/class-wp-filesystem-base.php';
        require_once ABSPATH . 'wp-admin/includes/class-wp-filesystem-direct.php';

        $this->filesystem = new Filesystem(new \WP_Filesystem_Direct(null));
        $this->testDir = sys_get_temp_dir() . '/wppack_test_' . uniqid();
        mkdir($this->testDir, 0755, true);
    }

    protected function tearDown(): void
    {
        $this->filesystem->deleteDirectory($this->testDir);
    }

    public function testWriteAndRead(): void
    {
        $path = $this->testDir . '/test.txt';

        $this->assertTrue($this->filesystem->write($path, 'Hello'));
        $this->assertSame('Hello', $this->filesystem->read($path));
    }
}
```
