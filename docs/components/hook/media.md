# Media named hook attributes

English | [日本語](../../ja/components/hook/media.md)

## Named hook attributes

> Recommended location for subscribers that use named hooks: `src/Media/Subscriber/`

### Upload hooks

#### #[WpHandleUploadFilter]

**WordPress Hook:** `wp_handle_upload`

```php
use WPPack\Component\Hook\Attribute\Media\Filter\WpHandleUploadFilter;

class UploadHandler
{
    #[WpHandleUploadFilter]
    public function processUpload(array $file): array
    {
        // Validate the file type more strictly
        if (!$this->isAllowedFileType($file['type'], $file['file'])) {
            $file['error'] = __('This file type is not allowed.', 'wppack');
            return $file;
        }

        // Optimize images on upload
        if (str_starts_with($file['type'], 'image/')) {
            $this->optimizeImage($file['file']);
        }

        return $file;
    }
}
```

#### #[WpHandleUploadPrefilterFilter]

**WordPress Hook:** `wp_handle_upload_prefilter`

```php
use WPPack\Component\Hook\Attribute\Media\Filter\WpHandleUploadPrefilterFilter;

class UploadValidator
{
    #[WpHandleUploadPrefilterFilter]
    public function validateBeforeUpload(array $file): array
    {
        // Check the file size limit for the user role
        $max_size = $this->getMaxUploadSize();
        if ($file['size'] > $max_size) {
            $file['error'] = sprintf(
                __('File size exceeds maximum allowed size of %s.', 'wppack'),
                size_format($max_size)
            );
            return $file;
        }

        // Validate the filename
        if (!$this->isValidFilename($file['name'])) {
            $file['error'] = __('Invalid filename. Please use only letters, numbers, hyphens, and underscores.', 'wppack');
            return $file;
        }

        // Check the storage quota
        if (!$this->hasStorageSpace($file['size'])) {
            $file['error'] = __('Storage quota exceeded.', 'wppack');
            return $file;
        }

        // Rename the file if needed
        $file['name'] = $this->sanitizeFilename($file['name']);

        return $file;
    }

    private function getMaxUploadSize(): int
    {
        $role_limits = [
            'administrator' => 100 * MB_IN_BYTES,
            'editor' => 50 * MB_IN_BYTES,
            'author' => 25 * MB_IN_BYTES,
            'contributor' => 10 * MB_IN_BYTES,
        ];

        $user = wp_get_current_user();
        foreach ($role_limits as $role => $limit) {
            if (in_array($role, $user->roles)) {
                return $limit;
            }
        }

        return 5 * MB_IN_BYTES;
    }
}
```

#### #[UploadMimesFilter]

**WordPress Hook:** `upload_mimes`

```php
use WPPack\Component\Hook\Attribute\Media\Filter\UploadMimesFilter;

class MimeTypeManager
{
    #[UploadMimesFilter]
    public function customizeMimeTypes(array $mimes): array
    {
        // Allow SVG
        $mimes['svg'] = 'image/svg+xml';

        // Allow WebP
        $mimes['webp'] = 'image/webp';

        // Disallow executables
        unset($mimes['exe']);

        return $mimes;
    }
}
```

### Image processing hooks

#### #[WpGenerateAttachmentMetadataFilter]

**WordPress Hook:** `wp_generate_attachment_metadata`

```php
use WPPack\Component\Hook\Attribute\Media\Filter\WpGenerateAttachmentMetadataFilter;

class AttachmentMetadataProcessor
{
    #[WpGenerateAttachmentMetadataFilter]
    public function enhanceMetadata(array $metadata, int $attachment_id): array
    {
        // Add EXIF data
        if (wp_attachment_is_image($attachment_id)) {
            $exif = $this->extractExifData($attachment_id);
            if ($exif) {
                $metadata['image_meta'] = array_merge($metadata['image_meta'] ?? [], $exif);
            }
        }

        return $metadata;
    }
}
```

#### #[IntermediateSizesAdvancedFilter]

**WordPress Hook:** `intermediate_image_sizes_advanced`

```php
use WPPack\Component\Hook\Attribute\Media\Filter\IntermediateSizesAdvancedFilter;

class ImageSizeManager
{
    #[IntermediateSizesAdvancedFilter]
    public function customizeImageSizes(array $sizes, array $metadata): array
    {
        // Add Retina versions
        foreach ($sizes as $name => $size) {
            $sizes[$name . '_2x'] = [
                'width' => $size['width'] * 2,
                'height' => $size['height'] * 2,
                'crop' => $size['crop'] ?? false,
            ];
        }

        // Add responsive sizes
        $sizes['responsive_small'] = ['width' => 480, 'height' => 9999, 'crop' => false];
        $sizes['responsive_medium'] = ['width' => 768, 'height' => 9999, 'crop' => false];
        $sizes['responsive_large'] = ['width' => 1024, 'height' => 9999, 'crop' => false];

        return $sizes;
    }
}
```

#### #[WpImageEditorsFilter]

**WordPress Hook:** `wp_image_editors`

```php
use WPPack\Component\Hook\Attribute\Media\Filter\WpImageEditorsFilter;

class ImageEditorSelector
{
    #[WpImageEditorsFilter]
    public function selectImageEditor(array $editors): array
    {
        // Prefer Imagick
        array_unshift($editors, \WP_Image_Editor_Imagick::class);

        return $editors;
    }
}
```

#### #[WpReadImageMetadataFilter]

**WordPress Hook:** `wp_read_image_metadata`

```php
use WPPack\Component\Hook\Attribute\Media\Filter\WpReadImageMetadataFilter;

class ImageMetadataFilter
{
    #[WpReadImageMetadataFilter]
    public function filterImageMetadata(array $meta, string $file): array
    {
        // Do not store the photographer credit read from the image
        $meta['credit'] = '';

        return $meta;
    }
}
```

### Media library hooks

#### #[AjaxQueryAttachmentsArgsFilter]

**WordPress Hook:** `ajax_query_attachments_args`

```php
use WPPack\Component\Hook\Attribute\Media\Filter\AjaxQueryAttachmentsArgsFilter;

class MediaLibraryFilter
{
    #[AjaxQueryAttachmentsArgsFilter]
    public function filterMediaQuery(array $query): array
    {
        // Show only their own uploads to users who are not administrators
        if (!current_user_can('manage_options')) {
            $query['author'] = get_current_user_id();
        }

        // Filter by a custom taxonomy
        if (!empty($_REQUEST['media_category'])) {
            $query['tax_query'] = [
                [
                    'taxonomy' => 'media_category',
                    'field' => 'term_id',
                    'terms' => intval($_REQUEST['media_category']),
                ],
            ];
        }

        return $query;
    }
}
```

#### #[MediaUploadTabsFilter]

**WordPress Hook:** `media_upload_tabs`

```php
use WPPack\Component\Hook\Attribute\Media\Filter\MediaUploadTabsFilter;

class MediaTabManager
{
    #[MediaUploadTabsFilter]
    public function addCustomTabs(array $tabs): array
    {
        // Add a custom tab
        $tabs['my_custom_tab'] = __('My Custom Media', 'my-plugin');

        return $tabs;
    }
}
```

### Attachment display hooks

#### #[WpGetAttachmentImageAttributesFilter]

**WordPress Hook:** `wp_get_attachment_image_attributes`

```php
use WPPack\Component\Hook\Attribute\Media\Filter\WpGetAttachmentImageAttributesFilter;

class ImageAttributeManager
{
    #[WpGetAttachmentImageAttributesFilter]
    public function enhanceImageAttributes(array $attr, \WP_Post $attachment, $size): array
    {
        // Add native browser lazy loading
        if (!isset($attr['loading'])) {
            $attr['loading'] = 'lazy';
        }

        // Add a responsive srcset if there is none
        if (!isset($attr['srcset'])) {
            $attr['srcset'] = wp_get_attachment_image_srcset($attachment->ID, $size);
        }

        // Add the aspect ratio for CSS
        $metadata = wp_get_attachment_metadata($attachment->ID);
        if ($metadata && isset($metadata['width'], $metadata['height']) && $metadata['height'] > 0) {
            $ratio = $metadata['width'] / $metadata['height'];
            $attr['style'] = sprintf('aspect-ratio: %s;', $ratio);
        }

        return $attr;
    }
}
```

#### #[WpGetAttachmentUrlFilter]

**WordPress Hook:** `wp_get_attachment_url`

```php
use WPPack\Component\Hook\Attribute\Media\Filter\WpGetAttachmentUrlFilter;

class AttachmentUrlModifier
{
    #[WpGetAttachmentUrlFilter]
    public function modifyAttachmentUrl(string $url, int $attachment_id): string
    {
        // Replace with the CDN URL
        if (defined('CDN_URL') && CDN_URL) {
            $upload_dir = wp_get_upload_dir();
            $url = str_replace($upload_dir['baseurl'], CDN_URL, $url);
        }

        return $url;
    }
}
```

#### #[WpGetAttachmentImageSrcFilter]

**WordPress Hook:** `wp_get_attachment_image_src`

```php
use WPPack\Component\Hook\Attribute\Media\Filter\WpGetAttachmentImageSrcFilter;

class ImageSrcModifier
{
    #[WpGetAttachmentImageSrcFilter]
    public function modifyImageSrc(array|false $image): array|false
    {
        // $image is [URL, width, height, whether it is resized]; false if there is no image
        if ($image !== false) {
            $image[0] = set_url_scheme($image[0], 'https');
        }

        return $image;
    }
}
```

#### #[WpCalculateImageSrcsetFilter]

**WordPress Hook:** `wp_calculate_image_srcset`

```php
use WPPack\Component\Hook\Attribute\Media\Filter\WpCalculateImageSrcsetFilter;

class SrcsetModifier
{
    #[WpCalculateImageSrcsetFilter]
    public function limitSrcset(array $sources): array
    {
        // Drop candidates wider than 2048px (the key is the image width)
        return array_filter($sources, static fn(int $width): bool => $width <= 2048, ARRAY_FILTER_USE_KEY);
    }
}
```

#### #[GetAttachedFileFilter]

**WordPress Hook:** `get_attached_file`

```php
use WPPack\Component\Hook\Attribute\Media\Filter\GetAttachedFileFilter;

class AttachedFileResolver
{
    #[GetAttachedFileFilter]
    public function resolveAttachedFile(string|false $file): string|false
    {
        // Replace the path of the attached file
        return $file;
    }
}
```

#### #[WpResourceHintsFilter]

**WordPress Hook:** `wp_resource_hints`

```php
use WPPack\Component\Hook\Attribute\Media\Filter\WpResourceHintsFilter;

class ResourceHintManager
{
    #[WpResourceHintsFilter]
    public function addResourceHints(array $urls, string $relationType): array
    {
        // Add a preconnect to the CDN
        if ($relationType === 'preconnect') {
            $urls[] = 'https://cdn.example.com';
        }

        return $urls;
    }
}
```

### Attachment management hooks

#### #[DeleteAttachmentAction]

**WordPress Hook:** `delete_attachment`

```php
use WPPack\Component\Hook\Attribute\Media\Action\DeleteAttachmentAction;

class AttachmentDeletionHandler
{
    #[DeleteAttachmentAction]
    public function onDeleteAttachment(int $attachment_id): void
    {
        // Clean up related data
        $this->removeFromGalleries($attachment_id);
        $this->clearCdnCache($attachment_id);
        $this->logDeletion($attachment_id);
    }
}
```

## Quick reference

```php
// Upload processing
#[WpHandleUploadFilter(priority?: int = 10)]              // Process the uploaded file
#[WpHandleUploadPrefilterFilter(priority?: int = 10)]     // Validate before the upload
#[UploadMimesFilter(priority?: int = 10)]                 // Allowed MIME types

// Image processing
#[WpGenerateAttachmentMetadataFilter(priority?: int = 10)] // Change the attachment metadata
#[IntermediateSizesAdvancedFilter(priority?: int = 10)]    // Generate custom image sizes
#[WpImageEditorsFilter(priority?: int = 10)]              // Select the image editor
#[WpReadImageMetadataFilter(priority?: int = 10)]         // Change the metadata read from the image

// Media library
#[AjaxQueryAttachmentsArgsFilter(priority?: int = 10)]    // Filter the media query
#[MediaUploadTabsFilter(priority?: int = 10)]             // Add upload tabs

// Display
#[WpGetAttachmentImageAttributesFilter(priority?: int = 10)] // Image attributes
#[WpGetAttachmentUrlFilter(priority?: int = 10)]          // Attachment URL
#[WpGetAttachmentImageSrcFilter(priority?: int = 10)]     // Image URL and size
#[WpCalculateImageSrcsetFilter(priority?: int = 10)]      // srcset candidates
#[GetAttachedFileFilter(priority?: int = 10)]             // Path of the attached file
#[WpResourceHintsFilter(priority?: int = 10)]             // Resource hints

// Management
#[DeleteAttachmentAction(priority?: int = 10)]            // Before an attachment is deleted
```

For hooks without a dedicated attribute, such as `add_attachment` and `attachment_fields_to_edit`, use the generic `#[Action]` / `#[Filter]`.
