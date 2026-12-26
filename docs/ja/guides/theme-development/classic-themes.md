# クラシックテーマ

[English](../../../guides/theme-development/classic-themes.md) | 日本語

PHP のテンプレートと WordPress のテンプレート階層を使用するテーマです。このページでは、配色の切り替えとウィジェットエリアを備えたテーマを例に説明します。テーマの登録は、[テーマ開発](../theme-development.md#テーマを登録する)を参照してください。

## ファイル構成

```
my-classic-theme/
├── style.css                    # テーマのヘッダー（必須）
├── functions.php                # テーマの登録
├── composer.json
├── config/
│   └── services.php             # サービスの設定
├── src/
│   ├── MyTheme.php              # テーマのクラス
│   └── Hook/
│       ├── AssetLoader.php      # アセットの読み込み
│       ├── ThemeOutput.php      # head と footer の出力、body のクラス
│       ├── ThemeCustomizer.php  # カスタマイザーの設定
│       └── WidgetAreas.php      # ウィジェットエリアの登録
├── index.php                    # フォールバックのテンプレート（必須）
├── single.php
├── page.php
├── archive.php
├── search.php
├── 404.php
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

`style.css` には、テーマのヘッダーを記述します。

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

## テーマの機能を設定する

テーマのクラスの `boot()` で、テーマがサポートする機能、メニューの位置、コンテンツの幅を設定します。

```php
public function boot(Container $container): void
{
    $container->get(HookDiscovery::class);

    add_theme_support('post-thumbnails');
    add_theme_support('title-tag');
    add_theme_support('automatic-feed-links');
    add_theme_support('html5', [
        'search-form', 'comment-form', 'comment-list', 'gallery', 'caption',
    ]);
    add_theme_support('custom-logo', [
        'height' => 100,
        'width' => 400,
        'flex-height' => true,
        'flex-width' => true,
    ]);
    add_theme_support('custom-background', [
        'default-color' => 'ffffff',
    ]);

    register_nav_menus([
        'primary' => __('Primary Navigation', 'my-classic-theme'),
        'footer' => __('Footer Navigation', 'my-classic-theme'),
    ]);

    if (!isset($GLOBALS['content_width'])) {
        $GLOBALS['content_width'] = 1200;
    }
}
```

## アセットを読み込む

`src/Hook/AssetLoader.php`:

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

## head と footer に出力する

`src/Hook/ThemeOutput.php`:

```php
<?php

declare(strict_types=1);

namespace MyTheme\Hook;

use WPPack\Component\Hook\Attribute\AsHookSubscriber;
use WPPack\Component\Hook\Attribute\Theme\Action\WpFooterAction;
use WPPack\Component\Hook\Attribute\Theme\Action\WpHeadAction;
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

## カスタマイザーに設定を追加する

`ThemeOutput` が使用する `color_scheme` を、カスタマイザーで選択できるようにします。

`src/Hook/ThemeCustomizer.php`:

```php
<?php

declare(strict_types=1);

namespace MyTheme\Hook;

use WPPack\Component\Hook\Attribute\AsHookSubscriber;
use WPPack\Component\Hook\Attribute\Theme\Action\CustomizePreviewInitAction;
use WPPack\Component\Hook\Attribute\Theme\Action\CustomizeRegisterAction;

#[AsHookSubscriber]
final class ThemeCustomizer
{
    #[CustomizeRegisterAction]
    public function register(\WP_Customize_Manager $wp_customize): void
    {
        $wp_customize->add_section('my_theme_options', [
            'title' => __('Theme Options', 'my-classic-theme'),
            'priority' => 130,
        ]);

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

## ウィジェットエリアを登録する

`src/Hook/WidgetAreas.php`:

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
