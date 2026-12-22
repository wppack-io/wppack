# Theme component

English | [日本語](../../ja/components/theme/README.md)

**Package:** `wppack/theme`
**Namespace:** `WPPack\Component\Hook\Attribute\Theme\` (the attributes are in the Hook component)
**Category:** Presentation

This component provides theme-related WordPress hooks as Named Hook attributes.

> [!NOTE]
> Theme bootstrapping and setup such as `add_theme_support()` / `register_nav_menus()` / `register_sidebar()` are handled by `ThemeInterface` in the [Kernel component](../kernel/README.md).

> [!NOTE]
> For the `after_setup_theme` hook, use `AfterSetupThemeAction` from the Hook component. The Theme attributes focus on asset management, template output, and the Customizer.

> [!NOTE]
> The `wppack/theme` package itself contains no PHP classes. The attribute classes come from `wppack/hook`, which `wppack/theme` does not install automatically, so specify both packages.

## Installation

```bash
composer require wppack/theme wppack/hook
```

## Basic concepts

Set up a theme (`add_theme_support()`, `register_nav_menus()`, `register_sidebar()`, and so on) by implementing `ThemeInterface` from the Kernel component. The Theme component provides theme-related WordPress hooks as Named Hook attributes.

```php
// Extend AbstractTheme to set up the theme (→ see the Kernel component)
use WPPack\Component\Kernel\Kernel;
use WPPack\Component\Kernel\AbstractTheme;
use WPPack\Component\DependencyInjection\Container;
use WPPack\Component\DependencyInjection\ContainerBuilder;
use WPPack\Component\DependencyInjection\ServiceDiscovery;
use WPPack\Component\Hook\DependencyInjection\HookServiceProvider;
use WPPack\Component\Hook\DependencyInjection\RegisterHookSubscribersPass;

class MyTheme extends AbstractTheme
{
    public function __construct(string $themeFile)
    {
        parent::__construct($themeFile);
    }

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

// In functions.php:
Kernel::registerTheme(new MyTheme(__FILE__));
```

Use the Named Hook attributes of the Theme component to handle theme-related hooks declaratively:

```php
use WPPack\Component\Hook\Attribute\AsHookSubscriber;
use WPPack\Component\Hook\Attribute\Theme\Action\WpEnqueueScriptsAction;
use WPPack\Component\Hook\Attribute\Theme\Filter\BodyClassFilter;

#[AsHookSubscriber]
class ThemeAssets
{
    #[WpEnqueueScriptsAction]
    public function enqueueFrontendAssets(): void
    {
        $theme_version = wp_get_theme()->get('Version');
        wp_enqueue_style('my-theme-style', get_stylesheet_uri(), [], $theme_version);
    }

    #[BodyClassFilter]
    public function addCustomBodyClasses(array $classes): array
    {
        $classes[] = 'scheme-' . get_theme_mod('color_scheme', 'light');
        return $classes;
    }
}
```

## Hook attributes

→ See [Hook component — Theme](../hook/theme.md) for details.

## When to use this component

**Good fit:**
- Handling hooks for asset management (`wp_enqueue_scripts`), template output (`wp_head`, `wp_footer`), the Customizer, and so on declaratively
- Handling filters such as `body_class` and `script_loader_tag` in a type-safe way

**Consider an alternative:**
- Basic theme setup (`add_theme_support()`, `register_nav_menus()`, and so on) → use `ThemeInterface::boot()` ([Kernel component](../kernel/README.md))

## Dependencies

### Required
- **Hook component** - the attribute classes (`wppack/hook`, installed separately)

### Recommended
- **DependencyInjection component** - service container
- **Kernel component** - theme bootstrapping
