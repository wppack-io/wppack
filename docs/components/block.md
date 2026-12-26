# Block

English | [日本語](../ja/components/block.md)

A component for the WordPress block editor.

> [!WARNING]
> This package has no classes yet. Use `register_block_type()` of WordPress to register blocks. The WordPress hooks related to blocks are available through the attributes of the [Hook](hook/README.md) component (`wppack/hook`).

## Installation

```bash
composer require wppack/hook
```

## Using the block hooks

This example wraps table blocks in a `div` element and adds a block category.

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

For how to register the class, see [Hook](hook/README.md#register-your-first-hook). For the list of attributes, see [Block named hook attributes](hook/block.md).
