# Filesystem named hook attributes

English | [日本語](../../ja/components/hook/filesystem.md)

Attributes for the hooks of the filesystem and the upload directory. The namespace is `WPPack\Component\Hook\Attribute\Filesystem\Filter`. For usage, see [Hook](README.md).

## Filters

| Attribute | WordPress hook | Description |
|---|---|---|
| `#[FilesystemMethodFilter]` | `filesystem_method` | Select the filesystem method |
| `#[FilesystemMethodFileFilter]` | `filesystem_method_file` | Change the file that contains the filesystem method class |
| `#[UploadDirFilter]` | `upload_dir` | Change the upload path and URL |
| `#[WpUniqueFilenameFilter]` | `wp_unique_filename` | Change the generated unique filename |
| `#[WpHandleSideloadPrefilterFilter]` | `wp_handle_sideload_prefilter` | Validate sideloaded files |
| `#[PreWpUniqueFilenameFileListFilter]` | `pre_wp_unique_filename_file_list` | Replace the file list used for the duplicate check |
| `#[WpDeleteFileFilter]` | `wp_delete_file` | Change the path of the file to delete |
| `#[FileIsDisplayableImageFilter]` | `file_is_displayable_image` | Decide whether a file is a displayable image |
| `#[WpUploadBitsFilter]` | `wp_upload_bits` | Change the file data passed to `wp_upload_bits()` |
| `#[LoadImageToEditPathFilter]` | `load_image_to_edit_path` | Change the path of the image loaded into the image editor |

## Example

```php
use WPPack\Component\Hook\Attribute\Filesystem\Filter\FilesystemMethodFileFilter;
use WPPack\Component\Hook\Attribute\Filesystem\Filter\FilesystemMethodFilter;
use WPPack\Component\Hook\Attribute\Filesystem\Filter\UploadDirFilter;
use WPPack\Component\Hook\Attribute\Filesystem\Filter\WpUniqueFilenameFilter;

final class FilesystemSubscriber
{
    #[FilesystemMethodFilter]
    public function selectMethod(
        string|false $method,
        array|false $args,
        string|false $context,
        bool $allowRelaxedFileOwnership,
    ): string|false {
        return defined('WP_LOCAL_DEV') && WP_LOCAL_DEV ? 'direct' : $method;
    }

    #[FilesystemMethodFileFilter]
    public function selectMethodFile(string $file, string $method): string
    {
        return $file;
    }

    #[UploadDirFilter]
    public function useCdn(array $uploads): array
    {
        $uploads['baseurl'] = 'https://cdn.example.com/uploads';

        return $uploads;
    }

    // $ext includes the leading dot (for example ".png")
    #[WpUniqueFilenameFilter]
    public function normalizeFilename(string $filename, string $ext, string $dir, ?callable $callback): string
    {
        $name = preg_replace('/[^a-z0-9_-]/', '-', strtolower(pathinfo($filename, PATHINFO_FILENAME)));
        $candidate = $name . strtolower($ext);

        // If the file exists, use the name that WordPress chose
        return file_exists($dir . '/' . $candidate) ? $filename : $candidate;
    }
}
```
