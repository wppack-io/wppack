# Theme Named Hook アトリビュート

[English](../../../components/hook/theme.md) | 日本語

テーマのフック（アセット、出力、カスタマイザー、CSS クラス）に対応するアトリビュートです。名前空間は `WPPack\Component\Hook\Attribute\Theme\Action` と `WPPack\Component\Hook\Attribute\Theme\Filter` です。使い方は [Hook](README.md) を参照してください。

## アクション

| アトリビュート | WordPress フック | 説明 |
|---|---|---|
| `#[WpEnqueueScriptsAction]` | `wp_enqueue_scripts` | フロントエンドのスクリプトとスタイルを読み込む |
| `#[WpPrintStylesAction]` | `wp_print_styles` | スタイルシートの出力直前に、インラインスタイルなどを出力する |
| `#[WpPrintScriptsAction]` | `wp_print_scripts` | スクリプトの出力直前に、インラインスクリプトなどを出力する |
| `#[WpHeadAction]` | `wp_head` | `<head>` 内に出力する |
| `#[WpBodyOpenAction]` | `wp_body_open` | `<body>` タグの直後に出力する |
| `#[WpFooterAction]` | `wp_footer` | `</body>` の前に出力する |
| `#[CustomizeRegisterAction]` | `customize_register` | カスタマイザーの設定項目を登録する |
| `#[CustomizePreviewInitAction]` | `customize_preview_init` | カスタマイザーのプレビュー画面のスクリプトを読み込む |

## フィルター

| アトリビュート | WordPress フック | 説明 |
|---|---|---|
| `#[BodyClassFilter]` | `body_class` | `<body>` の CSS クラスを変更する |
| `#[PostClassFilter]` | `post_class` | 投稿の CSS クラスを変更する |
| `#[ScriptLoaderTagFilter]` | `script_loader_tag` | `<script>` タグを変更する |
| `#[StyleLoaderTagFilter]` | `style_loader_tag` | スタイルシートの `<link>` タグを変更する |

## 使用上の補足

`after_setup_theme` フックには[ライフサイクルのアトリビュート](README.md#ライフサイクル)の `#[AfterSetupThemeAction]`、`widgets_init` フックには [Widget](widget.md) の `#[WidgetsInitAction]` を使用します。

## 例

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
