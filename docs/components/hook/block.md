# Block named hook attributes

English | [日本語](../../ja/components/hook/block.md)

Named hook attributes for hooks of the Gutenberg block editor (block asset loading, category management, rendering customization, block registration settings, and more).

> Recommended location for subscribers that use named hooks: `src/Block/Subscriber/`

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
| `#[RestPreInsertBlockFilter]` | `rest_pre_insert_block` | Change the data before a block is inserted through the REST API |
| `#[RestPrepareBlockFilter]` | `rest_prepare_block` | Change the REST API response of a block |

> WordPress core does not fire `rest_pre_insert_block` or `rest_prepare_block`. For the REST API of synced patterns (post type `wp_block`), use `#[Filter('rest_pre_insert_wp_block')]` / `#[Filter('rest_prepare_wp_block')]`.

## Code examples

### Manage block categories and editor assets

```php
<?php

declare(strict_types=1);

namespace App\Block\Subscriber;

use WPPack\Component\Hook\Attribute\Block\Action\EnqueueBlockEditorAssetsAction;
use WPPack\Component\Hook\Attribute\Block\Filter\BlockCategoriesAllFilter;
use WPPack\Component\Hook\Attribute\Block\Filter\BlockEditorSettingsAllFilter;

final class BlockEditorSubscriber
{
    #[BlockCategoriesAllFilter]
    public function addCustomCategories(array $categories, \WP_Block_Editor_Context $context): array
    {
        array_unshift($categories, [
            'slug' => 'my-plugin',
            'title' => __('My Plugin Blocks', 'my-plugin'),
            'icon' => 'star-filled',
        ]);

        return $categories;
    }

    #[EnqueueBlockEditorAssetsAction]
    public function enqueueEditorAssets(): void
    {
        wp_enqueue_script(
            'my-plugin-blocks',
            plugins_url('build/blocks.js', __DIR__),
            ['wp-blocks', 'wp-element', 'wp-editor'],
            '1.0.0',
            true
        );

        wp_enqueue_style(
            'my-plugin-blocks-editor',
            plugins_url('build/editor.css', __DIR__),
            ['wp-edit-blocks'],
            '1.0.0'
        );
    }

    #[BlockEditorSettingsAllFilter]
    public function customizeEditorSettings(array $settings, \WP_Block_Editor_Context $context): array
    {
        // Add custom font sizes
        $settings['__experimentalFeatures']['typography']['fontSizes']['custom'] = [
            ['name' => __('Extra Small', 'my-plugin'), 'slug' => 'extra-small', 'size' => '12px'],
            ['name' => __('Extra Large', 'my-plugin'), 'slug' => 'extra-large', 'size' => '48px'],
        ];

        return $settings;
    }
}
```

### Customize block rendering

```php
<?php

declare(strict_types=1);

namespace App\Block\Subscriber;

use WPPack\Component\Hook\Attribute\Block\Filter\RenderBlockFilter;
use WPPack\Component\Hook\Attribute\Block\Filter\PreRenderBlockFilter;
use WPPack\Component\Hook\Attribute\Block\Filter\RenderBlockDataFilter;

final class BlockRenderSubscriber
{
    #[PreRenderBlockFilter]
    public function preRenderBlock(?string $preRender, array $parsedBlock, ?\WP_Block $parentBlock): ?string
    {
        // Get a specific block from the cache
        if ($parsedBlock['blockName'] === 'my-plugin/expensive-block') {
            $cacheKey = 'block_' . md5(serialize($parsedBlock['attrs']));
            $cached = wp_cache_get($cacheKey, 'my-plugin-blocks');
            if ($cached !== false) {
                return $cached;
            }
        }

        return $preRender;
    }

    #[RenderBlockFilter]
    public function modifyBlockOutput(string $blockContent, array $block): string
    {
        // Add lazy loading to image blocks
        if ($block['blockName'] === 'core/image') {
            $blockContent = str_replace('<img ', '<img loading="lazy" ', $blockContent);
        }

        // Add a responsive wrapper to table blocks
        if ($block['blockName'] === 'core/table') {
            $blockContent = '<div class="table-responsive">' . $blockContent . '</div>';
        }

        return $blockContent;
    }

    #[RenderBlockDataFilter]
    public function modifyBlockData(array $parsedBlock, array $sourceBlock, ?\WP_Block $parentBlock): array
    {
        // Add a default class to paragraph blocks
        if ($parsedBlock['blockName'] === 'core/paragraph') {
            $parsedBlock['attrs']['className'] = trim(
                ($parsedBlock['attrs']['className'] ?? '') . ' my-plugin-paragraph'
            );
        }

        return $parsedBlock;
    }
}
```

### Control block type registration

```php
<?php

declare(strict_types=1);

namespace App\Block\Subscriber;

use WPPack\Component\Hook\Attribute\Block\Action\EnqueueBlockAssetsAction;
use WPPack\Component\Hook\Attribute\Block\Filter\RegisterBlockTypeArgsFilter;

final class BlockRegistrationSubscriber
{
    #[RegisterBlockTypeArgsFilter]
    public function modifyBlockTypeArgs(array $args, string $blockType): array
    {
        // Hide specific core blocks from the inserter
        $disabledBlocks = ['core/latest-comments', 'core/rss'];
        if (in_array($blockType, $disabledBlocks, true)) {
            $args['supports'] = array_merge($args['supports'] ?? [], ['inserter' => false]);
        }

        return $args;
    }

    #[EnqueueBlockAssetsAction]
    public function enqueueSharedAssets(): void
    {
        wp_enqueue_style(
            'my-plugin-blocks-shared',
            plugins_url('build/blocks-shared.css', __DIR__),
            [],
            '1.0.0'
        );
    }
}
```
