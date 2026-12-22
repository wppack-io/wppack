# Block コンポーネント

[English](../../components/block.md) | 日本語

**パッケージ:** `wppack/block`
**名前空間:** `WPPack\Component\Block\`
**Category:** Content

WordPress ブロックエディター（Gutenberg）のためのコンポーネントです。

> [!WARNING]
> このパッケージにはまだクラスがありません。ブロックの登録には WordPress の `register_block_type()` を使ってください。ブロック関連の WordPress フックは、Hook コンポーネント（`wppack/hook`）のアトリビュートで利用できます。

## インストール

ブロックのフックをアトリビュートで利用するには、Hook コンポーネントをインストールします。

```bash
composer require wppack/hook
```

## 基本コンセプト

### Before（従来の WordPress）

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

### After（WPPack）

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

## Named Hook アトリビュート

ブロック関連のアトリビュートは `WPPack\Component\Hook\Attribute\Block\` にあります。

| アトリビュート | WordPress フック |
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

→ 詳細は [Hook コンポーネントのドキュメント](./hook/block.md) を参照してください。
