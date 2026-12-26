# Theme

English | [日本語](../../ja/components/theme/README.md)

The package for theme development. It contains no PHP classes. A theme is set up with [Kernel](../kernel/README.md), and its hooks use the attributes of [Hook](../hook/README.md).

## Where to start

| Goal | Page |
|---|---|
| Register theme features and menus | [Set up the theme](#set-up-the-theme) on this page |
| Load style sheets and add CSS classes | [Use the theme hooks](#use-the-theme-hooks) on this page |
| Look up the attributes | [Theme named hook attributes](../hook/theme.md) |
| Look up the features of the theme class | [Implementing plugins and themes](../kernel/plugins-and-themes.md) |

## Installation

The attributes are in `wppack/hook` and the base class for themes is in `wppack/kernel`. `wppack/theme` does not install them automatically, so add them as well.

```bash
composer require wppack/theme wppack/hook wppack/kernel
```

## Set up the theme

Extend `AbstractTheme` and call `add_theme_support()` and `register_nav_menus()` in `boot()`.

```php
// MyTheme.php
use WPPack\Component\DependencyInjection\Container;
use WPPack\Component\DependencyInjection\ContainerBuilder;
use WPPack\Component\DependencyInjection\ServiceDiscovery;
use WPPack\Component\Hook\DependencyInjection\HookServiceProvider;
use WPPack\Component\Hook\DependencyInjection\RegisterHookSubscribersPass;
use WPPack\Component\Hook\HookDiscovery;
use WPPack\Component\Kernel\AbstractTheme;

final class MyTheme extends AbstractTheme
{
    public function register(ContainerBuilder $builder): void
    {
        $builder->addServiceProvider(new HookServiceProvider());

        $discovery = new ServiceDiscovery($builder);
        $discovery->discover(__DIR__ . '/src', 'MyTheme\\');
    }

    public function getCompilerPasses(): array
    {
        return [new RegisterHookSubscribersPass()];
    }

    public function boot(Container $container): void
    {
        // Creating HookDiscovery adds the hooks to WordPress
        $container->get(HookDiscovery::class);

        add_theme_support('post-thumbnails');
        add_theme_support('title-tag');
        add_theme_support('html5', [
            'search-form', 'comment-form', 'comment-list', 'gallery', 'caption',
        ]);

        register_nav_menus([
            'primary' => 'Primary Navigation',
            'footer' => 'Footer Navigation',
        ]);
    }
}
```

```php
// functions.php
use WPPack\Component\Kernel\Kernel;

Kernel::registerTheme(new MyTheme(__FILE__));
```

## Use the theme hooks

Add `#[AsHookSubscriber]` to a class in `src/`, and the attribute of the hook to its method.

```php
namespace MyTheme;

use WPPack\Component\Hook\Attribute\AsHookSubscriber;
use WPPack\Component\Hook\Attribute\Theme\Action\WpEnqueueScriptsAction;
use WPPack\Component\Hook\Attribute\Theme\Filter\BodyClassFilter;

#[AsHookSubscriber]
final class ThemeAssets
{
    #[WpEnqueueScriptsAction]
    public function enqueueFrontendAssets(): void
    {
        $version = wp_get_theme()->get('Version');
        wp_enqueue_style('my-theme-style', get_stylesheet_uri(), [], $version);
    }

    #[BodyClassFilter]
    public function addCustomBodyClasses(array $classes): array
    {
        $classes[] = 'scheme-' . get_theme_mod('color_scheme', 'light');

        return $classes;
    }
}
```
