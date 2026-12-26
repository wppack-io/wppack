# Block Named Hook アトリビュート

[English](../../../components/hook/block.md) | 日本語

ブロックエディターのフック（アセット、カテゴリ、登録、レンダリング）に対応するアトリビュートです。名前空間は `WPPack\Component\Hook\Attribute\Block\Action` と `WPPack\Component\Hook\Attribute\Block\Filter` です。使い方は [Hook](README.md) を参照してください。

## アクション

| アトリビュート | WordPress フック | 説明 |
|---|---|---|
| `#[EnqueueBlockAssetsAction]` | `enqueue_block_assets` | フロントエンドとエディターで共通のアセットを読み込む |
| `#[EnqueueBlockEditorAssetsAction]` | `enqueue_block_editor_assets` | ブロックエディター専用のアセットを読み込む |

## フィルター

| アトリビュート | WordPress フック | 説明 |
|---|---|---|
| `#[BlockCategoriesAllFilter]` | `block_categories_all` | ブロックのカテゴリを追加、変更する |
| `#[BlockEditorSettingsAllFilter]` | `block_editor_settings_all` | ブロックエディターの設定を変更する |
| `#[BlockTypeMetadataFilter]` | `block_type_metadata` | ブロックタイプのメタデータを変更する |
| `#[BlockTypeMetadataSettingsFilter]` | `block_type_metadata_settings` | メタデータから作成されたブロックタイプの設定を変更する |
| `#[RegisterBlockTypeArgsFilter]` | `register_block_type_args` | ブロックタイプの登録時の引数を変更する |
| `#[PreRenderBlockFilter]` | `pre_render_block` | ブロックのレンダリング前に内容を差し替える |
| `#[RenderBlockFilter]` | `render_block` | ブロックの出力を変更する |
| `#[RenderBlockDataFilter]` | `render_block_data` | レンダリングに使用するブロックのデータを変更する |
| `#[RestPreInsertBlockFilter]` | `rest_pre_insert_wp_block` | REST API で同期パターン（投稿タイプ `wp_block`）を保存する前にデータを変更する |
| `#[RestPrepareBlockFilter]` | `rest_prepare_wp_block` | 同期パターン（投稿タイプ `wp_block`）の REST API レスポンスを変更する |

## 例

```php
use WPPack\Component\Hook\Attribute\Block\Action\EnqueueBlockEditorAssetsAction;
use WPPack\Component\Hook\Attribute\Block\Filter\BlockCategoriesAllFilter;
use WPPack\Component\Hook\Attribute\Block\Filter\BlockEditorSettingsAllFilter;
use WPPack\Component\Hook\Attribute\Block\Filter\PreRenderBlockFilter;
use WPPack\Component\Hook\Attribute\Block\Filter\RegisterBlockTypeArgsFilter;
use WPPack\Component\Hook\Attribute\Block\Filter\RenderBlockDataFilter;
use WPPack\Component\Hook\Attribute\Block\Filter\RenderBlockFilter;

final class BlockSubscriber
{
    #[EnqueueBlockEditorAssetsAction]
    public function enqueueEditorAssets(): void
    {
        wp_enqueue_script(
            'my-plugin-blocks',
            plugins_url('build/blocks.js', __DIR__),
            ['wp-blocks', 'wp-element', 'wp-editor'],
            '1.0.0',
            true,
        );
    }

    #[BlockCategoriesAllFilter]
    public function addCategory(array $categories, \WP_Block_Editor_Context $context): array
    {
        array_unshift($categories, [
            'slug' => 'my-plugin',
            'title' => __('My Plugin Blocks', 'my-plugin'),
            'icon' => 'star-filled',
        ]);

        return $categories;
    }

    #[BlockEditorSettingsAllFilter]
    public function addFontSizes(array $settings, \WP_Block_Editor_Context $context): array
    {
        $settings['__experimentalFeatures']['typography']['fontSizes']['custom'] = [
            ['name' => __('Extra Small', 'my-plugin'), 'slug' => 'extra-small', 'size' => '12px'],
            ['name' => __('Extra Large', 'my-plugin'), 'slug' => 'extra-large', 'size' => '48px'],
        ];

        return $settings;
    }

    #[RegisterBlockTypeArgsFilter]
    public function hideFromInserter(array $args, string $blockType): array
    {
        if (in_array($blockType, ['core/latest-comments', 'core/rss'], true)) {
            $args['supports'] = array_merge($args['supports'] ?? [], ['inserter' => false]);
        }

        return $args;
    }

    #[PreRenderBlockFilter]
    public function useCachedOutput(?string $preRender, array $parsedBlock, ?\WP_Block $parentBlock): ?string
    {
        if ($parsedBlock['blockName'] !== 'my-plugin/expensive-block') {
            return $preRender;
        }

        $cached = wp_cache_get('block_' . md5(serialize($parsedBlock['attrs'])), 'my-plugin-blocks');

        return $cached === false ? $preRender : $cached;
    }

    #[RenderBlockDataFilter]
    public function addParagraphClass(array $parsedBlock, array $sourceBlock, ?\WP_Block $parentBlock): array
    {
        if ($parsedBlock['blockName'] === 'core/paragraph') {
            $parsedBlock['attrs']['className'] = trim(($parsedBlock['attrs']['className'] ?? '') . ' my-plugin-paragraph');
        }

        return $parsedBlock;
    }

    #[RenderBlockFilter]
    public function wrapTable(string $blockContent, array $block): string
    {
        return $block['blockName'] === 'core/table'
            ? '<div class="table-responsive">' . $blockContent . '</div>'
            : $blockContent;
    }
}
```
