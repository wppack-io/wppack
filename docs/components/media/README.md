# Media component

English | [日本語](../../ja/components/media/README.md)

**Package:** `wppack/media`
**Namespace:** `WPPack\Component\Media\`
**Category:** Content

A component that provides `AttachmentManager`, which wraps the WordPress attachment functions, and the [storage integration](./storage.md), which moves uploads to object storage. To use the WordPress hooks related to media, use the Named Hook attributes of the Hook component.

## Installation

```bash
composer require wppack/media
```

To use the Named Hook attributes, you also need `wppack/hook`.

## Basic concepts

### Before (traditional WordPress)

```php
add_filter('wp_handle_upload', 'process_upload');
function process_upload(array $file): array {
    // Optimize image on upload
    return $file;
}

add_filter('wp_handle_upload_prefilter', 'validate_upload');
function validate_upload(array $file): array {
    if ($file['size'] > 5 * MB_IN_BYTES) {
        $file['error'] = 'File too large.';
    }
    return $file;
}

add_filter('wp_get_attachment_image_attributes', 'enhance_image_attrs', 10, 3);
function enhance_image_attrs(array $attr, WP_Post $attachment, $size): array {
    $attr['loading'] = 'lazy';
    return $attr;
}
```

### After (WPPack)

```php
use WPPack\Component\Hook\Attribute\AsHookSubscriber;
use WPPack\Component\Hook\Attribute\Media\Filter\WpGetAttachmentImageAttributesFilter;
use WPPack\Component\Hook\Attribute\Media\Filter\WpHandleUploadFilter;
use WPPack\Component\Hook\Attribute\Media\Filter\WpHandleUploadPrefilterFilter;

#[AsHookSubscriber]
class MediaHandler
{
    #[WpHandleUploadFilter]
    public function processUpload(array $file): array
    {
        // Optimize image on upload
        return $file;
    }

    #[WpHandleUploadPrefilterFilter]
    public function validateUpload(array $file): array
    {
        if ($file['size'] > 5 * MB_IN_BYTES) {
            $file['error'] = 'File too large.';
        }
        return $file;
    }

    #[WpGetAttachmentImageAttributesFilter]
    public function enhanceImageAttributes(array $attr, \WP_Post $attachment, $size): array
    {
        $attr['loading'] = 'lazy';
        return $attr;
    }
}
```

## Utility classes

### AttachmentManager

A class that wraps the WordPress attachment functions (`wp_insert_attachment()`, `wp_delete_attachment()`, `wp_prepare_attachment_for_js()`, etc.). It implements `AttachmentManagerInterface`; use the interface as the type declaration in the DI container.

```php
use WPPack\Component\Media\AttachmentManager;
use WPPack\Component\Media\AttachmentManagerInterface;
use WPPack\Component\Media\Exception\AttachmentException;
use WPPack\Component\PostType\PostRepository;

$attachment = new AttachmentManager(new PostRepository());

// Register an attachment (throws AttachmentException on failure)
try {
    $id = $attachment->insert([
        'post_title' => 'My Image',
        'post_mime_type' => 'image/jpeg',
        'post_status' => 'inherit',
    ], '2024/01/photo.jpg');
} catch (AttachmentException $e) {
    // Handle the failure
}

// Prepare data for JavaScript
$data = $attachment->prepareForJs($id);

// Get the path of the attachment file
$file = $attachment->getFile($id);

// Generate and update metadata
$metadata = $attachment->generateMetadata($id, $file);
$attachment->updateMetadata($id, $metadata);

// Find by meta key
$existingId = $attachment->findByMeta('_wp_attached_file', '2024/01/photo.jpg');

// Delete an attachment
$attachment->delete($id, force: true);
```

`wp_generate_attachment_metadata()`, which `generateMetadata()` calls, may not be loaded outside the admin. In that case, load `wp-admin/includes/image.php` first.

`AttachmentException` extends `RuntimeException`. Its `getWpErrorCodes()` and `getWpErrorMessages()` return the codes and messages of the original `WP_Error`.

**Main methods:**

| Method | WordPress function | Return value | Description |
|---------|---------------|--------|------|
| `insert()` | `wp_insert_attachment()` | `int` (throws `AttachmentException`) | Registers an attachment |
| `delete()` | `wp_delete_attachment()` | `?\WP_Post` | Deletes an attachment |
| `prepareForJs()` | `wp_prepare_attachment_for_js()` | `?array` | Prepares data for JavaScript |
| `getFile()` | `get_attached_file()` | `?string` | Gets the file path |
| `generateMetadata()` | `wp_generate_attachment_metadata()` | `array` | Generates metadata |
| `updateMetadata()` | `wp_update_attachment_metadata()` | `bool` | Updates metadata |
| `getMetadata()` | `wp_get_attachment_metadata()` | `?array` | Gets metadata |
| `findByMeta()` | `PostRepositoryInterface::findOneByMeta()` | `?int` | Finds an attachment by a meta key |

## Hook attributes

→ See [Hook component — Media](../hook/media.md) for details.

## Dependencies

### Required
- **PostType component** - `AttachmentManager` depends on `PostRepositoryInterface`
- **Storage component** - adapters and the stream wrapper of the storage integration
- **EventDispatcher component** - registers the subscribers of the storage integration
- **Site component** - multisite detection
- **Transient component** - caches signed URLs

### Recommended
- **Hook component** - for the Named Hook attributes
- **DependencyInjection component** - for service injection
- **Console component** - for the migration command (`MigrateCommand`)

## Related documentation

- [Storage integration](./storage.md) - integration with object storage
