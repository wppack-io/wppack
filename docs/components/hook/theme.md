# Theme named hook attributes

English | [日本語](../../ja/components/hook/theme.md)

Attributes for the hooks of themes (assets, output, the Customizer and CSS classes). The namespaces are `WPPack\Component\Hook\Attribute\Theme\Action` and `WPPack\Component\Hook\Attribute\Theme\Filter`. For usage, see [Hook](README.md).

## Actions

| Attribute | WordPress hook | Description |
|---|---|---|
| `#[WpEnqueueScriptsAction]` | `wp_enqueue_scripts` | Load the front-end scripts and styles |
| `#[WpPrintStylesAction]` | `wp_print_styles` | Output inline styles, for example, right before the stylesheets are printed |
| `#[WpPrintScriptsAction]` | `wp_print_scripts` | Output inline scripts, for example, right before the scripts are printed |
| `#[WpHeadAction]` | `wp_head` | Output inside the `<head>` |
| `#[WpBodyOpenAction]` | `wp_body_open` | Output right after the `<body>` tag |
| `#[WpFooterAction]` | `wp_footer` | Output before `</body>` |
| `#[CustomizeRegisterAction]` | `customize_register` | Register Customizer options |
| `#[CustomizePreviewInitAction]` | `customize_preview_init` | Load scripts on the Customizer preview screen |

## Filters

| Attribute | WordPress hook | Description |
|---|---|---|
| `#[BodyClassFilter]` | `body_class` | Change the CSS classes of the `<body>` |
| `#[PostClassFilter]` | `post_class` | Change the CSS classes of a post |
| `#[ScriptLoaderTagFilter]` | `script_loader_tag` | Change the `<script>` tag |
| `#[StyleLoaderTagFilter]` | `style_loader_tag` | Change the `<link>` tag of a stylesheet |

## Notes

For the `after_setup_theme` hook, use `#[AfterSetupThemeAction]`, one of the [lifecycle attributes](README.md#lifecycle). For the `widgets_init` hook, use `#[WidgetsInitAction]` of [Widget](widget.md).

## Example

```php
use WPPack\Component\Hook\Attribute\Theme\Action\CustomizePreviewInitAction;
use WPPack\Component\Hook\Attribute\Theme\Action\CustomizeRegisterAction;
use WPPack\Component\Hook\Attribute\Theme\Action\WpBodyOpenAction;
use WPPack\Component\Hook\Attribute\Theme\Action\WpEnqueueScriptsAction;
use WPPack\Component\Hook\Attribute\Theme\Action\WpFooterAction;
use WPPack\Component\Hook\Attribute\Theme\Action\WpHeadAction;
use WPPack\Component\Hook\Attribute\Theme\Action\WpPrintScriptsAction;
use WPPack\Component\Hook\Attribute\Theme\Action\WpPrintStylesAction;
use WPPack\Component\Hook\Attribute\Theme\Filter\BodyClassFilter;
use WPPack\Component\Hook\Attribute\Theme\Filter\ScriptLoaderTagFilter;

final class ThemeSubscriber
{
    #[WpEnqueueScriptsAction]
    public function enqueueAssets(): void
    {
        $version = wp_get_theme()->get('Version');
        wp_enqueue_style('my-theme-style', get_stylesheet_uri(), [], $version);
        wp_enqueue_script('my-theme-script', get_template_directory_uri() . '/assets/js/theme.js', ['jquery'], $version, true);
    }

    #[WpPrintStylesAction]
    public function printColors(): void
    {
        $color = get_theme_mod('color_scheme', 'light') === 'dark' ? '#bb86fc' : '#0073aa';
        printf('<style>:root { --primary-color: %s; }</style>', esc_attr($color));
    }

    #[WpPrintScriptsAction]
    public function printConfig(): void
    {
        printf(
            '<script>window.themeConfig = %s;</script>',
            wp_json_encode(['ajaxUrl' => admin_url('admin-ajax.php')]),
        );
    }

    #[WpHeadAction(priority: 5)]
    public function printMetaTags(): void
    {
        echo '<meta name="theme-color" content="#0073aa">';
    }

    #[WpBodyOpenAction]
    public function printSkipLink(): void
    {
        echo '<a class="skip-link screen-reader-text" href="#content">Skip to content</a>';
    }

    #[WpFooterAction(priority: 100)]
    public function printBackToTop(): void
    {
        echo '<button id="back-to-top" class="back-to-top" aria-label="Back to top"></button>';
    }

    #[CustomizeRegisterAction]
    public function registerOptions(\WP_Customize_Manager $customizer): void
    {
        $customizer->add_section('my_theme_options', ['title' => __('Theme Options', 'my-theme'), 'priority' => 130]);
        $customizer->add_setting('color_scheme', ['default' => 'light', 'sanitize_callback' => 'sanitize_text_field']);
        $customizer->add_control('color_scheme', [
            'label' => __('Color Scheme', 'my-theme'),
            'section' => 'my_theme_options',
            'type' => 'select',
            'choices' => ['light' => __('Light', 'my-theme'), 'dark' => __('Dark', 'my-theme')],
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

    #[BodyClassFilter]
    public function addSchemeClass(array $classes): array
    {
        $classes[] = 'scheme-' . get_theme_mod('color_scheme', 'light');

        return $classes;
    }

    #[ScriptLoaderTagFilter]
    public function loadAsync(string $tag, string $handle, string $src): string
    {
        return $handle === 'my-theme-analytics' ? str_replace(' src', ' async src', $tag) : $tag;
    }
}
```
