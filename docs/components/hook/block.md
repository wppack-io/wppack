# Block named hook attributes

English | [日本語](../../ja/components/hook/block.md)

Attributes for the hooks of the block editor (assets, categories, registration and rendering). The namespaces are `WPPack\Component\Hook\Attribute\Block\Action` and `WPPack\Component\Hook\Attribute\Block\Filter`. For usage, see [Hook](README.md).

## Actions

| Attribute | WordPress hook | Description |
|---|---|---|
| `#[EnqueueBlockAssetsAction]` | `enqueue_block_assets` | Load block assets shared by the front end and the editor |
| `#[EnqueueBlockEditorAssetsAction]` | `enqueue_block_editor_assets` | Load assets only for the block editor |

## Filters

| Attribute | WordPress hook | Description |
|---|---|---|
| `#[BlockCategoriesAllFilter]` | `block_categories_all` | Add or change block categories |
| `#[BlockEditorSettingsAllFilter]` | `block_editor_settings_all` | Change the block editor settings |
| `#[BlockTypeMetadataFilter]` | `block_type_metadata` | Change the metadata of a block type |
| `#[BlockTypeMetadataSettingsFilter]` | `block_type_metadata_settings` | Change the settings taken from the metadata of a block type |
| `#[RegisterBlockTypeArgsFilter]` | `register_block_type_args` | Change the arguments when a block type is registered |
| `#[PreRenderBlockFilter]` | `pre_render_block` | Replace the content before a block is rendered |
| `#[RenderBlockFilter]` | `render_block` | Change the rendered output of a block |
| `#[RenderBlockDataFilter]` | `render_block_data` | Change the data a block is rendered from |
| `#[RestPreInsertBlockFilter]` | `rest_pre_insert_wp_block` | Change the data before a synced pattern (post type `wp_block`) is inserted or updated through the REST API |
| `#[RestPrepareBlockFilter]` | `rest_prepare_wp_block` | Change the REST API response of a synced pattern (post type `wp_block`) |

## Example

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
