# ブロックテーマ

[English](../../../guides/theme-development/block-themes.md) | 日本語

HTML のテンプレートと `theme.json` を使用し、サイトエディターで編集できるテーマです。WordPress 5.9 で導入されました。テーマの登録は、[テーマ開発](../theme-development.md#テーマを登録する)を参照してください。

## ファイル構成

```
my-block-theme/
├── style.css                  # テーマのヘッダー（必須）
├── functions.php              # テーマの登録
├── composer.json
├── theme.json                 # 全体の設定とスタイル
├── config/
│   └── services.php           # サービスの設定
├── src/
│   ├── MyTheme.php            # テーマのクラス
│   └── Hook/
│       ├── BlockAssets.php    # アセットの読み込み
│       ├── BlockPatterns.php  # パターンのカテゴリーの登録
│       └── BlockStyles.php    # ブロックスタイルの登録
├── templates/                 # テンプレート
│   ├── index.html
│   ├── single.html
│   ├── page.html
│   ├── archive.html
│   ├── search.html
│   └── 404.html
├── parts/                     # テンプレートパーツ
│   ├── header.html
│   └── footer.html
├── patterns/                  # ブロックパターン
│   └── hero.php
└── assets/
    ├── css/
    │   ├── blocks.css
    │   └── editor.css
    └── js/
        └── editor.js
```

## 全体の設定とスタイルを定義する

`theme.json` に、カラーパレット、フォントサイズ、レイアウトなどを定義します。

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

## テーマの機能を設定する

ブロックテーマでは、`title-tag`、`post-thumbnails`、`automatic-feed-links`、`editor-styles`、`html5` などのサポートを WordPress が追加します。テーマのクラスの `boot()` では、そのほかに必要な機能だけを設定します。

```php
public function boot(Container $container): void
{
    $container->get(HookDiscovery::class);

    add_theme_support('wp-block-styles');
    add_editor_style('assets/css/editor.css');
}
```

## テンプレートを作成する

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

## ブロックパターンを登録する

`patterns/` ディレクトリの PHP ファイルに `Title` と `Slug` のヘッダーを記述すると、WordPress がパターンとして登録します。ヘッダーのないファイルは、`register_block_pattern()` で登録します。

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

独自のカテゴリーは、PHP で登録します。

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

## ブロックスタイルを登録する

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

## ブロックのアセットを読み込む

[ブロックのアトリビュート](../../components/hook/block.md)で、エディター専用のアセットと、フロントエンドとエディターの両方で使用するアセットを読み込みます。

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
    // エディター専用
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

    // フロントエンドとエディター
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
