# Filesystem named hook attributes

English | [日本語](../../ja/components/hook/filesystem.md)

## Named hook attributes

> Recommended location for subscribers that use named hooks: `src/Filesystem/Subscriber/`

### Filesystem method hooks

#### `#[FilesystemMethodFilter]`

**WordPress Hook:** `filesystem_method`

```php
use WPPack\Component\Hook\Attribute\Filesystem\Filter\FilesystemMethodFilter;

final class FilesystemMethodSelector
{
    #[FilesystemMethodFilter(priority: 10)]
    public function selectFilesystemMethod(
        string|false $method,
        array|false $args,
        string|false $context,
        bool $allow_relaxed_file_ownership,
    ): string|false {
        if (defined('WP_LOCAL_DEV') && WP_LOCAL_DEV) {
            return 'direct';
        }

        return $method;
    }
}
```

#### `#[FilesystemMethodFileFilter]`

**WordPress Hook:** `filesystem_method_file`

```php
use WPPack\Component\Hook\Attribute\Filesystem\Filter\FilesystemMethodFileFilter;

final class FilesystemDetectionCustomizer
{
    #[FilesystemMethodFileFilter(priority: 10)]
    public function customizeDetectionFile(string $file, string $method): string
    {
        return $file;
    }
}
```

### Upload directory hooks

#### `#[UploadDirFilter]`

**WordPress Hook:** `upload_dir`

```php
use WPPack\Component\Hook\Attribute\Filesystem\Filter\UploadDirFilter;

final class UploadDirectoryManager
{
    #[UploadDirFilter(priority: 10)]
    public function customizeUploadDirectory(array $uploads): array
    {
        // Use a CDN in production
        if ($this->shouldUseCDN()) {
            $uploads['baseurl'] = 'https://cdn.example.com/uploads';
        }

        return $uploads;
    }
}
```

#### `#[WpUniqueFilenameFilter]`

**WordPress Hook:** `wp_unique_filename`

```php
use WPPack\Component\Hook\Attribute\Filesystem\Filter\WpUniqueFilenameFilter;

final class FilenameGenerator
{
    #[WpUniqueFilenameFilter(priority: 10)]
    public function generateUniqueFilename(
        string $filename,
        string $ext,
        string $dir,
        ?callable $unique_filename_callback,
    ): string {
        $name = pathinfo($filename, PATHINFO_FILENAME);
        $name = preg_replace('/[^a-z0-9_-]/', '-', strtolower($name));

        // $ext includes the leading dot (for example ".png")
        $candidate = $name . strtolower($ext);

        // Use the name chosen by WordPress when the file already exists
        return file_exists($dir . '/' . $candidate) ? $filename : $candidate;
    }
}
```

## Quick reference

```php
// Filesystem Method
#[FilesystemMethodFilter(priority: 10)]          // Select the filesystem method
#[FilesystemMethodFileFilter(priority: 10)]      // File that contains the filesystem method class

// Upload management
#[UploadDirFilter(priority: 10)]                 // Change the upload path
#[WpUniqueFilenameFilter(priority: 10)]          // Generate a unique filename
#[WpHandleSideloadPrefilterFilter(priority: 10)] // Validate sideloaded files
#[PreWpUniqueFilenameFileListFilter(priority: 10)] // Replace the file list used for the duplicate check

// File operations
#[WpDeleteFileFilter(priority: 10)]              // Control file deletion
#[FileIsDisplayableImageFilter(priority: 10)]    // Check for displayable images

// Path filters
#[WpUploadBitsFilter(priority: 10)]              // Filter the data of uploaded files
#[LoadImageToEditPathFilter(priority: 10)]       // Path of the image for the image editor

// Initialization
#[WpFilesystemInitAction(priority: 10)]          // WP_Filesystem initialization
#[WpMkdirModeFilter(priority: 10)]               // mkdir permissions
```

`#[WpFilesystemInitAction]` is in the `WPPack\Component\Hook\Attribute\Filesystem\Action` namespace. All others are in the `WPPack\Component\Hook\Attribute\Filesystem\Filter` namespace.

> WordPress core does not fire `wp_filesystem_init` or `wp_mkdir_mode`.
