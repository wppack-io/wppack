# Block component

English | [日本語](../ja/components/block.md)

**Package:** `wppack/block`
**Namespace:** `WPPack\Component\Block\`
**Category:** Content

A component for the WordPress block editor (Gutenberg).

> [!WARNING]
> This package has no classes yet. Use `register_block_type()` of WordPress to register blocks. The WordPress hooks related to blocks are available through the attributes of the Hook component (`wppack/hook`).

## Installation

To use the block hooks as attributes, install the Hook component.

```bash
composer require wppack/hook
```

## Basic concepts

### Before (traditional WordPress)

```php
add_filter('render_block', function (string $block_content, array $block): string {
    if ($block['blockName'] !== 'core/table') {
        return $block_content;
    }

    return '<div class="table-wrapper">' . $block_content . '</div>';
}, 10, 2);

add_filter('block_categories_all', function (array $categories): array {
    $categories[] = ['slug' => 'my-plugin', 'title' => __('My Plugin', 'my-plugin')];

    return $categories;
});
```

### After (WPPack)

```php
use WPPack\Component\Hook\Attribute\AsHookSubscriber;
use WPPack\Component\Hook\Attribute\Block\Filter\BlockCategoriesAllFilter;
use WPPack\Component\Hook\Attribute\Block\Filter\RenderBlockFilter;

#[AsHookSubscriber]
final class BlockCustomizer
{
    #[RenderBlockFilter]
    public function wrapTables(string $blockContent, array $block): string
    {
        if ($block['blockName'] !== 'core/table') {
            return $blockContent;
        }

        return '<div class="table-wrapper">' . $blockContent . '</div>';
    }

    #[BlockCategoriesAllFilter]
    public function addCategory(array $categories): array
    {
        $categories[] = ['slug' => 'my-plugin', 'title' => __('My Plugin', 'my-plugin')];

        return $categories;
    }
}
```

## Named Hook attributes

The attributes related to blocks are in `WPPack\Component\Hook\Attribute\Block\`.

| Attribute | WordPress hook |
|--------------|----------------|
| `Action\EnqueueBlockAssetsAction` | `enqueue_block_assets` |
| `Action\EnqueueBlockEditorAssetsAction` | `enqueue_block_editor_assets` |
| `Filter\BlockCategoriesAllFilter` | `block_categories_all` |
| `Filter\BlockEditorSettingsAllFilter` | `block_editor_settings_all` |
| `Filter\BlockTypeMetadataFilter` | `block_type_metadata` |
| `Filter\BlockTypeMetadataSettingsFilter` | `block_type_metadata_settings` |
| `Filter\RegisterBlockTypeArgsFilter` | `register_block_type_args` |
| `Filter\PreRenderBlockFilter` | `pre_render_block` |
| `Filter\RenderBlockDataFilter` | `render_block_data` |
| `Filter\RenderBlockFilter` | `render_block` |
| `Filter\RestPreInsertBlockFilter` | `rest_pre_insert_wp_block` |
| `Filter\RestPrepareBlockFilter` | `rest_prepare_wp_block` |

→ See the [Hook component documentation](./hook/block.md) for details.
