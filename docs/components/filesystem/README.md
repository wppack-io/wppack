# Filesystem component

English | [日本語](../../ja/components/filesystem/README.md)

**Package:** `wppack/filesystem`
**Namespace:** `WPPack\Component\Filesystem\`
**Category:** Substrate (Runtime)

This component wraps WordPress file operations in a modern object-oriented API. It makes `WP_Filesystem_Base` injectable through DI and provides basic operations (read, write, copy, move, delete), integration with the WordPress uploads directory, and named hook attributes.

## Installation

```bash
composer require wppack/filesystem
```

## Basic concepts

### Before (plain WordPress)

```php
// Plain WordPress - initializing WP_Filesystem is complicated
global $wp_filesystem;

if (!function_exists('WP_Filesystem')) {
    require_once ABSPATH . 'wp-admin/includes/file.php';
}

WP_Filesystem();

if (!$wp_filesystem) {
    return new WP_Error('fs_unavailable', 'Filesystem not available');
}

$content = $wp_filesystem->get_contents('/path/to/file.txt');
$wp_filesystem->put_contents('/path/to/file.txt', $data, FS_CHMOD_FILE);
```

### After (WPPack)

```php
use WPPack\Component\Filesystem\Filesystem;

// Get it from the DI container (WP_Filesystem_Base is required)
$filesystem = $container->get(Filesystem::class);

$content = $filesystem->read('/path/to/file.txt');
$filesystem->write('/path/to/file.txt', $content);
```

In the DI container, autowiring can inject the `WP_Filesystem_Base` provided by `WordPressServiceProvider`:

```php
use WPPack\Component\DependencyInjection\WordPress\WordPressServiceProvider;
use WPPack\Component\Filesystem\Filesystem;

$builder->addServiceProvider(new WordPressServiceProvider());
$builder->register(Filesystem::class)->autowire();
```

Before you get `Filesystem`, call `WP_Filesystem()` to initialize the global variable `$wp_filesystem`. If it is not initialized, a `RuntimeException` is thrown.

## The Filesystem class

A service class that wraps `WP_Filesystem_Base` and makes it injectable through DI. Injecting `WP_Filesystem_Base` is required.

### Constructor

```php
use WPPack\Component\Filesystem\Filesystem;

// Inject WP_Filesystem_Base (required)
$filesystem = new Filesystem($wp_filesystem);

// Use WP_Filesystem_Direct in tests
$filesystem = new Filesystem(new \WP_Filesystem_Direct(null));
```

Pass a `WPPack\Component\Mime\MimeTypesInterface` as the second argument to change how `mimeType()` detects types. If omitted, `MimeTypes::getDefault()` is used.

### Reading and writing files

```php
// Read
$content = $filesystem->read('/path/to/file.txt');

// Write
$filesystem->write('/path/to/file.txt', 'content');

// Append
$filesystem->append('/path/to/file.txt', 'more content');
```

`read()` returns `null` if the file cannot be read.

### Checking existence

```php
$filesystem->exists('/path/to/file.txt');     // File or directory
$filesystem->isFile('/path/to/file.txt');     // Files only
$filesystem->isDirectory('/path/to/dir');     // Directories only
```

### Deleting

```php
$filesystem->delete('/path/to/file.txt');            // Delete a file
$filesystem->deleteDirectory('/path/to/dir');        // Delete a directory recursively
```

### Copying and moving

```php
$filesystem->copy('/path/from.txt', '/path/to.txt');
$filesystem->move('/path/from.txt', '/path/to.txt');
```

If the destination already exists, it is not overwritten and the method returns `false`.

### Creating directories

```php
$filesystem->mkdir('/path/to/new-dir');
$filesystem->mkdir('/path/to/a/b/c', recursive: true);
```

### Permissions

```php
$filesystem->chmod('/path/to/file.txt', 0644);
```

### File information

```php
$size = $filesystem->size('/path/to/file.txt');           // Bytes
$mtime = $filesystem->lastModified('/path/to/file.txt');  // UNIX timestamp
$mime = $filesystem->mimeType('/path/to/file.txt');       // MIME type
```

Each of them returns `null` if the value is not available.

### Listing directories

```php
$files = $filesystem->files('/path/to/directory');           // File names only
$dirs = $filesystem->directories('/path/to/directory');      // Directory names only
$all = $filesystem->listContents('/path/to/directory');      // All entries
$all = $filesystem->listContents('/path/to/dir', recursive: true);  // Recursive
```

Results are sorted by name. A recursive listing returns paths relative to `$directory`, such as `sub/file.txt`. If the directory cannot be read, an empty array is returned.

### Method reference

| Method | Returns | Description |
|---------|--------|------|
| `read(string $path)` | `?string` | Read a file |
| `write(string $path, string $content)` | `bool` | Write a file |
| `append(string $path, string $content)` | `bool` | Append to a file |
| `exists(string $path)` | `bool` | Check existence |
| `isFile(string $path)` | `bool` | Check whether it is a file |
| `isDirectory(string $path)` | `bool` | Check whether it is a directory |
| `delete(string $path)` | `bool` | Delete a file |
| `deleteDirectory(string $path)` | `bool` | Delete a directory recursively |
| `copy(string $source, string $dest)` | `bool` | Copy |
| `move(string $source, string $dest)` | `bool` | Move |
| `mkdir(string $path, bool $recursive = false)` | `bool` | Create a directory |
| `chmod(string $path, int $mode)` | `bool` | Change permissions |
| `size(string $path)` | `?int` | Get the size |
| `lastModified(string $path)` | `?int` | Get the modification time |
| `mimeType(string $path)` | `?string` | Get the MIME type |
| `files(string $directory)` | `list<string>` | List files |
| `directories(string $directory)` | `list<string>` | List directories |
| `listContents(string $directory, bool $recursive = false)` | `list<string>` | List all contents |

## WordPress uploads directory integration

`UploadPath` is a wrapper around `wp_upload_dir()` that can be injected through DI.

```php
use WPPack\Component\Filesystem\WordPress\UploadPath;

$uploadPath = new UploadPath();

// WordPress uploads base path
$basePath = $uploadPath->getBasePath();    // /var/www/html/wp-content/uploads
$baseUrl = $uploadPath->getBaseUrl();      // https://example.com/wp-content/uploads

// Year/month subdirectory
$currentPath = $uploadPath->getCurrentPath();  // /var/www/html/wp-content/uploads/2024/01
$currentUrl = $uploadPath->getCurrentUrl();    // https://example.com/wp-content/uploads/2024/01

// Custom subdirectory (created automatically)
$customPath = $uploadPath->subdir('exports');
// /var/www/html/wp-content/uploads/exports
```

`subdir()` throws an `InvalidArgumentException` if the name contains `..` or a null byte.

## Hook attributes

→ See [Hook component — Filesystem](../hook/filesystem.md) for details.

## Testing

```php
use PHPUnit\Framework\TestCase;
use WPPack\Component\Filesystem\Filesystem;

class FileOperationsTest extends TestCase
{
    private Filesystem $filesystem;
    private string $testDir;

    protected function setUp(): void
    {
        // Constants that WP_Filesystem() defines. Define them yourself when you do not call it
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

## Main classes

| Class | Description |
|-------|------|
| `Filesystem` | DI wrapper around `WP_Filesystem_Base` |
| `WordPress\UploadPath` | DI wrapper around `wp_upload_dir()` |

## Dependencies

### Required
- **WordPress** - `WP_Filesystem_Base` (constructor injection)
- **Mime component** - type detection for `mimeType()`

### Recommended
- **Hook component** - when you use named hook attributes
