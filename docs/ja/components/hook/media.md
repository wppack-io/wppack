# Media Named Hook アトリビュート

[English](../../../components/hook/media.md) | 日本語

## Named Hook アトリビュート

> Named Hook を使用するサブスクライバーの推奨配置先: `src/Media/Subscriber/`

### アップロードフック

#### #[WpHandleUploadFilter]

**WordPress Hook:** `wp_handle_upload`

```php
use WPPack\Component\Hook\Attribute\Media\Filter\WpHandleUploadFilter;

class UploadHandler
{
    #[WpHandleUploadFilter]
    public function processUpload(array $file): array
    {
        // ファイルタイプをより厳密にバリデーション
        if (!$this->isAllowedFileType($file['type'], $file['file'])) {
            $file['error'] = __('This file type is not allowed.', 'wppack');
            return $file;
        }

        // アップロード時に画像を最適化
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
        // ユーザーロールごとのファイルサイズ制限をチェック
        $max_size = $this->getMaxUploadSize();
        if ($file['size'] > $max_size) {
            $file['error'] = sprintf(
                __('File size exceeds maximum allowed size of %s.', 'wppack'),
                size_format($max_size)
            );
            return $file;
        }

        // ファイル名のバリデーション
        if (!$this->isValidFilename($file['name'])) {
            $file['error'] = __('Invalid filename. Please use only letters, numbers, hyphens, and underscores.', 'wppack');
            return $file;
        }

        // ストレージ容量のチェック
        if (!$this->hasStorageSpace($file['size'])) {
            $file['error'] = __('Storage quota exceeded.', 'wppack');
            return $file;
        }

        // 必要に応じてファイル名を変更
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
        // SVG を許可
        $mimes['svg'] = 'image/svg+xml';

        // WebP を許可
        $mimes['webp'] = 'image/webp';

        // 実行ファイルを禁止
        unset($mimes['exe']);

        return $mimes;
    }
}
```

### 画像処理フック

#### #[WpGenerateAttachmentMetadataFilter]

**WordPress Hook:** `wp_generate_attachment_metadata`

```php
use WPPack\Component\Hook\Attribute\Media\Filter\WpGenerateAttachmentMetadataFilter;

class AttachmentMetadataProcessor
{
    #[WpGenerateAttachmentMetadataFilter]
    public function enhanceMetadata(array $metadata, int $attachment_id): array
    {
        // EXIF データの追加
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
        // Retina バージョンの追加
        foreach ($sizes as $name => $size) {
            $sizes[$name . '_2x'] = [
                'width' => $size['width'] * 2,
                'height' => $size['height'] * 2,
                'crop' => $size['crop'] ?? false,
            ];
        }

        // レスポンシブサイズの追加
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
        // Imagick を優先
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
        // 画像から読み取った撮影者情報を保存しない
        $meta['credit'] = '';

        return $meta;
    }
}
```

### メディアライブラリフック

#### #[AjaxQueryAttachmentsArgsFilter]

**WordPress Hook:** `ajax_query_attachments_args`

```php
use WPPack\Component\Hook\Attribute\Media\Filter\AjaxQueryAttachmentsArgsFilter;

class MediaLibraryFilter
{
    #[AjaxQueryAttachmentsArgsFilter]
    public function filterMediaQuery(array $query): array
    {
        // 管理者以外は自分のアップロードのみにフィルタリング
        if (!current_user_can('manage_options')) {
            $query['author'] = get_current_user_id();
        }

        // カスタムタクソノミーによるフィルタリング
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
        // カスタムタブの追加
        $tabs['my_custom_tab'] = __('My Custom Media', 'my-plugin');

        return $tabs;
    }
}
```

### アタッチメント表示フック

#### #[WpGetAttachmentImageAttributesFilter]

**WordPress Hook:** `wp_get_attachment_image_attributes`

```php
use WPPack\Component\Hook\Attribute\Media\Filter\WpGetAttachmentImageAttributesFilter;

class ImageAttributeManager
{
    #[WpGetAttachmentImageAttributesFilter]
    public function enhanceImageAttributes(array $attr, \WP_Post $attachment, $size): array
    {
        // ブラウザネイティブの遅延読み込みを追加
        if (!isset($attr['loading'])) {
            $attr['loading'] = 'lazy';
        }

        // レスポンシブ srcset が存在しない場合に追加
        if (!isset($attr['srcset'])) {
            $attr['srcset'] = wp_get_attachment_image_srcset($attachment->ID, $size);
        }

        // CSS 用のアスペクト比を追加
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
        // CDN URL に置換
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
        // $image は [URL, 幅, 高さ, リサイズ済みか]。画像がない場合は false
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
        // 幅 2048px を超える候補を除外（キーは画像の幅）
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
        // 添付ファイルのパスを差し替え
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
        // CDN への事前接続を追加
        if ($relationType === 'preconnect') {
            $urls[] = 'https://cdn.example.com';
        }

        return $urls;
    }
}
```

### アタッチメント管理フック

#### #[DeleteAttachmentAction]

**WordPress Hook:** `delete_attachment`

```php
use WPPack\Component\Hook\Attribute\Media\Action\DeleteAttachmentAction;

class AttachmentDeletionHandler
{
    #[DeleteAttachmentAction]
    public function onDeleteAttachment(int $attachment_id): void
    {
        // 関連データをクリーンアップ
        $this->removeFromGalleries($attachment_id);
        $this->clearCdnCache($attachment_id);
        $this->logDeletion($attachment_id);
    }
}
```

## クイックリファレンス

```php
// アップロード処理
#[WpHandleUploadFilter(priority?: int = 10)]              // アップロードされたファイルの処理
#[WpHandleUploadPrefilterFilter(priority?: int = 10)]     // アップロード前のバリデーション
#[UploadMimesFilter(priority?: int = 10)]                 // 許可される MIME タイプ

// 画像処理
#[WpGenerateAttachmentMetadataFilter(priority?: int = 10)] // アタッチメントメタデータの変更
#[IntermediateSizesAdvancedFilter(priority?: int = 10)]    // カスタム画像サイズの生成
#[WpImageEditorsFilter(priority?: int = 10)]              // 画像エディターの選択
#[WpReadImageMetadataFilter(priority?: int = 10)]         // 画像から読み取ったメタデータの変更

// メディアライブラリ
#[AjaxQueryAttachmentsArgsFilter(priority?: int = 10)]    // メディアクエリのフィルタリング
#[MediaUploadTabsFilter(priority?: int = 10)]             // アップロードタブの追加

// 表示
#[WpGetAttachmentImageAttributesFilter(priority?: int = 10)] // 画像属性
#[WpGetAttachmentUrlFilter(priority?: int = 10)]          // アタッチメント URL
#[WpGetAttachmentImageSrcFilter(priority?: int = 10)]     // 画像の URL とサイズ
#[WpCalculateImageSrcsetFilter(priority?: int = 10)]      // srcset の候補
#[GetAttachedFileFilter(priority?: int = 10)]             // 添付ファイルのパス
#[WpResourceHintsFilter(priority?: int = 10)]             // リソースヒント

// 管理
#[DeleteAttachmentAction(priority?: int = 10)]            // アタッチメント削除前
```

`add_attachment` や `attachment_fields_to_edit` など、専用のアトリビュートがないフックには汎用の `#[Action]` / `#[Filter]` を使います。
