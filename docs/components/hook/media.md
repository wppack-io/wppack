# Media named hook attributes

English | [日本語](../../ja/components/hook/media.md)

Attributes for the hooks of media (uploads, image processing, the media library and display). The namespaces are `WPPack\Component\Hook\Attribute\Media\Action` and `WPPack\Component\Hook\Attribute\Media\Filter`. For usage, see [Hook](README.md).

## Actions

| Attribute | WordPress hook | Description |
|---|---|---|
| `#[DeleteAttachmentAction]` | `delete_attachment` | Run before an attachment is deleted |

## Filters

| Attribute | WordPress hook | Description |
|---|---|---|
| `#[WpHandleUploadFilter]` | `wp_handle_upload` | Process the uploaded file |
| `#[WpHandleUploadPrefilterFilter]` | `wp_handle_upload_prefilter` | Validate a file before the upload is processed |
| `#[UploadMimesFilter]` | `upload_mimes` | Change the allowed MIME types |
| `#[WpGenerateAttachmentMetadataFilter]` | `wp_generate_attachment_metadata` | Change the attachment metadata |
| `#[IntermediateSizesAdvancedFilter]` | `intermediate_image_sizes_advanced` | Change the image sizes to generate |
| `#[WpImageEditorsFilter]` | `wp_image_editors` | Select the image editor class |
| `#[WpReadImageMetadataFilter]` | `wp_read_image_metadata` | Change the metadata read from the image |
| `#[AjaxQueryAttachmentsArgsFilter]` | `ajax_query_attachments_args` | Change the query of the media library |
| `#[MediaUploadTabsFilter]` | `media_upload_tabs` | Add upload tabs |
| `#[WpGetAttachmentImageAttributesFilter]` | `wp_get_attachment_image_attributes` | Change the image attributes |
| `#[WpGetAttachmentUrlFilter]` | `wp_get_attachment_url` | Change the attachment URL |
| `#[WpGetAttachmentImageSrcFilter]` | `wp_get_attachment_image_src` | Change the image URL and size |
| `#[WpCalculateImageSrcsetFilter]` | `wp_calculate_image_srcset` | Change the `srcset` candidates |
| `#[GetAttachedFileFilter]` | `get_attached_file` | Change the path of the attached file |
| `#[WpResourceHintsFilter]` | `wp_resource_hints` | Change the resource hints |

## Notes

For hooks without a dedicated attribute, such as `add_attachment` and `attachment_fields_to_edit`, use the generic `#[Action]` / `#[Filter]`.

## Example

```php
use WPPack\Component\Hook\Attribute\Media\Action\DeleteAttachmentAction;
use WPPack\Component\Hook\Attribute\Media\Filter\AjaxQueryAttachmentsArgsFilter;
use WPPack\Component\Hook\Attribute\Media\Filter\GetAttachedFileFilter;
use WPPack\Component\Hook\Attribute\Media\Filter\IntermediateSizesAdvancedFilter;
use WPPack\Component\Hook\Attribute\Media\Filter\MediaUploadTabsFilter;
use WPPack\Component\Hook\Attribute\Media\Filter\UploadMimesFilter;
use WPPack\Component\Hook\Attribute\Media\Filter\WpCalculateImageSrcsetFilter;
use WPPack\Component\Hook\Attribute\Media\Filter\WpGenerateAttachmentMetadataFilter;
use WPPack\Component\Hook\Attribute\Media\Filter\WpGetAttachmentImageAttributesFilter;
use WPPack\Component\Hook\Attribute\Media\Filter\WpGetAttachmentImageSrcFilter;
use WPPack\Component\Hook\Attribute\Media\Filter\WpGetAttachmentUrlFilter;
use WPPack\Component\Hook\Attribute\Media\Filter\WpImageEditorsFilter;
use WPPack\Component\Hook\Attribute\Media\Filter\WpReadImageMetadataFilter;
use WPPack\Component\Hook\Attribute\Media\Filter\WpResourceHintsFilter;

final class MediaSubscriber
{
    #[UploadMimesFilter]
    public function customizeMimeTypes(array $mimes): array
    {
        $mimes['svg'] = 'image/svg+xml';
        unset($mimes['exe']);

        return $mimes;
    }

    #[IntermediateSizesAdvancedFilter]
    public function addResponsiveSize(array $sizes, array $metadata): array
    {
        $sizes['responsive_small'] = ['width' => 480, 'height' => 9999, 'crop' => false];

        return $sizes;
    }

    #[WpGenerateAttachmentMetadataFilter]
    public function recordProcessedAt(array $metadata, int $attachmentId): array
    {
        $metadata['my_plugin_processed_at'] = time();

        return $metadata;
    }

    #[WpImageEditorsFilter]
    public function preferImagick(array $editors): array
    {
        array_unshift($editors, \WP_Image_Editor_Imagick::class);

        return $editors;
    }

    // Do not store the photographer credit
    #[WpReadImageMetadataFilter]
    public function removeCredit(array $meta, string $file): array
    {
        $meta['credit'] = '';

        return $meta;
    }

    // Show users who are not administrators only their own files
    #[AjaxQueryAttachmentsArgsFilter]
    public function limitToOwnFiles(array $query): array
    {
        if (!current_user_can('manage_options')) {
            $query['author'] = get_current_user_id();
        }

        return $query;
    }

    #[MediaUploadTabsFilter]
    public function addTab(array $tabs): array
    {
        $tabs['my_custom_tab'] = __('My Custom Media', 'my-plugin');

        return $tabs;
    }

    #[WpGetAttachmentImageAttributesFilter]
    public function addAspectRatio(array $attr, ?\WP_Post $attachment, string|array $size): array
    {
        $metadata = $attachment ? wp_get_attachment_metadata($attachment->ID) : false;
        if (!empty($metadata['width']) && !empty($metadata['height'])) {
            $attr['style'] = sprintf('aspect-ratio: %s;', $metadata['width'] / $metadata['height']);
        }

        return $attr;
    }

    #[WpGetAttachmentUrlFilter]
    public function useCdnUrl(string $url, int $attachmentId): string
    {
        return str_replace(wp_get_upload_dir()['baseurl'], 'https://cdn.example.com/uploads', $url);
    }

    // $image is [URL, width, height, whether it is resized], or false if there is no image
    #[WpGetAttachmentImageSrcFilter]
    public function useHttps(array|false $image): array|false
    {
        if ($image !== false) {
            $image[0] = set_url_scheme($image[0], 'https');
        }

        return $image;
    }

    // Remove candidates wider than 2048px (the key is the image width)
    #[WpCalculateImageSrcsetFilter]
    public function limitSrcset(array $sources): array
    {
        return array_filter($sources, static fn(int $width): bool => $width <= 2048, ARRAY_FILTER_USE_KEY);
    }

    #[GetAttachedFileFilter]
    public function resolvePath(string|false $file): string|false
    {
        return $file;
    }

    #[WpResourceHintsFilter]
    public function preconnectToCdn(array $urls, string $relationType): array
    {
        if ($relationType === 'preconnect') {
            $urls[] = 'https://cdn.example.com';
        }

        return $urls;
    }

    #[DeleteAttachmentAction]
    public function clearCache(int $attachmentId): void
    {
        wp_cache_delete("gallery_{$attachmentId}", 'my-plugin');
    }
}
```

More examples: [Upload validation](examples.md#upload-validation)
