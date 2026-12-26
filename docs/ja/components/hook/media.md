# Media Named Hook アトリビュート

[English](../../../components/hook/media.md) | 日本語

メディアのフック（アップロード、画像の処理、メディアライブラリ、表示）に対応するアトリビュートです。名前空間は `WPPack\Component\Hook\Attribute\Media\Action` と `WPPack\Component\Hook\Attribute\Media\Filter` です。使い方は [Hook](README.md) を参照してください。

## アクション

| アトリビュート | WordPress フック | 説明 |
|---|---|---|
| `#[DeleteAttachmentAction]` | `delete_attachment` | 添付ファイルの削除前に処理を実行する |

## フィルター

| アトリビュート | WordPress フック | 説明 |
|---|---|---|
| `#[WpHandleUploadFilter]` | `wp_handle_upload` | アップロードされたファイルを処理する |
| `#[WpHandleUploadPrefilterFilter]` | `wp_handle_upload_prefilter` | アップロードの処理前にファイルを検証する |
| `#[UploadMimesFilter]` | `upload_mimes` | 許可する MIME タイプを変更する |
| `#[WpGenerateAttachmentMetadataFilter]` | `wp_generate_attachment_metadata` | 添付ファイルのメタデータを変更する |
| `#[IntermediateSizesAdvancedFilter]` | `intermediate_image_sizes_advanced` | 生成する画像サイズを変更する |
| `#[WpImageEditorsFilter]` | `wp_image_editors` | 画像エディターのクラスを選択する |
| `#[WpReadImageMetadataFilter]` | `wp_read_image_metadata` | 画像から読み取ったメタデータを変更する |
| `#[AjaxQueryAttachmentsArgsFilter]` | `ajax_query_attachments_args` | メディアライブラリのクエリを変更する |
| `#[MediaUploadTabsFilter]` | `media_upload_tabs` | アップロード画面のタブを追加する |
| `#[WpGetAttachmentImageAttributesFilter]` | `wp_get_attachment_image_attributes` | 画像の属性を変更する |
| `#[WpGetAttachmentUrlFilter]` | `wp_get_attachment_url` | 添付ファイルの URL を変更する |
| `#[WpGetAttachmentImageSrcFilter]` | `wp_get_attachment_image_src` | 画像の URL とサイズを変更する |
| `#[WpCalculateImageSrcsetFilter]` | `wp_calculate_image_srcset` | `srcset` の候補を変更する |
| `#[GetAttachedFileFilter]` | `get_attached_file` | 添付ファイルのパスを変更する |
| `#[WpResourceHintsFilter]` | `wp_resource_hints` | リソースヒントを変更する |

## 使用上の補足

`add_attachment` や `attachment_fields_to_edit` など、専用のアトリビュートがないフックには、汎用の `#[Action]` / `#[Filter]` を使用します。

## 例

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

    // 撮影者の情報を保存しない
    #[WpReadImageMetadataFilter]
    public function removeCredit(array $meta, string $file): array
    {
        $meta['credit'] = '';

        return $meta;
    }

    // 管理者以外には自分のファイルのみを表示する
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

    // $image は [URL, 幅, 高さ, リサイズ済みか]。画像がない場合は false
    #[WpGetAttachmentImageSrcFilter]
    public function useHttps(array|false $image): array|false
    {
        if ($image !== false) {
            $image[0] = set_url_scheme($image[0], 'https');
        }

        return $image;
    }

    // 幅 2048px を超える候補を除外する（キーは画像の幅）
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

ほかの例: [アップロードの検証](examples.md#アップロードの検証)
