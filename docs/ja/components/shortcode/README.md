# Shortcode

[English](../../../components/shortcode/README.md) | 日本語

WordPress のショートコードをクラスとして作成するコンポーネントです。名前は `#[AsShortcode]` で指定し、アトリビュートのデフォルト値、型、許可する値は `configureAttributes()` で定義します。

## 目的別の案内

| 目的 | ページ |
|---|---|
| ショートコードを作成する | このページの[最初のショートコードを作成する](#最初のショートコードを作成する) |
| アトリビュートの型を変換する、値を検証する | このページの[アトリビュートを定義する](#アトリビュートを定義する) |
| ほかのクラスを注入する、DI コンテナから登録する | このページの [DI コンテナを使用する](#di-コンテナを使用する) |
| ショートコード関連のフックをアトリビュートで登録する | [Hook の Shortcode](../hook/shortcode.md) |

## インストール

```bash
composer require wppack/shortcode
```

## 最初のショートコードを作成する

### 1. クラスを定義する

`AbstractShortcode` を継承し、`render()` で HTML を返します。

```php
use WPPack\Component\OptionsResolver\OptionsResolver;
use WPPack\Component\Shortcode\AbstractShortcode;
use WPPack\Component\Shortcode\Attribute\AsShortcode;

#[AsShortcode(name: 'button', description: 'Styled button shortcode')]
class ButtonShortcode extends AbstractShortcode
{
    protected function configureAttributes(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'url' => '#',
            'style' => 'primary',
            'size' => 'medium',
            'new_tab' => false,
        ]);
        $resolver->setAllowedValues('style', ['primary', 'secondary', 'danger']);
        $resolver->setAllowedValues('size', ['small', 'medium', 'large']);
        $resolver->setAllowedTypes('new_tab', 'bool');
    }

    public function render(array $atts, string $content): string
    {
        $target = $atts['new_tab']
            ? ' target="_blank" rel="noopener noreferrer"'
            : '';

        return sprintf(
            '<a href="%s" class="btn btn-%s btn-%s"%s>%s</a>',
            esc_url($atts['url']),
            esc_attr($atts['style']),
            esc_attr($atts['size']),
            $target,
            esc_html($content),
        );
    }
}
```

### 2. WordPress に登録する

```php
use WPPack\Component\Shortcode\ShortcodeRegistry;

add_action('init', static function (): void {
    $registry = new ShortcodeRegistry();
    $registry->register(new ButtonShortcode());
});
```

登録を解除するには、`$registry->unregister('button')` を呼び出します。

### 3. 記事で使用する

```
[button url="https://example.com" style="primary" size="large" new_tab="true"]Click Me[/button]
```

## アトリビュートを定義する

`render()` には、`configureAttributes()` の定義に従って解決したアトリビュートが渡されます。

- 定義していないアトリビュートは削除されます。
- 許可していない値が記事に書かれた場合は、そのアトリビュートのデフォルト値が使用されます。
- `shortcode_atts()` も内部で呼び出すため、`shortcode_atts_{shortcode}` フィルターを使用できます。

`configureAttributes()` をオーバーライドしない場合は、記事に書かれたアトリビュートがそのまま渡されます。

### 型を変換する

記事に書かれたアトリビュートは文字列です。`setAllowedTypes()` に `'int'`、`'float'`、`'bool'` のいずれか 1 つを文字列で指定すると、その型に変換されます。`'bool'` では、`true`、`1`、`yes` が `true` になり、それ以外の文字列は `false` になります。

```php
protected function configureAttributes(OptionsResolver $resolver): void
{
    $resolver->setDefaults([
        'count' => 5,
        'show_date' => false,
    ]);
    $resolver->setAllowedTypes('count', 'int');
    $resolver->setAllowedValues('count', [5, '5', 10, '10']);
    $resolver->setAllowedTypes('show_date', 'bool');
}
```

`setAllowedValues()` は型を変換する前の値を確認します。型を変換するアトリビュートでは、この例の `count` のように文字列の値も指定してください。

> [!WARNING]
> `setRequired()` は使用できません。デフォルト値を取得するために、内部でアトリビュートを指定せずに解決するためです。

## DI コンテナを使用する

コンストラクターでサービスを受け取れます。コンストラクターを定義する場合は、必ず `parent::__construct()` を呼び出してください。親クラスのコンストラクターが、`#[AsShortcode]` からショートコード名を読み取ります。呼び出さない場合は、登録時にエラーになります。

```php
use WPPack\Component\OptionsResolver\OptionsResolver;
use WPPack\Component\Shortcode\AbstractShortcode;
use WPPack\Component\Shortcode\Attribute\AsShortcode;

#[AsShortcode(name: 'recent_posts', description: 'Display recent posts')]
class RecentPostsShortcode extends AbstractShortcode
{
    public function __construct(
        private readonly PostRepository $postRepository,
    ) {
        parent::__construct();
    }

    protected function configureAttributes(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'count' => 5,
            'category' => '',
        ]);
        $resolver->setAllowedTypes('count', 'int');
    }

    public function render(array $atts, string $content): string
    {
        $posts = $this->postRepository->getRecent(
            count: $atts['count'],
            category: $atts['category'] ?: null,
        );

        $html = '<ul class="recent-posts">';
        foreach ($posts as $post) {
            $html .= sprintf(
                '<li><a href="%s">%s</a></li>',
                esc_url(get_permalink($post)),
                esc_html($post->post_title),
            );
        }

        return $html . '</ul>';
    }
}
```

コンテナから取得して登録します。

```php
use WPPack\Component\Shortcode\ShortcodeRegistry;

add_action('init', static function () use ($container): void {
    $registry = $container->get(ShortcodeRegistry::class);

    $registry->register($container->get(ButtonShortcode::class));
    $registry->register($container->get(RecentPostsShortcode::class));
});
```

プラグインやテーマでは、ショートコードのクラスを `src/Shortcode/` に配置することを推奨します。詳細は、[プラグイン開発ガイド](../../guides/plugin-development.md)と[テーマ開発ガイド](../../guides/theme-development.md)を参照してください。
