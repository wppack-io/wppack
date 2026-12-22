# Theme named hook attributes

English | [日本語](../../ja/components/hook/theme.md)

> Recommended location for subscribers that use named hooks: `src/Theme/Subscriber/`

## Asset management hooks

### #[WpEnqueueScriptsAction(priority?: int = 10)]

**WordPress hook:** `wp_enqueue_scripts`

```php
use WPPack\Component\Hook\Attribute\Theme\Action\WpEnqueueScriptsAction;

class ThemeAssets
{
    #[WpEnqueueScriptsAction]
    public function enqueueFrontendAssets(): void
    {
        $theme_version = wp_get_theme()->get('Version');
        wp_enqueue_style('wppack-theme-style', get_stylesheet_uri(), [], $theme_version);
        wp_enqueue_script('wppack-theme-script', get_template_directory_uri() . '/assets/js/theme.js', ['jquery'], $theme_version, true);
    }
}
```

### #[WpPrintStylesAction(priority?: int = 10)]

**WordPress hook:** `wp_print_styles`

Runs right before the stylesheets are output. Use it to add inline styles, for example.

```php
use WPPack\Component\Hook\Attribute\Theme\Action\WpPrintStylesAction;

class ThemeInlineStyles
{
    #[WpPrintStylesAction]
    public function addInlineStyles(): void
    {
        $color_scheme = get_theme_mod('color_scheme', 'light');
        $primary_color = $color_scheme === 'dark' ? '#bb86fc' : '#0073aa';

        printf('<style>:root { --primary-color: %s; }</style>', esc_attr($primary_color));
    }
}
```

### #[WpPrintScriptsAction(priority?: int = 10)]

**WordPress hook:** `wp_print_scripts`

Runs right before the scripts are output. Use it to add inline scripts, for example.

```php
use WPPack\Component\Hook\Attribute\Theme\Action\WpPrintScriptsAction;

class ThemeInlineScripts
{
    #[WpPrintScriptsAction]
    public function addInlineConfig(): void
    {
        printf(
            '<script>window.themeConfig = %s;</script>',
            wp_json_encode(['ajaxUrl' => admin_url('admin-ajax.php')])
        );
    }
}
```

## Template and output hooks

### #[WpHeadAction(priority?: int = 10)] / #[WpFooterAction(priority?: int = 10)] / #[WpBodyOpenAction(priority?: int = 10)]

```php
use WPPack\Component\Hook\Attribute\Theme\Action\WpHeadAction;
use WPPack\Component\Hook\Attribute\Theme\Action\WpFooterAction;
use WPPack\Component\Hook\Attribute\Theme\Action\WpBodyOpenAction;

class ThemeOutput
{
    #[WpHeadAction(priority: 5)]
    public function addMetaTags(): void
    {
        echo '<meta name="theme-color" content="#0073aa">';
    }

    #[WpBodyOpenAction]
    public function addSkipLink(): void
    {
        echo '<a class="skip-link screen-reader-text" href="#content">Skip to content</a>';
    }

    #[WpFooterAction(priority: 100)]
    public function addBackToTop(): void
    {
        echo '<button id="back-to-top" class="back-to-top" aria-label="Back to top"></button>';
    }
}
```

## Customizer hooks

### #[CustomizeRegisterAction(priority?: int = 10)]

**WordPress hook:** `customize_register`

```php
use WPPack\Component\Hook\Attribute\Theme\Action\CustomizeRegisterAction;

class ThemeCustomizer
{
    #[CustomizeRegisterAction]
    public function registerCustomizerOptions($wp_customize): void
    {
        $wp_customize->add_section('wppack_theme_options', [
            'title' => __('Theme Options', 'wppack-theme'),
            'priority' => 130,
        ]);

        $wp_customize->add_setting('color_scheme', [
            'default' => 'light',
            'sanitize_callback' => 'sanitize_text_field',
        ]);

        $wp_customize->add_control('color_scheme', [
            'label' => __('Color Scheme', 'wppack-theme'),
            'section' => 'wppack_theme_options',
            'type' => 'select',
            'choices' => [
                'light' => __('Light', 'wppack-theme'),
                'dark' => __('Dark', 'wppack-theme'),
            ],
        ]);
    }
}
```

### #[CustomizePreviewInitAction(priority?: int = 10)]

**WordPress hook:** `customize_preview_init`

Loads a script on the Customizer preview screen.

```php
use WPPack\Component\Hook\Attribute\Theme\Action\CustomizePreviewInitAction;

class ThemeCustomizer
{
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

## Filter hooks

### #[BodyClassFilter(priority?: int = 10)] / #[PostClassFilter(priority?: int = 10)]

```php
use WPPack\Component\Hook\Attribute\Theme\Filter\BodyClassFilter;

class ThemeBodyClass
{
    #[BodyClassFilter]
    public function addCustomBodyClasses(array $classes): array
    {
        $classes[] = 'scheme-' . get_theme_mod('color_scheme', 'light');

        if (is_user_logged_in()) {
            $user = wp_get_current_user();
            foreach ($user->roles as $role) {
                $classes[] = 'role-' . $role;
            }
        }

        return $classes;
    }
}
```

### #[ScriptLoaderTagFilter(priority?: int = 10)] / #[StyleLoaderTagFilter(priority?: int = 10)]

```php
use WPPack\Component\Hook\Attribute\Theme\Filter\ScriptLoaderTagFilter;

class ThemePerformance
{
    #[ScriptLoaderTagFilter]
    public function addAsyncDefer(string $tag, string $handle, string $src): string
    {
        $async_scripts = ['wppack-theme-analytics'];
        if (in_array($handle, $async_scripts)) {
            return str_replace(' src', ' async src', $tag);
        }

        $defer_scripts = ['wppack-theme-enhancements'];
        if (in_array($handle, $defer_scripts)) {
            return str_replace(' src', ' defer src', $tag);
        }

        return $tag;
    }
}
```

## Quick reference

```php
// Asset management
#[WpEnqueueScriptsAction(priority?: int = 10)]      // Frontend scripts and styles
#[WpPrintStylesAction(priority?: int = 10)]          // Output styles directly
#[WpPrintScriptsAction(priority?: int = 10)]         // Output scripts directly

// Template output
#[WpHeadAction(priority?: int = 10)]                 // Content of the <head> section
#[WpFooterAction(priority?: int = 10)]               // Content before </body>
#[WpBodyOpenAction(priority?: int = 10)]             // Content right after the <body> tag

// Customizer
#[CustomizeRegisterAction(priority?: int = 10)]      // Register Customizer options
#[CustomizePreviewInitAction(priority?: int = 10)]   // Preview script

// Filters
#[BodyClassFilter(priority?: int = 10)]              // Body CSS classes
#[PostClassFilter(priority?: int = 10)]              // Post CSS classes
#[ScriptLoaderTagFilter(priority?: int = 10)]        // Change the script tag
#[StyleLoaderTagFilter(priority?: int = 10)]         // Change the style tag
```

> [!NOTE]
> For the `after_setup_theme` hook, use [`AfterSetupThemeAction`](../hook/README.md) of the Hook component.
> For the `widgets_init` hook, use [`WidgetsInitAction`](./widget.md).
