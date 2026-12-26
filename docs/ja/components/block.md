# Block

[English](../../components/block.md) | 日本語

WordPress のブロックエディターのためのコンポーネントです。

> [!WARNING]
> このパッケージには、まだクラスがありません。ブロックの登録には、WordPress の `register_block_type()` を使用してください。ブロックに関する WordPress のフックは、[Hook](hook/README.md) コンポーネント（`wppack/hook`）のアトリビュートで使用できます。

## インストール

```bash
composer require wppack/hook
```

## ブロックのフックを使用する

テーブルブロックを `div` 要素で囲み、ブロックのカテゴリを追加する例です。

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

登録方法は [Hook](hook/README.md#最初のフックを登録する) を、アトリビュートの一覧は [Block Named Hook アトリビュート](hook/block.md) を参照してください。
