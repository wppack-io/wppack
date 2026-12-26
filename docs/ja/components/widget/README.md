# Widget

[English](../../../components/widget/README.md) | 日本語

ウィジェットをクラスとして定義し、WordPress に登録するコンポーネントです。登録したウィジェットは、「外観 > ウィジェット」に表示され、ブロックエディターのウィジェットエリアでも使用できます。

## 目的別の案内

| 目的 | ページ |
|---|---|
| ウィジェットを定義し、登録する | このページの[最初のウィジェットを作成する](#最初のウィジェットを作成する) |
| ウィジェットに設定フォームを追加する | このページの[設定フォームを追加する](#設定フォームを追加する) |
| テンプレートで HTML を生成する | このページの[テンプレートを使用する](#テンプレートを使用する) |
| サイドバーを登録する、ウィジェットの登録を解除する | このページの[サイドバーを登録する](#サイドバーを登録する)、[ウィジェットの登録を解除する](#ウィジェットの登録を解除する) |
| ウィジェットのフックを使用する | [Widget Named Hook アトリビュート](../hook/widget.md) |

## インストール

```bash
composer require wppack/widget
```

## 最初のウィジェットを作成する

### 1. クラスを定義する

`AbstractWidget` を継承し、`#[AsWidget]` で ID と名前を指定します。`__invoke()` は、ウィジェットの HTML を返します。

```php
use WPPack\Component\Widget\AbstractWidget;
use WPPack\Component\Widget\Attribute\AsWidget;

#[AsWidget(
    id: 'recent_posts',
    label: 'Recent Posts',
    description: 'Display your most recent posts',
)]
final class RecentPostsWidget extends AbstractWidget
{
    public function __invoke(array $args, array $instance): string
    {
        $html = $args['before_widget'];
        $html .= $args['before_title'] . 'Recent Posts' . $args['after_title'];

        $html .= '<ul>';
        foreach (get_posts(['numberposts' => 5]) as $post) {
            $html .= sprintf(
                '<li><a href="%s">%s</a></li>',
                esc_url(get_permalink($post)),
                esc_html($post->post_title),
            );
        }
        $html .= '</ul>';

        return $html . $args['after_widget'];
    }
}
```

| `#[AsWidget]` の引数 | デフォルト | 説明 |
|---|---|---|
| `id` | （必須） | ウィジェットの ID |
| `label` | （必須） | 管理画面に表示する名前 |
| `description` | `''` | 管理画面に表示する説明 |

`#[AsWidget]` がないクラスのインスタンスを作成すると、`\LogicException` がスローされます。

### 2. WordPress に登録する

`widgets_init` フックで、`WidgetRegistry` に登録します。

```php
use WPPack\Component\Widget\WidgetRegistry;

add_action('widgets_init', static function (): void {
    $registry = new WidgetRegistry();
    $registry->register(new RecentPostsWidget());
});
```

## 設定フォームを追加する

`configure()` を定義すると、戻り値がウィジェットの設定フォームとして表示されます。保存する値は、`update()` でサニタイズします。`update()` を定義しない場合は、入力された値がそのまま保存されます。

```php
use WPPack\Component\Widget\AbstractWidget;
use WPPack\Component\Widget\Attribute\AsWidget;

#[AsWidget(id: 'social_links', label: 'Social Links', description: 'Social media links')]
final class SocialLinksWidget extends AbstractWidget
{
    public function __invoke(array $args, array $instance): string
    {
        return $args['before_widget']
            . $args['before_title'] . esc_html($instance['title'] ?? '') . $args['after_title']
            . '<ul class="social-links">...</ul>'
            . $args['after_widget'];
    }

    public function configure(array $instance): string
    {
        return sprintf(
            '<input type="text" name="%s" value="%s">',
            esc_attr($this->get_field_name('title')),
            esc_attr($instance['title'] ?? ''),
        );
    }

    public function update($newInstance, $oldInstance): array
    {
        return ['title' => sanitize_text_field($newInstance['title'] ?? '')];
    }
}
```

`configure()` を定義しない場合は、設定がないことを示す WordPress のメッセージが表示され、保存ボタンは表示されません。

## テンプレートを使用する

[Templating](../templating/README.md)（`wppack/templating`）のレンダラーを `WidgetRegistry` に渡すと、`__invoke()` と `configure()` で `render()` を使用できます。

```php
use WPPack\Component\Widget\WidgetRegistry;

$registry = new WidgetRegistry($templateRenderer); // TemplateRendererInterface の実装
$registry->register(new RecentPostsWidget());
```

```php
use WPPack\Component\Widget\AbstractWidget;
use WPPack\Component\Widget\Attribute\AsWidget;

#[AsWidget(id: 'recent_posts', label: 'Recent Posts', description: 'Display recent posts')]
final class RecentPostsWidget extends AbstractWidget
{
    public function __invoke(array $args, array $instance): string
    {
        return $this->render('widget/recent-posts.html.twig', [
            'args' => $args,
            'posts' => get_posts(['numberposts' => 5]),
        ]);
    }

    public function configure(array $instance): string
    {
        return $this->render('widget/recent-posts-form.html.twig', [
            'instance' => $instance,
        ]);
    }
}
```

`.html.twig` のテンプレートには、[`TwigRenderer`](../templating/twig-templating.md) が必要です。レンダラーを渡していない場合に `render()` を呼び出すと、`\LogicException` がスローされます。

## サイドバーを登録する

`registerSidebar()` には、`register_sidebar()` と同じ配列を渡します。`widgets_init` フックで呼び出します。

```php
$registry->registerSidebar([
    'name' => 'Main Sidebar',
    'id' => 'main-sidebar',
    'description' => 'The primary widget area',
    'before_widget' => '<section id="%1$s" class="widget %2$s">',
    'after_widget' => '</section>',
    'before_title' => '<h3 class="widget-title">',
    'after_title' => '</h3>',
]);
```

## ウィジェットの登録を解除する

`unregister()` には、クラス名を渡します。WordPress コアのウィジェットと、`WidgetRegistry` で登録したウィジェットの両方を解除できます。

```php
$registry->unregister(\WP_Widget_Calendar::class);
```
