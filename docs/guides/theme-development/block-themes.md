# Block Themes

English | [日本語](../../ja/guides/theme-development/block-themes.md)

Block themes use HTML templates and `theme.json`, and can be edited in the Site Editor. They were introduced in WordPress 5.9. See [Theme development](../theme-development.md#register-the-theme) for registering the theme.

## File structure

```
my-block-theme/
├── style.css                  # Theme header (required)
├── functions.php              # Registers the theme
├── composer.json
├── theme.json                 # Global settings and styles
├── config/
│   └── services.php           # Service configuration
├── src/
│   ├── MyTheme.php            # Theme class
│   └── Hook/
│       ├── BlockAssets.php    # Loads the assets
│       ├── BlockPatterns.php  # Registers the pattern category
│       └── BlockStyles.php    # Registers the block styles
├── templates/                 # Templates
│   ├── index.html
│   ├── single.html
│   ├── page.html
│   ├── archive.html
│   ├── search.html
│   └── 404.html
├── parts/                     # Template parts
│   ├── header.html
│   └── footer.html
├── patterns/                  # Block patterns
│   └── hero.php
└── assets/
    ├── css/
    │   ├── blocks.css
    │   └── editor.css
    └── js/
        └── editor.js
```

## Defining global settings and styles

`theme.json` defines the color palette, font sizes, layout and other settings.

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

## Set up the theme features

WordPress adds support for `title-tag`, `post-thumbnails`, `automatic-feed-links`, `editor-styles`, `html5` and others to block themes. `boot()` of the theme class only sets up what else you need.

```php
public function boot(Container $container): void
{
    $container->get(HookDiscovery::class);

    add_theme_support('wp-block-styles');
    add_editor_style('assets/css/editor.css');
}
```

## Creating templates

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

## Registering block patterns

WordPress registers the PHP files in the `patterns/` directory that have `Title` and `Slug` headers. Register files without the headers with `register_block_pattern()`.

`patterns/hero.php`:

```php
<?php
/**
 * Title: Hero Section
 * Slug: my-theme/hero
 * Categories: my-theme, featured
 */
?>
<!-- wp:cover {"overlayColor":"primary","isUserOverlayColor":true,"align":"full"} -->
<div class="wp-block-cover alignfull"><span aria-hidden="true" class="wp-block-cover__background has-primary-background-color has-background-dim-100 has-background-dim"></span><div class="wp-block-cover__inner-container">
    <!-- wp:heading {"level":1,"style":{"typography":{"textAlign":"center"}}} -->
    <h1 class="wp-block-heading has-text-align-center"><?php esc_html_e('Welcome to My Site', 'my-block-theme'); ?></h1>
    <!-- /wp:heading -->

    <!-- wp:paragraph {"style":{"typography":{"textAlign":"center"}}} -->
    <p class="has-text-align-center"><?php esc_html_e('A beautiful site built with WPPack.', 'my-block-theme'); ?></p>
    <!-- /wp:paragraph -->
</div></div>
<!-- /wp:cover -->
```

Register categories of your own in PHP.

`src/Hook/BlockPatterns.php`:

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
    public function registerCategory(): void
    {
        register_block_pattern_category('my-theme', [
            'label' => __('My Theme', 'my-block-theme'),
        ]);
    }
}
```

## Registering block styles

`src/Hook/BlockStyles.php`:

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

## Loading block assets

The [block attributes](../../components/hook/block.md) load assets for the editor only, and assets for both the front end and the editor.

`src/Hook/BlockAssets.php`:

```php
<?php

declare(strict_types=1);

namespace MyTheme\Hook;

use WPPack\Component\Hook\Attribute\AsHookSubscriber;
use WPPack\Component\Hook\Attribute\Block\Action\EnqueueBlockAssetsAction;
use WPPack\Component\Hook\Attribute\Block\Action\EnqueueBlockEditorAssetsAction;

#[AsHookSubscriber]
final class BlockAssets
{
    // Editor only
    #[EnqueueBlockEditorAssetsAction]
    public function enqueueEditorAssets(): void
    {
        wp_enqueue_script(
            'my-theme-editor',
            get_template_directory_uri() . '/assets/js/editor.js',
            ['wp-blocks', 'wp-dom-ready', 'wp-edit-post'],
            wp_get_theme()->get('Version'),
            true,
        );
    }

    // Front end and editor
    #[EnqueueBlockAssetsAction]
    public function enqueueBlockAssets(): void
    {
        wp_enqueue_style(
            'my-theme-blocks',
            get_template_directory_uri() . '/assets/css/blocks.css',
            [],
            wp_get_theme()->get('Version'),
        );
    }
}
```
