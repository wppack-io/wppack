# Theme Development Guide

English | [日本語](../ja/guides/theme-development.md)

This is a practical guide to building a WordPress theme from scratch with WPPack. It covers both classic themes and FSE (block) themes, built with a combination of Kernel, DependencyInjection and Hook.

## Components Used

| Component | Role |
|--------------|------|
| [Kernel](../ja/components/kernel/README.md) (Japanese) | Application bootstrap and lifecycle management |
| [DependencyInjection](../ja/components/dependency-injection/README.md) (Japanese) | Service container, auto-discovery |
| [EventDispatcher](../ja/components/event-dispatcher/README.md) (Japanese) | PSR-14 event system (**recommended for new code**) |
| [Hook](../ja/components/hook/README.md) (Japanese) | Attribute-based action/filter registration |
| [Theme Named Hooks](../ja/components/hook/theme.md) (Japanese) | Named Hook attributes for themes (in the Hook component) |

> [!NOTE]
> Prefer **EventDispatcher** for new code. For details, see [Registering Events and Hooks in the plugin development guide](plugin-development.md#registering-events-and-hooks).

## Common Part

This section covers the foundation shared by classic and FSE themes.

### Bootstrapping in functions.php

`functions.php` loads the Composer autoloader and registers the theme with the Kernel.

```php
<?php

declare(strict_types=1);

require_once __DIR__ . '/vendor/autoload.php';

use MyTheme\MyTheme;
use WPPack\Component\Kernel\Kernel;

Kernel::registerTheme(new MyTheme(__FILE__));
```

Like `Kernel::registerPlugin()`, the first call to `Kernel::registerTheme()` creates the Kernel instance and schedules `boot()` on the `init` hook (priority 0).

> [!NOTE]
> Plugins are always registered and booted before themes. A theme can override or extend the services registered by plugins.

### Implementing ThemeInterface

`ThemeInterface` extends `ServiceProviderInterface` and defines the lifecycle of a theme. The main difference from a plugin is that it has no `onActivate()` / `onDeactivate()`.

```php
<?php

declare(strict_types=1);

namespace MyTheme;

use MyTheme\Hook\AssetLoader;
use WPPack\Component\DependencyInjection\Container;
use WPPack\Component\DependencyInjection\ContainerBuilder;
use WPPack\Component\Hook\HookDiscovery;
use WPPack\Component\Hook\HookRegistry;
use WPPack\Component\Kernel\AbstractTheme;

final class MyTheme extends AbstractTheme
{
    /** List every hook subscriber the theme uses */
    private const HOOK_SUBSCRIBERS = [
        AssetLoader::class,
    ];

    public function __construct(string $themeFile)
    {
        parent::__construct($themeFile);
    }

    public function register(ContainerBuilder $builder): void
    {
        $builder->loadConfig(__DIR__ . '/../config/services.php');
    }

    public function boot(Container $container): void
    {
        $this->registerHooks($container);

        // Declare theme support
        add_theme_support('post-thumbnails');
        add_theme_support('title-tag');
        add_theme_support('html5', [
            'search-form', 'comment-form', 'comment-list', 'gallery', 'caption',
        ]);
        add_theme_support('custom-logo');
        add_theme_support('automatic-feed-links');

        // Register the navigation menus
        register_nav_menus([
            'primary' => 'Primary Navigation',
            'footer' => 'Footer Navigation',
        ]);

        // Set the content width
        if (!isset($GLOBALS['content_width'])) {
            $GLOBALS['content_width'] = 1200;
        }
    }

    private function registerHooks(Container $container): void
    {
        $registry = new HookRegistry();
        $discovery = new HookDiscovery($registry);

        foreach (self::HOOK_SUBSCRIBERS as $subscriber) {
            $discovery->register($container->get($subscriber));
        }

        $registry->register();
    }
}
```

To use `#[AsEventListener]` listeners, do the same as in a plugin: add `EventDispatcherServiceProvider` in `register()`, return `RegisterEventListenersPass` from `getCompilerPasses()`, and call `$container->get(EventDispatcher::class)` in `boot()`.

### What Each Method Does

| Method | Phase | Description |
|---------|---------|------|
| `register()` | Registration | Registers services and parameters in the ContainerBuilder |
| `getCompilerPasses()` | Compilation | Returns compiler passes |
| `boot()` | Boot | Setup such as `add_theme_support()` and `register_nav_menus()` |

`boot()` is called after the container is compiled, so you can also get services from the container and use them.

### Differences from PluginInterface

| Item | PluginInterface | ThemeInterface |
|------|----------------|---------------|
| `register()` | Yes | Yes |
| `getCompilerPasses()` | Yes | Yes |
| `boot()` | Yes | Yes |
| `onActivate()` | Yes | **No** |
| `onDeactivate()` | Yes | **No** |

If you need to act when the theme is switched, use a hook such as `#[Action('after_switch_theme')]` or `#[Action('switch_theme')]`. `boot()` is called on `init`, so hooks on `after_setup_theme` (`#[AfterSetupThemeAction]`), which fires earlier, never run when registered through a subscriber.

### Registering Services, Events and Hooks, and Managing Configuration

Use `#[AsEventListener]` (recommended) or `#[AsHookSubscriber]`, `#[Env]`, `#[Option]` and `#[Constant]` in the same way as in a plugin. The directory scan registers services automatically, so they need no attribute of their own.

```php
<?php
// config/services.php

declare(strict_types=1);

use WPPack\Component\DependencyInjection\Configurator\ContainerConfigurator;

return static function (ContainerConfigurator $services): void {
    $services->defaults()
        ->autowire()
        ->public();

    // Exclude the theme class: its constructor argument cannot be resolved
    $services->load('MyTheme\\', __DIR__ . '/../src/')
        ->exclude('MyTheme.php');
};
```

→ Details: the sections on registering services, registering events and hooks, and managing configuration in the [plugin development guide](plugin-development.md)

---

## Classic Themes

A traditional theme that uses PHP template files and the WordPress template hierarchy.

### Directory Structure

```
my-classic-theme/
├── style.css              # Theme header (required)
├── functions.php          # Entry point
├── composer.json
├── config/
│   └── services.php       # Service configuration
├── src/
│   ├── MyTheme.php        # ThemeInterface implementation
│   ├── Service/
│   └── Hook/
│       ├── AssetLoader.php
│       ├── ThemeOutput.php
│       ├── ThemeCustomizer.php
│       └── WidgetAreas.php
├── index.php              # Fallback template (required)
├── single.php
├── page.php
├── archive.php
├── header.php
├── footer.php
├── sidebar.php
├── search.php
├── 404.php
└── assets/
    ├── css/
    └── js/
```

Theme header in `style.css`:

```css
/*
Theme Name: My Classic Theme
Description: A WPPack-powered classic theme.
Version: 1.0.0
Requires PHP: 8.2
Requires at least: 7.2
Text Domain: my-classic-theme
*/
```

### Theme Setup

Declare WordPress theme features in `boot()`.

```php
public function boot(Container $container): void
{
    $this->registerHooks($container);

    add_theme_support('post-thumbnails');
    add_theme_support('title-tag');
    add_theme_support('custom-logo', [
        'height' => 100,
        'width' => 400,
        'flex-height' => true,
        'flex-width' => true,
    ]);
    add_theme_support('html5', [
        'search-form', 'comment-form', 'comment-list', 'gallery', 'caption',
    ]);
    add_theme_support('automatic-feed-links');
    add_theme_support('custom-background', [
        'default-color' => 'ffffff',
    ]);

    register_nav_menus([
        'primary' => __('Primary Navigation', 'my-classic-theme'),
        'footer' => __('Footer Navigation', 'my-classic-theme'),
    ]);
}
```

### Theme Hooks

> [!NOTE]
> Prefer `#[AsEventListener]` of EventDispatcher for new code. The Hook component examples below can be written the same way with EventDispatcher (`#[AsEventListener(event: 'wp_enqueue_scripts')]`, etc.). For the EventDispatcher pattern, see the [plugin development guide](plugin-development.md#registering-events-and-hooks).

The Theme Named Hook attributes of the Hook component (`Hook\Attribute\Theme\`) let you declare theme-specific hooks.

#### Loading Assets

```php
<?php

declare(strict_types=1);

namespace MyTheme\Hook;

use WPPack\Component\Hook\Attribute\AsHookSubscriber;
use WPPack\Component\Hook\Attribute\Theme\Action\WpEnqueueScriptsAction;

#[AsHookSubscriber]
final class AssetLoader
{
    #[WpEnqueueScriptsAction]
    public function enqueueAssets(): void
    {
        $version = wp_get_theme()->get('Version');

        wp_enqueue_style(
            'my-theme-style',
            get_stylesheet_uri(),
            [],
            $version,
        );

        wp_enqueue_style(
            'my-theme-main',
            get_template_directory_uri() . '/assets/css/main.css',
            ['my-theme-style'],
            $version,
        );

        wp_enqueue_script(
            'my-theme-script',
            get_template_directory_uri() . '/assets/js/theme.js',
            [],
            $version,
            true,
        );
    }
}
```

#### Template Output Hooks

```php
<?php

declare(strict_types=1);

namespace MyTheme\Hook;

use WPPack\Component\Hook\Attribute\AsHookSubscriber;
use WPPack\Component\Hook\Attribute\Theme\Action\WpHeadAction;
use WPPack\Component\Hook\Attribute\Theme\Action\WpFooterAction;
use WPPack\Component\Hook\Attribute\Theme\Filter\BodyClassFilter;

#[AsHookSubscriber]
final class ThemeOutput
{
    #[WpHeadAction(priority: 5)]
    public function addMetaTags(): void
    {
        echo '<meta name="theme-color" content="#0073aa">';
    }

    #[WpFooterAction(priority: 100)]
    public function addBackToTop(): void
    {
        echo '<button id="back-to-top" class="back-to-top" aria-label="Back to top"></button>';
    }

    #[BodyClassFilter]
    public function addBodyClasses(array $classes): array
    {
        $classes[] = 'scheme-' . get_theme_mod('color_scheme', 'light');

        if (is_singular()) {
            $classes[] = 'singular-' . get_post_type();
        }

        return $classes;
    }
}
```

#### Customizer

```php
<?php

declare(strict_types=1);

namespace MyTheme\Hook;

use WPPack\Component\Hook\Attribute\AsHookSubscriber;
use WPPack\Component\Hook\Attribute\Theme\Action\CustomizeRegisterAction;
use WPPack\Component\Hook\Attribute\Theme\Action\CustomizePreviewInitAction;

#[AsHookSubscriber]
final class ThemeCustomizer
{
    #[CustomizeRegisterAction]
    public function register(\WP_Customize_Manager $wp_customize): void
    {
        // Add a section
        $wp_customize->add_section('my_theme_options', [
            'title' => __('Theme Options', 'my-classic-theme'),
            'priority' => 130,
        ]);

        // Color scheme setting
        $wp_customize->add_setting('color_scheme', [
            'default' => 'light',
            'sanitize_callback' => 'sanitize_text_field',
            'transport' => 'postMessage',
        ]);

        $wp_customize->add_control('color_scheme', [
            'label' => __('Color Scheme', 'my-classic-theme'),
            'section' => 'my_theme_options',
            'type' => 'select',
            'choices' => [
                'light' => __('Light', 'my-classic-theme'),
                'dark' => __('Dark', 'my-classic-theme'),
            ],
        ]);
    }

    #[CustomizePreviewInitAction]
    public function enqueuePreviewScript(): void
    {
        wp_enqueue_script(
            'my-theme-customizer-preview',
            get_template_directory_uri() . '/assets/js/customizer-preview.js',
            ['customize-preview'],
            wp_get_theme()->get('Version'),
            true,
        );
    }
}
```

#### Widget Areas

```php
<?php

declare(strict_types=1);

namespace MyTheme\Hook;

use WPPack\Component\Hook\Attribute\AsHookSubscriber;
use WPPack\Component\Hook\Attribute\Widget\Action\WidgetsInitAction;

#[AsHookSubscriber]
final class WidgetAreas
{
    #[WidgetsInitAction]
    public function registerSidebars(): void
    {
        register_sidebar([
            'name' => __('Primary Sidebar', 'my-classic-theme'),
            'id' => 'primary-sidebar',
            'before_widget' => '<section id="%1$s" class="widget %2$s">',
            'after_widget' => '</section>',
            'before_title' => '<h3 class="widget-title">',
            'after_title' => '</h3>',
        ]);

        register_sidebar([
            'name' => __('Footer Widgets', 'my-classic-theme'),
            'id' => 'footer-widgets',
            'before_widget' => '<div id="%1$s" class="widget %2$s">',
            'after_widget' => '</div>',
            'before_title' => '<h4 class="widget-title">',
            'after_title' => '</h4>',
        ]);
    }
}
```

→ Details: [Theme Named Hooks](../ja/components/hook/theme.md) (Japanese)

### Full Example: A Classic Theme with Customizer Support

With the following files you can build a classic theme that has a switchable color scheme and widget areas.

```
my-classic-theme/
├── style.css
├── functions.php
├── composer.json
├── config/
│   └── services.php             # Service configuration
├── src/
│   ├── MyTheme.php              # ThemeInterface implementation (see above)
│   └── Hook/
│       ├── AssetLoader.php      # Asset loading
│       ├── ThemeOutput.php      # head/footer output, body_class filter
│       ├── ThemeCustomizer.php  # Customizer settings
│       └── WidgetAreas.php      # Sidebar registration
├── index.php
├── header.php
├── footer.php
├── sidebar.php
└── assets/
    ├── css/
    │   └── main.css
    └── js/
        ├── theme.js
        └── customizer-preview.js
```

List `AssetLoader`, `ThemeOutput`, `ThemeCustomizer` and `WidgetAreas` in `MyTheme::HOOK_SUBSCRIBERS`, and `Kernel::registerTheme()` in `functions.php` is all it takes to register every hook.

---

## FSE (Block Themes)

A theme that uses Full Site Editing (FSE), available since WordPress 5.9. It uses HTML templates and `theme.json` instead of PHP templates.

### Directory Structure

```
my-block-theme/
├── style.css              # Theme header (required)
├── functions.php          # Entry point
├── composer.json
├── theme.json             # Global styles and settings
├── config/
│   └── services.php       # Service configuration
├── src/
│   ├── MyTheme.php        # ThemeInterface implementation
│   ├── Service/
│   └── Hook/
│       ├── BlockAssets.php
│       ├── BlockPatterns.php
│       └── BlockStyles.php
├── templates/             # Block templates (HTML)
│   ├── index.html
│   ├── single.html
│   ├── page.html
│   ├── archive.html
│   ├── search.html
│   └── 404.html
├── parts/                 # Template parts (HTML)
│   ├── header.html
│   ├── footer.html
│   └── sidebar.html
├── patterns/              # Block patterns (PHP)
│   └── hero.php
└── assets/
    ├── css/
    └── js/
```

### theme.json

`theme.json` declares global styles and settings. They can be edited in the Site Editor instead of the Customizer.

```json
{
    "$schema": "https://schemas.wp.org/trunk/theme.json",
    "version": 3,
    "settings": {
        "color": {
            "palette": [
                {
                    "slug": "primary",
                    "color": "#0073aa",
                    "name": "Primary"
                },
                {
                    "slug": "secondary",
                    "color": "#23282d",
                    "name": "Secondary"
                },
                {
                    "slug": "background",
                    "color": "#ffffff",
                    "name": "Background"
                },
                {
                    "slug": "foreground",
                    "color": "#333333",
                    "name": "Foreground"
                }
            ]
        },
        "typography": {
            "fontSizes": [
                {
                    "slug": "small",
                    "size": "0.875rem",
                    "name": "Small"
                },
                {
                    "slug": "medium",
                    "size": "1rem",
                    "name": "Medium"
                },
                {
                    "slug": "large",
                    "size": "1.5rem",
                    "name": "Large"
                }
            ]
        },
        "layout": {
            "contentSize": "800px",
            "wideSize": "1200px"
        },
        "appearanceTools": true
    },
    "styles": {
        "color": {
            "background": "var(--wp--preset--color--background)",
            "text": "var(--wp--preset--color--foreground)"
        },
        "typography": {
            "fontSize": "var(--wp--preset--font-size--medium)",
            "lineHeight": "1.6"
        },
        "elements": {
            "link": {
                "color": {
                    "text": "var(--wp--preset--color--primary)"
                }
            }
        }
    },
    "templateParts": [
        {
            "name": "header",
            "title": "Header",
            "area": "header"
        },
        {
            "name": "footer",
            "title": "Footer",
            "area": "footer"
        }
    ]
}
```

### Theme Setup (FSE-Specific)

```php
public function boot(Container $container): void
{
    $this->registerHooks($container);

    // Support specific to block themes
    add_theme_support('wp-block-styles');
    add_theme_support('editor-styles');
    add_editor_style('assets/css/editor.css');

    // Block themes support title-tag automatically, but declaring it is fine
    add_theme_support('title-tag');
    add_theme_support('post-thumbnails');
    add_theme_support('automatic-feed-links');
}
```

### Registering Block Patterns

WordPress automatically registers PHP files in the `patterns/` directory that have `Title` and `Slug` headers as patterns. Use PHP to register your own category, or to register a pattern from a file without those headers. If `patterns/hero.php` has the headers shown below, the `register_block_pattern()` call in this example can be left out.

```php
<?php

declare(strict_types=1);

namespace MyTheme\Hook;

use WPPack\Component\Hook\Attribute\Action\InitAction;
use WPPack\Component\Hook\Attribute\AsHookSubscriber;

#[AsHookSubscriber]
final class BlockPatterns
{
    #[InitAction]
    public function registerPatterns(): void
    {
        register_block_pattern_category('my-theme', [
            'label' => __('My Theme', 'my-block-theme'),
        ]);

        register_block_pattern('my-theme/hero', [
            'title' => __('Hero Section', 'my-block-theme'),
            'categories' => ['my-theme', 'featured'],
            'content' => $this->getPatternContent('hero'),
        ]);
    }

    private function getPatternContent(string $name): string
    {
        ob_start();
        require get_template_directory() . '/patterns/' . $name . '.php';

        return (string) ob_get_clean();
    }
}
```

Example `patterns/hero.php`:

```php
<?php
/**
 * Title: Hero Section
 * Slug: my-theme/hero
 * Categories: my-theme, featured
 */
?>
<!-- wp:cover {"overlayColor":"primary","align":"full"} -->
<div class="wp-block-cover alignfull">
    <span class="wp-block-cover__background has-primary-background-color"></span>
    <div class="wp-block-cover__inner-container">
        <!-- wp:heading {"textAlign":"center","level":1} -->
        <h1 class="has-text-align-center"><?php esc_html_e('Welcome to My Site', 'my-block-theme'); ?></h1>
        <!-- /wp:heading -->
        <!-- wp:paragraph {"align":"center"} -->
        <p class="has-text-align-center"><?php esc_html_e('A beautiful site built with WPPack.', 'my-block-theme'); ?></p>
        <!-- /wp:paragraph -->
    </div>
</div>
<!-- /wp:cover -->
```

### Block Style Variations

```php
<?php

declare(strict_types=1);

namespace MyTheme\Hook;

use WPPack\Component\Hook\Attribute\Action\InitAction;
use WPPack\Component\Hook\Attribute\AsHookSubscriber;

#[AsHookSubscriber]
final class BlockStyles
{
    #[InitAction]
    public function registerStyles(): void
    {
        register_block_style('core/button', [
            'name' => 'outline-primary',
            'label' => __('Outline Primary', 'my-block-theme'),
        ]);

        register_block_style('core/group', [
            'name' => 'card',
            'label' => __('Card', 'my-block-theme'),
        ]);

        register_block_style('core/image', [
            'name' => 'rounded-shadow',
            'label' => __('Rounded with Shadow', 'my-block-theme'),
        ]);
    }
}
```

### Working with the Block Component

Use the [Block Named Hooks](../ja/components/hook/block.md) (Japanese) of the Hook component to manage assets specific to the block editor.

```php
<?php

declare(strict_types=1);

namespace MyTheme\Hook;

use WPPack\Component\Hook\Attribute\Block\Action\EnqueueBlockEditorAssetsAction;
use WPPack\Component\Hook\Attribute\Block\Action\EnqueueBlockAssetsAction;
use WPPack\Component\Hook\Attribute\AsHookSubscriber;

#[AsHookSubscriber]
final class BlockAssets
{
    #[EnqueueBlockEditorAssetsAction]
    public function enqueueEditorAssets(): void
    {
        // Scripts and styles for the editor only
        wp_enqueue_script(
            'my-theme-editor',
            get_template_directory_uri() . '/assets/js/editor.js',
            ['wp-blocks', 'wp-dom-ready', 'wp-edit-post'],
            wp_get_theme()->get('Version'),
            true,
        );

        wp_enqueue_style(
            'my-theme-editor-style',
            get_template_directory_uri() . '/assets/css/editor.css',
            ['wp-edit-blocks'],
            wp_get_theme()->get('Version'),
        );
    }

    #[EnqueueBlockAssetsAction]
    public function enqueueBlockAssets(): void
    {
        // Assets used on both the front end and in the editor
        wp_enqueue_style(
            'my-theme-blocks',
            get_template_directory_uri() . '/assets/css/blocks.css',
            [],
            wp_get_theme()->get('Version'),
        );
    }
}
```

### Example HTML Template

`templates/index.html`:

```html
<!-- wp:template-part {"slug":"header","area":"header"} /-->

<!-- wp:group {"tagName":"main","layout":{"type":"constrained"}} -->
<main class="wp-block-group">
    <!-- wp:query {"queryId":1,"query":{"perPage":10,"pages":0,"offset":0,"postType":"post","order":"desc","orderBy":"date","inherit":true}} -->
    <div class="wp-block-query">
        <!-- wp:post-template -->
            <!-- wp:post-title {"isLink":true} /-->
            <!-- wp:post-date /-->
            <!-- wp:post-excerpt /-->
        <!-- /wp:post-template -->

        <!-- wp:query-pagination -->
            <!-- wp:query-pagination-previous /-->
            <!-- wp:query-pagination-numbers /-->
            <!-- wp:query-pagination-next /-->
        <!-- /wp:query-pagination -->
    </div>
    <!-- /wp:query -->
</main>
<!-- /wp:group -->

<!-- wp:template-part {"slug":"footer","area":"footer"} /-->
```

### Differences from Classic Themes

| Item | Classic theme | FSE (block theme) |
|------|---------------|---------------------|
| Template files | PHP (`single.php`, etc.) | HTML (`templates/single.html`) |
| Template parts | `get_header()` / `get_footer()` | `parts/header.html` / `parts/footer.html` |
| Styling | Customizer + CSS | `theme.json` + Site Editor |
| Color palette | `add_theme_support('editor-color-palette', ...)` | `settings.color.palette` in `theme.json` |
| Layout | PHP + CSS | `settings.layout` in `theme.json` |
| Widgets | `register_sidebar()` + Widgets screen | Block widgets / template parts |
| Menus | `register_nav_menus()` + Menus screen | Navigation block |
| Shared WPPack features | `ThemeInterface`, `#[AsHookSubscriber]`, `ContainerConfigurator` | Same |

### Full Example: An FSE Theme with Block Patterns

```
my-block-theme/
├── style.css
├── functions.php
├── composer.json
├── theme.json                    # Global styles and settings
├── config/
│   └── services.php              # Service configuration
├── src/
│   ├── MyTheme.php               # ThemeInterface implementation
│   └── Hook/
│       ├── BlockAssets.php        # Editor and front-end assets
│       ├── BlockPatterns.php      # Pattern registration
│       └── BlockStyles.php       # Style variation registration
├── templates/
│   ├── index.html
│   ├── single.html
│   ├── page.html
│   └── 404.html
├── parts/
│   ├── header.html
│   └── footer.html
├── patterns/
│   └── hero.php
└── assets/
    ├── css/
    │   ├── blocks.css
    │   └── editor.css
    └── js/
        └── editor.js
```

`functions.php` and the ThemeInterface implementation follow the same pattern as a classic theme. The differences are that `boot()` declares FSE-specific support and that the hook subscribers (`HOOK_SUBSCRIBERS`) handle block-related work.

---

## Choosing a Theme Type

### When a Classic Theme Fits

- You want fine control over template logic in PHP
- You need a settings UI in the Customizer
- You are migrating from an existing classic theme
- You use many widgets and sidebars
- Programmatic control of templates matters

### When FSE (a Block Theme) Fits

- Visual editing in the Site Editor is a priority
- You need design tokens managed in one place with `theme.json`
- You want to provide layouts as block patterns
- You want to reduce the cost of maintaining PHP templates
- You want to use the latest WordPress features

### Shared Benefits

With either type, you can use these WPPack features in the same way:

- **ThemeInterface** for lifecycle management
- **ContainerConfigurator** / **services.php** for service auto-discovery
- **#[AsHookSubscriber]** for declarative hook registration
- **#[Env]** / **#[Option]** / **#[Constant]** for type-safe configuration
- **HookDiscovery** / **HookRegistry** for registering all hooks at once
