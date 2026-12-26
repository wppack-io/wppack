# NavigationMenu

English | [日本語](../../ja/components/navigation-menu/README.md)

Registers and manages navigation menu locations in one place. It wraps `register_nav_menus()` and `unregister_nav_menu()` of WordPress. To output a menu, use `wp_nav_menu()` of WordPress as usual.

## Where to start

| Goal | Page |
|---|---|
| Define menu locations in a class and register them | [Registering your first menu locations](#registering-your-first-menu-locations) on this page |
| Register locations without defining a class | [Registering directly](#registering-directly) on this page |
| Look up the methods | [MenuRegistry methods](#menuregistry-methods) on this page |
| Change the HTML or the items of a menu | [NavigationMenu named hook attributes](../hook/navigation-menu.md) |

## Installation

```bash
composer require wppack/navigation-menu
```

## Registering your first menu locations

### 1. Define the menu locations

Implement `MenuLocationProviderInterface` and return the identifiers and descriptions of the locations.

```php
use WPPack\Component\NavigationMenu\MenuLocationProviderInterface;

final class ThemeMenuProvider implements MenuLocationProviderInterface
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

### 2. Register them

Add the provider with `addProvider()`, and call `register()` on the `after_setup_theme` hook. The DI container does not collect providers automatically.

```php
// functions.php
use WPPack\Component\NavigationMenu\MenuRegistry;

$registry = new MenuRegistry();
$registry->addProvider(new ThemeMenuProvider());

add_action('after_setup_theme', $registry->register(...));
```

### 3. Output the menu in a template

```php
wp_nav_menu([
    'theme_location' => 'primary',
    'container' => 'nav',
    'container_class' => 'primary-navigation',
    'menu_class' => 'menu',
    'fallback_cb' => false,
    'depth' => 2,
]);
```

## Registering directly

You can also register locations with `registerLocations()`, without a provider.

```php
// functions.php
use WPPack\Component\NavigationMenu\MenuRegistry;

add_action('after_setup_theme', static function (): void {
    $registry = new MenuRegistry();
    $registry->registerLocations([
        'primary' => __('Primary Navigation', 'my-theme'),
        'footer' => __('Footer Menu', 'my-theme'),
        'mobile' => __('Mobile Navigation', 'my-theme'),
    ]);
});
```

## MenuRegistry methods

| Method | Returns | Description |
|---|---|---|
| `addProvider(MenuLocationProviderInterface $provider)` | `void` | Add a provider |
| `register()` | `void` | Register the menu locations of all providers |
| `registerLocation(string $location, string $description)` | `void` | Register one menu location |
| `registerLocations(array $locations)` | `void` | Register several menu locations |
| `unregisterLocation(string $location)` | `void` | Unregister a menu location |
| `hasLocation(string $location)` | `bool` | Whether the menu location is registered |
| `all()` | `array<string, string>` | Get an array with identifiers as keys and descriptions as values |

`hasLocation()` and `all()` cover only the menu locations registered with this `MenuRegistry`. The locations of providers are included after `register()` has been called.
