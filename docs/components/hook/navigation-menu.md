# NavigationMenu named hook attributes

English | [日本語](../../ja/components/hook/navigation-menu.md)

Attributes for the hooks of navigation menus (display, menu items and menu management). The namespaces are `WPPack\Component\Hook\Attribute\NavigationMenu\Action` and `WPPack\Component\Hook\Attribute\NavigationMenu\Filter`. For usage, see [Hook](README.md).

## Actions

| Attribute | WordPress hook | Description |
|---|---|---|
| `#[WpNavMenuItemCustomFieldsAction]` | `wp_nav_menu_item_custom_fields` | Add custom fields to menu items in the admin |
| `#[WpUpdateNavMenuItemAction]` | `wp_update_nav_menu_item` | Save custom data of a menu item |
| `#[WpCreateNavMenuAction]` | `wp_create_nav_menu` | Run after a menu is created |
| `#[WpUpdateNavMenuAction]` | `wp_update_nav_menu` | Run after a menu is updated |
| `#[WpDeleteNavMenuAction]` | `wp_delete_nav_menu` | Run after a menu is deleted |

## Filters

| Attribute | WordPress hook | Description |
|---|---|---|
| `#[WpNavMenuArgsFilter]` | `wp_nav_menu_args` | Change the arguments of `wp_nav_menu()` |
| `#[WpNavMenuItemsFilter]` | `wp_nav_menu_items` | Change the HTML of the menu items |
| `#[WpNavMenuObjectsFilter]` | `wp_nav_menu_objects` | Change the menu item objects before rendering |
| `#[PreWpNavMenuFilter]` | `pre_wp_nav_menu` | Replace the menu output |
| `#[WpSetupNavMenuItemFilter]` | `wp_setup_nav_menu_item` | Change a menu item object when it is set up |
| `#[NavMenuCssClassFilter]` | `nav_menu_css_class` | Change the CSS classes of a menu item |
| `#[NavMenuItemIdFilter]` | `nav_menu_item_id` | Change the `id` attribute of a menu item |
| `#[NavMenuLinkAttributesFilter]` | `nav_menu_link_attributes` | Change the link attributes of a menu item |

## Notes

To register menu locations, use `#[InitAction]`, one of the [lifecycle attributes](README.md#lifecycle). Subscribers registered by the DI container are added after the `after_setup_theme` hook. `wp_nav_menu_item_custom_fields` passes the ID of the menu item as a numeric string.

## Example

```php
use WPPack\Component\Hook\Attribute\NavigationMenu\Filter\NavMenuCssClassFilter;
use WPPack\Component\Hook\Attribute\NavigationMenu\Filter\WpNavMenuArgsFilter;
use WPPack\Component\Hook\Attribute\NavigationMenu\Filter\WpNavMenuItemsFilter;

final class MenuSubscriber
{
    #[WpNavMenuArgsFilter]
    public function customizeArgs(array $args): array
    {
        if ($args['theme_location'] === 'primary') {
            $args['menu_class'] = 'my-menu my-menu--primary';
            $args['depth'] = 3;
        }

        return $args;
    }

    #[WpNavMenuItemsFilter]
    public function addSearchForm(string $items, \stdClass $args): string
    {
        if ($args->theme_location === 'primary') {
            $items .= '<li class="menu-item menu-item-search">' . get_search_form(['echo' => false]) . '</li>';
        }

        return $items;
    }

    #[NavMenuCssClassFilter]
    public function addDepthClass(array $classes, \WP_Post $item, \stdClass $args, int $depth): array
    {
        $classes[] = 'menu-item-depth-' . $depth;

        return $classes;
    }
}
```

More examples: [Icons for menu items](examples.md#icons-for-menu-items)
