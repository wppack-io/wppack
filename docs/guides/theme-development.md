# Theme Development

English | [日本語](../ja/guides/theme-development.md)

How to build a WordPress theme with WPPack. This page covers the parts that classic themes and block themes have in common.

## Where to start

| Goal | Page |
|---|---|
| Choose between a classic theme and a block theme | [Choosing a theme type](#choosing-a-theme-type) on this page |
| Register the theme with the Kernel | [Register the theme](#register-the-theme) on this page |
| Run code when the theme is switched | [Handling a theme switch](#handling-a-theme-switch) on this page |
| Use PHP templates, the Customizer and widget areas | [Classic themes](theme-development/classic-themes.md) |
| Use `theme.json`, HTML templates and block patterns | [Block themes](theme-development/block-themes.md) |

## Choosing a theme type

| Item | Classic theme | Block theme |
|---|---|---|
| Templates | PHP, such as `single.php` | HTML, such as `templates/single.html` |
| Template parts | `get_header()` / `get_footer()` | `parts/header.html` / `parts/footer.html` |
| Style settings | Customizer and CSS | `theme.json` and the Site Editor |
| Color palette | `add_theme_support('editor-color-palette', ...)` | `settings.color.palette` in `theme.json` |
| Layout | PHP and CSS | `settings.layout` in `theme.json` |
| Widgets | `register_sidebar()` and the Widgets screen | Blocks and template parts |
| Menus | `register_nav_menus()` and the Menus screen | Navigation block |
| Suited to | Fine control of templates in PHP, the Customizer and widgets, migration from an existing classic theme | Editing in the Site Editor, design settings kept in `theme.json`, layouts provided as block patterns |

The theme class, service registration and hook registration are the same for both types.

## Register the theme

```bash
composer require wppack/kernel wppack/hook
```

### 1. Register in functions.php

```php
<?php

declare(strict_types=1);

require_once __DIR__ . '/vendor/autoload.php';

use MyTheme\MyTheme;
use WPPack\Component\Kernel\Kernel;

Kernel::registerTheme(new MyTheme(__FILE__));
```

The Kernel boots the theme on the `init` hook with priority 0. Plugins are always registered and booted before the theme, so the theme can override and extend the services that they register.

### 2. Define the theme class

`src/MyTheme.php`:

```php
<?php

declare(strict_types=1);

namespace MyTheme;

use WPPack\Component\DependencyInjection\Container;
use WPPack\Component\DependencyInjection\ContainerBuilder;
use WPPack\Component\Hook\DependencyInjection\HookServiceProvider;
use WPPack\Component\Hook\DependencyInjection\RegisterHookSubscribersPass;
use WPPack\Component\Hook\HookDiscovery;
use WPPack\Component\Kernel\AbstractTheme;

final class MyTheme extends AbstractTheme
{
    public function register(ContainerBuilder $builder): void
    {
        $builder->addServiceProvider(new HookServiceProvider());
        $builder->loadConfig(__DIR__ . '/../config/services.php');
    }

    public function getCompilerPasses(): array
    {
        return [new RegisterHookSubscribersPass()];
    }

    public function boot(Container $container): void
    {
        // Registers the hooks of the classes with #[AsHookSubscriber]
        $container->get(HookDiscovery::class);

        // Set up the theme here, for example with add_theme_support()
    }
}
```

`register()`, `getCompilerPasses()` and `boot()` have the same roles as in a [plugin](plugin-development.md#3-define-the-plugin-class). The setup in `boot()` differs between [classic themes](theme-development/classic-themes.md#set-up-the-theme-features) and [block themes](theme-development/block-themes.md#set-up-the-theme-features).

### 3. Register the services

`config/services.php`:

```php
<?php

declare(strict_types=1);

use WPPack\Component\DependencyInjection\Configurator\ContainerConfigurator;

return static function (ContainerConfigurator $services): void {
    $services->defaults()
        ->autowire()
        ->public();

    // The container cannot resolve the constructor argument of the theme class
    $services->load('MyTheme\\', __DIR__ . '/../src/')
        ->exclude('MyTheme.php');
};
```

See [Sources of configuration values](plugin-development.md#sources-of-configuration-values) for reading configuration values.

## Handling hooks

The examples in this guide use the [theme attributes](../components/hook/theme.md) of the [Hook](../components/hook/README.md) component.

For new themes, handling hooks with EventDispatcher is recommended, as in `#[AsEventListener(event: 'wp_enqueue_scripts')]`. In that case, add `EventDispatcherServiceProvider` and `RegisterEventListenersPass` as in a plugin, and get the `EventDispatcher` in `boot()`. See [Registering events and hooks](plugin-development.md#registering-events-and-hooks) for details.

`boot()` runs on `init`. The `after_setup_theme` hook (`#[AfterSetupThemeAction]`) fires earlier, so a subscriber cannot handle it.

## Handling a theme switch

A theme class has no counterpart to `onActivate()` and `onDeactivate()` of a plugin. Use the `after_switch_theme` and `switch_theme` hooks to run code when the theme is switched.

```php
use WPPack\Component\Hook\Attribute\Action;
use WPPack\Component\Hook\Attribute\AsHookSubscriber;

#[AsHookSubscriber]
final class ThemeSwitch
{
    #[Action('after_switch_theme')]
    public function onActivate(): void
    {
        // Runs after switching to this theme
    }

    #[Action('switch_theme')]
    public function onDeactivate(): void
    {
        // Runs when switching to another theme
    }
}
```
