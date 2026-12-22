# NavigationMenu named hook attributes

English | [日本語](../../ja/components/hook/navigation-menu.md)

> Recommended location for subscribers that use named hooks: `src/NavigationMenu/Subscriber/`

## Menu registration hooks

To register menu locations, use the `#[AfterSetupThemeAction]` attribute of the Hook component.

```php
use WPPack\Component\Hook\Attribute\Action\AfterSetupThemeAction;
use WPPack\Component\NavigationMenu\MenuRegistry;

class MenuManager
{
    public function __construct(
        private readonly MenuRegistry $menus,
    ) {}

    #[AfterSetupThemeAction]
    public function registerMenuLocations(): void
    {
        $this->menus->registerLocation('primary', __('Primary Navigation', 'wppack'));
        $this->menus->registerLocation('footer', __('Footer Menu', 'wppack'));
        $this->menus->registerLocation('mobile', __('Mobile Navigation', 'wppack'));
    }
}
```

## Menu display hooks

### #[WpNavMenuArgsFilter]

**WordPress hook:** `wp_nav_menu_args`
**When to use:** to change the navigation menu arguments before display.

```php
use WPPack\Component\Hook\Attribute\NavigationMenu\Filter\WpNavMenuArgsFilter;

class MenuArgumentsCustomizer
{
    #[WpNavMenuArgsFilter]
    public function customizeMenuArgs(array $args): array
    {
        if (!empty($args['theme_location'])) {
            $location = $args['theme_location'];
            $args['menu_class'] = "wppack-menu wppack-menu--{$location}";
            $args['container_class'] = "wppack-menu-container--{$location}";
        }

        if ($args['theme_location'] === 'primary') {
            $args['depth'] = 3;
        }

        return $args;
    }
}
```

### #[WpNavMenuItemsFilter]

**WordPress hook:** `wp_nav_menu_items`
**When to use:** to change the menu HTML output.

```php
use WPPack\Component\Hook\Attribute\NavigationMenu\Filter\WpNavMenuItemsFilter;

class MenuItemsEnhancer
{
    #[WpNavMenuItemsFilter]
    public function enhanceMenuItems(string $items, \stdClass $args): string
    {
        if ($args->theme_location === 'primary') {
            $items .= '<li class="menu-item menu-item-search">' . get_search_form(false) . '</li>';
        }

        if ($args->theme_location === 'account') {
            if (is_user_logged_in()) {
                $items .= sprintf(
                    '<li class="menu-item"><a href="%s">%s</a></li>',
                    wp_logout_url(home_url()),
                    __('Logout', 'wppack')
                );
            } else {
                $items .= sprintf(
                    '<li class="menu-item"><a href="%s">%s</a></li>',
                    wp_login_url(get_permalink()),
                    __('Login', 'wppack')
                );
            }
        }

        return $items;
    }
}
```

### #[WpNavMenuObjectsFilter]

**WordPress hook:** `wp_nav_menu_objects`
**When to use:** to change the menu item objects before rendering.

```php
use WPPack\Component\Hook\Attribute\NavigationMenu\Filter\WpNavMenuObjectsFilter;

class MenuObjectProcessor
{
    #[WpNavMenuObjectsFilter]
    public function processMenuObjects(array $sorted_menu_items, \stdClass $args): array
    {
        foreach ($sorted_menu_items as &$item) {
            // Mark external links
            if ($this->isExternalLink($item->url)) {
                $item->classes[] = 'external-link';
                $item->target = '_blank';
                $item->xfn = 'noopener noreferrer';
            }

            // Add icon support
            if ($icon = get_post_meta($item->ID, '_menu_item_icon', true)) {
                $item->classes[] = 'has-icon';
                $item->title = sprintf('<i class="icon-%s"></i> %s', esc_attr($icon), $item->title);
            }
        }

        return $sorted_menu_items;
    }

    private function isExternalLink(string $url): bool
    {
        return !empty($url) && !str_contains($url, home_url());
    }
}
```

## Menu item hooks

### #[WpNavMenuItemCustomFieldsAction]

**WordPress hook:** `wp_nav_menu_item_custom_fields`
**When to use:** to add custom fields to menu items in the admin. `$item_id` is passed as a numeric string.

```php
use WPPack\Component\Hook\Attribute\NavigationMenu\Action\WpNavMenuItemCustomFieldsAction;

class MenuItemFields
{
    #[WpNavMenuItemCustomFieldsAction]
    public function addIconField(string $item_id, \WP_Post $item, int $depth, \stdClass $args): void
    {
        $icon = get_post_meta($item_id, '_menu_item_icon', true);
        ?>
        <p class="field-icon description description-wide">
            <label for="edit-menu-item-icon-<?php echo $item_id; ?>">
                <?php _e('Icon', 'wppack'); ?><br />
                <input type="text"
                       name="menu-item-icon[<?php echo $item_id; ?>]"
                       id="edit-menu-item-icon-<?php echo $item_id; ?>"
                       class="widefat"
                       value="<?php echo esc_attr($icon); ?>">
            </label>
        </p>
        <?php
    }
}
```

### #[WpUpdateNavMenuItemAction]

**WordPress hook:** `wp_update_nav_menu_item`
**When to use:** to save custom menu item data.

```php
use WPPack\Component\Hook\Attribute\NavigationMenu\Action\WpUpdateNavMenuItemAction;

class MenuItemSaver
{
    #[WpUpdateNavMenuItemAction]
    public function saveCustomFields(int $menu_id, int $menu_item_db_id, array $args): void
    {
        if (isset($_POST['menu-item-icon'][$menu_item_db_id])) {
            $icon = sanitize_text_field($_POST['menu-item-icon'][$menu_item_db_id]);
            update_post_meta($menu_item_db_id, '_menu_item_icon', $icon);
        }
    }
}
```

## CSS class hooks

### #[NavMenuCssClassFilter]

**WordPress hook:** `nav_menu_css_class`
**When to use:** to change the CSS classes of a menu item.

```php
use WPPack\Component\Hook\Attribute\NavigationMenu\Filter\NavMenuCssClassFilter;

class MenuClassCustomizer
{
    #[NavMenuCssClassFilter]
    public function customizeItemClasses(array $classes, \WP_Post $item, \stdClass $args, int $depth): array
    {
        $classes[] = 'menu-item-depth-' . $depth;

        if ($item->type === 'post_type') {
            $classes[] = 'menu-item-' . $item->object;
        }

        return array_unique(array_filter($classes));
    }
}
```

## Quick reference

```php
// Menu registration
// To register menu locations, use #[AfterSetupThemeAction] of the Hook component

// Menu display
#[WpNavMenuArgsFilter(priority?: int = 10)]          // Change menu arguments
#[WpNavMenuItemsFilter(priority?: int = 10)]         // Change menu HTML
#[WpNavMenuObjectsFilter(priority?: int = 10)]       // Process menu objects
#[PreWpNavMenuFilter(priority?: int = 10)]           // Override menu output

// Menu items
#[WpNavMenuItemCustomFieldsAction(priority?: int = 10)] // Add custom fields
#[WpUpdateNavMenuItemAction(priority?: int = 10)]    // Save menu item data
#[WpSetupNavMenuItemFilter(priority?: int = 10)]     // Set up a menu item

// CSS classes
#[NavMenuCssClassFilter(priority?: int = 10)]        // Menu item classes
#[NavMenuItemIdFilter(priority?: int = 10)]          // Menu item ID
#[NavMenuLinkAttributesFilter(priority?: int = 10)]  // Link attributes

// Menu management
#[WpCreateNavMenuAction(priority?: int = 10)]        // When a menu is created
#[WpUpdateNavMenuAction(priority?: int = 10)]        // When a menu is updated
#[WpDeleteNavMenuAction(priority?: int = 10)]        // When a menu is deleted
```
