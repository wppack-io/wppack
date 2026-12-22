# Widget コンポーネント

[English](../../../components/widget/README.md) | 日本語

**パッケージ:** `wppack/widget`
**名前空間:** `WPPack\Component\Widget\`
**Category:** Presentation

`AbstractWidget` と `#[AsWidget]` アトリビュートで WordPress のウィジェットを定義し、`WidgetRegistry` で登録するためのコンポーネントです。ウィジェット API のフック用の Named Hook アトリビュートは Hook コンポーネントが提供します。

## インストール

```bash
composer require wppack/widget
```

## 基本コンセプト

### Before（従来の WordPress）

```php
class My_Widget extends WP_Widget {
    function __construct() {
        parent::__construct('my_widget', 'My Widget');
    }

    function widget($args, $instance) {
        echo $args['before_widget'];
        echo $args['before_title'] . $instance['title'] . $args['after_title'];
        // Manual rendering...
        echo $args['after_widget'];
    }

    function form($instance) {
        // Manual form HTML...
    }

    function update($new_instance, $old_instance) {
        // Manual sanitization...
    }
}

add_action('widgets_init', function() {
    register_widget('My_Widget');
});
```

### After（WPPack）

```php
use WPPack\Component\Widget\AbstractWidget;
use WPPack\Component\Widget\Attribute\AsWidget;

#[AsWidget(
    id: 'recent_posts',
    label: 'Recent Posts',
    description: 'Display your most recent posts'
)]
class RecentPostsWidget extends AbstractWidget
{
    public function __invoke(array $args, array $instance): string
    {
        $posts = get_posts(['numberposts' => 5]);

        $html = $args['before_widget'];
        $html .= $args['before_title'] . 'Recent Posts' . $args['after_title'];

        $html .= '<ul>';
        foreach ($posts as $post) {
            $html .= sprintf('<li><a href="%s">%s</a></li>', esc_url(get_permalink($post)), esc_html($post->post_title));
        }
        $html .= '</ul>';

        $html .= $args['after_widget'];
        return $html;
    }
}
```

## コアクラス

### AbstractWidget

`WP_Widget` を拡張する抽象基底クラスです。`#[AsWidget]` アトリビュートからメタデータ（id / label / description）を自動解決し、`parent::__construct()` に渡します。

サブクラスは `__invoke(array $args, array $instance): string` を実装してウィジェット出力を返します。`widget()` メソッドが WordPress コールバックとして `__invoke()` を呼び出し、戻り値を echo します。

```php
use WPPack\Component\Widget\AbstractWidget;
use WPPack\Component\Widget\Attribute\AsWidget;

#[AsWidget(id: 'social_links', label: 'Social Links', description: 'Social media links')]
class SocialLinksWidget extends AbstractWidget
{
    public function __invoke(array $args, array $instance): string
    {
        return $args['before_widget'] . '<ul class="social-links">...</ul>' . $args['after_widget'];
    }

    // update() はオプション — デフォルト実装は $newInstance をそのまま返す
    public function update($newInstance, $oldInstance): array
    {
        return ['title' => sanitize_text_field($newInstance['title'] ?? '')];
    }
}
```

`#[AsWidget]` アトリビュートなしでインスタンス化すると `LogicException` がスローされます。

### configure() パターン（フォーム設定）

サブクラスでオプショナルな `configure(array $instance): string` メソッドを定義すると、`form()` がその戻り値を自動的に echo します。`configure()` を定義しない場合は `WP_Widget::form()` に委譲し、「設定オプションがない」旨のメッセージが表示され、保存ボタンは表示されません。

```php
#[AsWidget(id: 'social_links', label: 'Social Links', description: 'Social media links')]
class SocialLinksWidget extends AbstractWidget
{
    public function __invoke(array $args, array $instance): string
    {
        return $args['before_widget'] . '<ul class="social-links">...</ul>' . $args['after_widget'];
    }

    // オプショナル — 定義すると form() が自動的に echo する
    public function configure(array $instance): string
    {
        $title = $instance['title'] ?? '';
        return sprintf('<input type="text" name="%s" value="%s">', $this->get_field_name('title'), esc_attr($title));
    }
}
```

### Templating サポート

`wppack/templating` をインストールすると、`render()` メソッドでテンプレートエンジンに委譲できます。`__invoke()` と `configure()` の両方で利用可能です。

```php
#[AsWidget(id: 'recent_posts', label: 'Recent Posts', description: 'Display recent posts')]
class RecentPostsWidget extends AbstractWidget
{
    public function __invoke(array $args, array $instance): string
    {
        $posts = get_posts(['numberposts' => 5]);
        return $this->render('widget/recent-posts.html.twig', [
            'args' => $args,
            'posts' => $posts,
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

`.html.twig` テンプレートには [Twig ブリッジ](../templating/twig-templating.md)の `TwigRenderer` が必要です。`TemplateRendererInterface` が設定されていない状態で `render()` を呼ぶと `LogicException` がスローされます。

### WidgetRegistry

WordPress のウィジェット・サイドバー登録関数をラップするサービスクラスです。DI コンテナから注入できます。`register()` は `AbstractWidget` インスタンスを受け取り、`TemplateRendererInterface` を自動注入します。登録は `widgets_init` フックで行います。

```php
use WPPack\Component\Widget\WidgetRegistry;

$registry = new WidgetRegistry(
    renderer: $templateRenderer,      // TemplateRendererInterface（省略可）
);

// ウィジェット登録（インスタンス）
$registry->register(new RecentPostsWidget());
$registry->register(new SocialLinksWidget());

// クラス名で登録されたウィジェット（コアのウィジェットなど）の登録解除
$registry->unregister(\WP_Widget_Calendar::class);

// サイドバー登録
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

`unregister()` はクラス名で `unregister_widget()` を呼び出します。WordPress はインスタンスで登録されたウィジェットをクラス名では管理しないため、`WidgetRegistry::register()` で登録したウィジェットは解除できません。

## Hook アトリビュート

→ 詳細は [Hook コンポーネント — Widget](../hook/widget.md) を参照してください。

## クラスリファレンス

| クラス | 説明 |
|-------|------|
| `AbstractWidget` | `WP_Widget` 抽象ラッパー。`__invoke()` でウィジェット出力、`configure()` でフォーム設定、`render()` で Templating 委譲 |
| `WidgetRegistry` | ウィジェット/サイドバー登録サービス。Templating 対応 |
| `Attribute\AsWidget` | クラスレベルアトリビュート（id / label / description） |

## WordPress 統合

- ウィジェットは通常通り **外観 > ウィジェット** に表示されます
- **ブロックエディタのウィジェットエリア** と互換性があります
- すべての **ウィジェット対応テーマ** で動作します
- **WordPress ウィジェット API** との互換性を維持します

## プラグイン / テーマでの配置

プラグインやテーマでウィジェットクラスを作成する場合、以下のディレクトリ構成を推奨します。

```
src/
└── Widget/
    ├── RecentPostsWidget.php
    ├── SocialLinksWidget.php
    └── NewsletterWidget.php
```

> 詳細は[プラグイン開発ガイド](../../guides/plugin-development.md)、[テーマ開発ガイド](../../guides/theme-development.md)を参照してください。

## 依存関係

### 推奨（suggest）
- **wppack/templating** — `render()` によるテンプレートレンダリング

### その他
- **Hook コンポーネント** — Named Hook アトリビュート用
- **Cache コンポーネント** — パフォーマンス最適化用
- **Option コンポーネント** — 拡張設定ストレージ用
