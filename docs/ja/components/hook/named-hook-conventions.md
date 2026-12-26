# Named Hook の規約

[English](../../../components/hook/named-hook-conventions.md) | 日本語

Named Hook アトリビュートの配置、命名、作成方法の規約です。アトリビュートの一覧は [Hook](README.md#分野別のアトリビュート) を参照してください。

## 配置

WPPack の Named Hook アトリビュートは、すべて Hook コンポーネントに配置します。`wppack/hook` をインストールするだけで、すべてのアトリビュートを使用できます。

| 種類 | 名前空間 |
|---|---|
| ライフサイクル | `WPPack\Component\Hook\Attribute\Action\{HookName}Action` |
| 分野別のアクション | `WPPack\Component\Hook\Attribute\{Name}\Action\{HookName}Action` |
| 分野別のフィルター | `WPPack\Component\Hook\Attribute\{Name}\Filter\{HookName}Filter` |

`{Name}` は、`PostType` や `Admin` のようなコンポーネント名です。

```
src/Component/Hook/src/Attribute/
├── Action.php              # 汎用の基底クラス
├── Filter.php              # 汎用の基底クラス
├── Action/                 # ライフサイクル
│   ├── InitAction.php
│   └── ...
├── Admin/
│   ├── Action/
│   │   ├── AdminMenuAction.php
│   │   └── ...
│   └── Filter/
├── PostType/
│   └── Action/
│       ├── SavePostAction.php
│       └── ...
└── ...
```

## 命名規則

- アクションは `{HookName}Action`（`SavePostAction`、`AdminMenuAction` など）、フィルターは `{HookName}Filter`（`PostsWhereFilter`、`BodyClassFilter` など）とします。
- `{HookName}` は、原則としてフック名をパスカルケースに変換したものです（`save_post` → `SavePost`、`admin_menu` → `AdminMenu`）。

## アトリビュートを作成する

`Action` または `Filter` を継承し、コンストラクターで親クラスにフック名と優先度を渡します。登録などの設定は不要です。

```php
<?php

declare(strict_types=1);

namespace WPPack\Component\Hook\Attribute\Query\Filter;

use WPPack\Component\Hook\Attribute\Filter;

#[\Attribute(\Attribute::TARGET_METHOD | \Attribute::IS_REPEATABLE)]
final class PostsWhereFilter extends Filter
{
    public function __construct(int $priority = 10)
    {
        parent::__construct('posts_where', $priority);
    }
}
```

### 動的なフック名

`save_post_{$post_type}` のようにフック名の一部が変化する場合は、その部分をコンストラクターの引数で受け取ります。

```php
<?php

declare(strict_types=1);

namespace WPPack\Component\Hook\Attribute\PostType\Action;

use WPPack\Component\Hook\Attribute\Action;

#[\Attribute(\Attribute::TARGET_METHOD | \Attribute::IS_REPEATABLE)]
final class SavePostAction extends Action
{
    public function __construct(
        public readonly ?string $postType = null,
        int $priority = 10,
    ) {
        parent::__construct(
            $this->postType !== null ? "save_post_{$this->postType}" : 'save_post',
            $priority,
        );
    }
}
```

### ほかのプラグインのフック

自身のプラグインで、ほかのプラグインのフックに対応するアトリビュートを作成することもできます。

```php
use WPPack\Component\Hook\Attribute\Action;

#[\Attribute(\Attribute::TARGET_METHOD | \Attribute::IS_REPEATABLE)]
final class WooCommerceAction extends Action
{
    public function __construct(
        public readonly string $action,
        int $priority = 10,
    ) {
        parent::__construct("woocommerce_{$action}", $priority);
    }
}

final class ProductFieldSubscriber
{
    #[WooCommerceAction('product_options_general_product_data')]
    public function addField(): void
    {
        woocommerce_wp_text_input([
            'id' => 'custom_field',
            'label' => 'Custom Field',
        ]);
    }
}
```
