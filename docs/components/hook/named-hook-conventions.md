# Named hook conventions

English | [日本語](../../ja/components/hook/named-hook-conventions.md)

The conventions for the location, the naming and the creation of named hook attributes. For the list of attributes, see [Hook](README.md#attributes-by-area).

## Location

All named hook attributes of WPPack are in the Hook component. Installing `wppack/hook` is enough to use all of them.

| Kind | Namespace |
|---|---|
| Lifecycle | `WPPack\Component\Hook\Attribute\Action\{HookName}Action` |
| Actions by area | `WPPack\Component\Hook\Attribute\{Name}\Action\{HookName}Action` |
| Filters by area | `WPPack\Component\Hook\Attribute\{Name}\Filter\{HookName}Filter` |

`{Name}` is the name of a component, such as `PostType` or `Admin`.

```
src/Component/Hook/src/Attribute/
├── Action.php              # Generic base class
├── Filter.php              # Generic base class
├── Action/                 # Lifecycle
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

## Naming rules

- Actions are named `{HookName}Action` (for example `SavePostAction`, `AdminMenuAction`), and filters `{HookName}Filter` (for example `PostsWhereFilter`, `BodyClassFilter`).
- `{HookName}` is, as a rule, the hook name in PascalCase (`save_post` → `SavePost`, `admin_menu` → `AdminMenu`).

## Create an attribute

Extend `Action` or `Filter`, and pass the hook name and the priority to the parent class in the constructor. No registration or other configuration is needed.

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

### Dynamic hook names

If a part of the hook name varies, as in `save_post_{$post_type}`, take that part as a constructor argument.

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

### Hooks of other plugins

In your own plugin, you can also create attributes for the hooks of other plugins.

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
