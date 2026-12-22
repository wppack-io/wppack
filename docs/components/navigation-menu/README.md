# NavigationMenu component

English | [日本語](../../ja/components/navigation-menu/README.md)

**Package:** `wppack/navigation-menu`
**Namespace:** `WPPack\Component\NavigationMenu\`
**Category:** Content

A component that wraps the WordPress menu functions `register_nav_menus()` / `unregister_nav_menu()` in modern PHP and registers and manages menu locations in one place. To use the WordPress hooks related to menus, use the Named Hook attributes of the Hook component.

## Installation

```bash
composer require wppack/navigation-menu
```

To use the Named Hook attributes, you also need `wppack/hook`.

## Basic concepts

### Before (traditional WordPress)

```php
// Traditional WordPress - procedural and scattered
add_action('after_setup_theme', function() {
    register_nav_menus([
        'primary' => __('Primary Menu', 'my-theme'),
        'footer' => __('Footer Menu', 'my-theme'),
    ]);
});

// Modify menu output
add_filter('wp_nav_menu_items', function($items, $args) {
    if ($args->theme_location === 'primary') {
        $items .= '<li class="menu-search">' . get_search_form(false) . '</li>';
    }
    return $items;
}, 10, 2);

// In template
wp_nav_menu([
    'theme_location' => 'primary',
    'container' => 'nav',
    'container_class' => 'primary-navigation',
    'menu_class' => 'menu',
    'fallback_cb' => false,
    'depth' => 2,
]);
```

### After (WPPack)

```php
use WPPack\Component\Hook\Attribute\Action\AfterSetupThemeAction;
use WPPack\Component\Hook\Attribute\AsHookSubscriber;
use WPPack\Component\Hook\Attribute\NavigationMenu\Filter\WpNavMenuItemsFilter;
use WPPack\Component\NavigationMenu\MenuRegistry;

#[AsHookSubscriber]
class NavigationManager
{
    public function __construct(
        private readonly MenuRegistry $menus,
    ) {}

    #[AfterSetupThemeAction]
    public function registerMenus(): void
    {
        $this->menus->registerLocations([
            'primary' => __('Primary Menu', 'wppack'),
            'footer' => __('Footer Menu', 'wppack'),
        ]);
    }

    #[WpNavMenuItemsFilter]
    public function addSearchForm(string $items, \stdClass $args): string
    {
        if ($args->theme_location === 'primary') {
            $items .= '<li class="menu-item menu-item-search">' . get_search_form(false) . '</li>';
        }
        return $items;
    }
}
```

To output a menu in a template, use `wp_nav_menu()` of WordPress as usual.

## Main classes

| Class | Description |
|--------|------|
| `MenuLocationProviderInterface` | Interface that provides menu locations |
| `MenuRegistry` | Registers and manages menu locations |

## MenuLocationProviderInterface

An interface for keeping the definitions of menu locations in a class. Pass the implementing class to `MenuRegistry::addProvider()`. The DI container does not collect it automatically.

```php
use WPPack\Component\NavigationMenu\MenuLocationProviderInterface;

class ThemeMenuProvider implements MenuLocationProviderInterface
{
    public function getMenuLocations(): array
    {
        return [
            'primary' => __('Primary Menu', 'my-theme'),
            'footer' => __('Footer Menu', 'my-theme'),
            'mobile' => __('Mobile Navigation', 'my-theme'),
        ];
    }
}
```

## MenuRegistry

A registry that registers and manages menu locations.

### Bulk registration with providers

Add providers with `addProvider()`, and register them all with `register()`. Call `register()` on the `after_setup_theme` hook.

```php
use WPPack\Component\NavigationMenu\MenuRegistry;

$registry = new MenuRegistry();
$registry->addProvider(new ThemeMenuProvider());

add_action('after_setup_theme', $registry->register(...)); // Calls register_nav_menus()
```

### Direct registration

```php
use WPPack\Component\Hook\Attribute\Action\AfterSetupThemeAction;
use WPPack\Component\Hook\Attribute\AsHookSubscriber;
use WPPack\Component\NavigationMenu\MenuRegistry;

#[AsHookSubscriber]
class MenuManager
{
    public function __construct(
        private readonly MenuRegistry $menus,
    ) {}

    #[AfterSetupThemeAction]
    public function registerMenuLocations(): void
    {
        $this->menus->registerLocations([
            'primary' => __('Primary Navigation', 'wppack'),
            'footer' => __('Footer Menu', 'wppack'),
            'mobile' => __('Mobile Navigation', 'wppack'),
        ]);
    }
}
```

### API reference

```php
$registry->addProvider(MenuLocationProviderInterface $provider): void
$registry->register(): void                          // Registers all locations of the providers
$registry->registerLocation(string $location, string $description): void
$registry->registerLocations(array $locations): void
$registry->unregisterLocation(string $location): void
$registry->hasLocation(string $location): bool
$registry->all(): array           // ['location' => 'description']
```

`hasLocation()` and `all()` cover only the locations registered with this `MenuRegistry`. The locations of the providers are included after `register()` is called.

## Hook attributes

→ See [Hook component — NavigationMenu](../hook/navigation-menu.md) for details.

## Dependencies

### Required
- None (works with the WordPress menu API only)

### Recommended
- **Hook component** - for the Named Hook attributes
- **Theme component** - theme integration
