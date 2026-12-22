# DashboardWidget コンポーネント

[English](../../../components/dashboard-widget/README.md) | 日本語

**パッケージ:** `wppack/dashboard-widget`
**名前空間:** `WPPack\Component\DashboardWidget\`
**Category:** Admin

WordPress のダッシュボードウィジェット機能（`wp_add_dashboard_widget()`）をアトリビュートベースで登録・管理するコンポーネントです。

## インストール

```bash
composer require wppack/dashboard-widget
```

## 基本コンセプト

### Before（従来の WordPress）

```php
add_action('wp_dashboard_setup', 'add_my_dashboard_widget');

function add_my_dashboard_widget() {
    wp_add_dashboard_widget(
        'my_dashboard_widget',
        'My Widget',
        'my_dashboard_widget_display',
        'my_dashboard_widget_configure'
    );
}

function my_dashboard_widget_display() {
    echo '<p>Total Posts: ' . wp_count_posts()->publish . '</p>';
}

function my_dashboard_widget_configure() {
    if (isset($_POST['submit'])) {
        update_option('my_widget_settings', sanitize_text_field($_POST['setting']));
    }
    $setting = get_option('my_widget_settings', '');
    echo '<input type="text" name="setting" value="' . esc_attr($setting) . '">';
}
```

### After（WPPack）

```php
use WPPack\Component\DashboardWidget\AbstractDashboardWidget;
use WPPack\Component\DashboardWidget\Attribute\AsDashboardWidget;
use WPPack\Component\HttpFoundation\Request;
use WPPack\Component\Role\Attribute\IsGranted;

#[IsGranted('edit_posts')]
#[AsDashboardWidget(
    id: 'my_dashboard_widget',
    label: 'My Widget',
)]
class MyDashboardWidget extends AbstractDashboardWidget
{
    public function __construct(
        private readonly Request $request,
    ) {
        parent::__construct();
    }

    public function __invoke(): string
    {
        return '<p>Total Posts: ' . wp_count_posts()->publish . '</p>';
    }

    public function configure(): string
    {
        if ($this->request->isMethod('POST')) {
            update_option('my_widget_settings', $this->request->request->getString('setting'));
        }
        $setting = get_option('my_widget_settings', '');

        return '<input type="text" name="setting" value="' . esc_attr($setting) . '">';
    }
}
```

`AbstractDashboardWidget` のコンストラクタがアトリビュートを読み取るため、コンストラクタを定義する場合は必ず `parent::__construct()` を呼び出してください。

### AsDashboardWidget アトリビュート

| パラメータ | 型 | デフォルト | 説明 |
|-----------|------|-----------|------|
| `id` | `string` | （必須） | ウィジェット ID |
| `label` | `string` | （必須） | ウィジェットのタイトル |
| `context` | `string` | `'normal'` | 表示する列（`normal` / `side` / `column3` / `column4`） |
| `priority` | `string` | `'core'` | 列内の優先度（`high` / `core` / `default` / `low`） |

`#[IsGranted]`（Role コンポーネント）をクラスに付与すると、条件を満たすユーザーにだけウィジェットが登録されます。複数付与した場合はすべてを満たす必要があります。付与しない場合は、ダッシュボードを表示できるすべてのユーザーに表示されます。

## クイックスタート

### 統計ダッシュボードウィジェット

```php
use WPPack\Component\DashboardWidget\AbstractDashboardWidget;
use WPPack\Component\DashboardWidget\Attribute\AsDashboardWidget;
use WPPack\Component\Role\Attribute\IsGranted;

#[IsGranted('manage_options')]
#[AsDashboardWidget(
    id: 'site_stats_widget',
    label: 'Site Statistics',
    context: 'normal',
    priority: 'high',
)]
class SiteStatsWidget extends AbstractDashboardWidget
{
    public function __invoke(): string
    {
        $postCount = wp_count_posts();
        $commentCount = wp_count_comments();
        $userCount = count_users();

        return sprintf(
            '<ul>'
            . '<li>%s</li>'
            . '<li>%s</li>'
            . '<li>%s</li>'
            . '<li>%s</li>'
            . '</ul>',
            sprintf(__('Published Posts: %d', 'my-plugin'), $postCount->publish),
            sprintf(__('Draft Posts: %d', 'my-plugin'), $postCount->draft),
            sprintf(__('Approved Comments: %d', 'my-plugin'), $commentCount->approved),
            sprintf(__('Total Users: %d', 'my-plugin'), $userCount['total_users']),
        );
    }
}
```

### 依存性注入を使用したウィジェット

```php
use WPPack\Component\Cache\CacheManager;
use WPPack\Component\DashboardWidget\AbstractDashboardWidget;
use WPPack\Component\DashboardWidget\Attribute\AsDashboardWidget;
use WPPack\Component\Role\Attribute\IsGranted;

#[IsGranted('edit_posts')]
#[AsDashboardWidget(
    id: 'recent_activity_widget',
    label: 'Recent Activity',
)]
class RecentActivityWidget extends AbstractDashboardWidget
{
    public function __construct(
        private readonly CacheManager $cache,
    ) {
        parent::__construct();
    }

    public function __invoke(): string
    {
        $recentPosts = $this->cache->get('recent_activity', 'my-plugin');

        if (!is_array($recentPosts)) {
            $recentPosts = get_posts([
                'post_status' => 'publish',
                'posts_per_page' => 5,
                'orderby' => 'modified',
                'order' => 'DESC',
            ]);
            $this->cache->set('recent_activity', $recentPosts, 'my-plugin', 300);
        }

        if (empty($recentPosts)) {
            return '<p>' . __('No recent activity.', 'my-plugin') . '</p>';
        }

        $html = '<ul>';
        foreach ($recentPosts as $post) {
            $html .= sprintf(
                '<li><a href="%s">%s</a> — %s</li>',
                esc_url(get_edit_post_link($post->ID)),
                esc_html($post->post_title),
                esc_html(human_time_diff(strtotime($post->post_modified)))
            );
        }
        $html .= '</ul>';

        return $html;
    }
}
```

### 設定（Configure）コールバック付きウィジェット

`configure()` メソッドを定義すると、WordPress のダッシュボードウィジェット設定パネルが有効になります。`configure()` は引数を取らず `string` を返します。リクエストが必要な場合はコンストラクタで注入します。設定パネルは WordPress の `edit_dashboard` 権限を持つユーザーにだけ表示され、保存時の nonce は WordPress が検証してから `configure()` を呼び出します。

```php
use WPPack\Component\DashboardWidget\AbstractDashboardWidget;
use WPPack\Component\DashboardWidget\Attribute\AsDashboardWidget;
use WPPack\Component\HttpFoundation\Request;
use WPPack\Component\Role\Attribute\IsGranted;

#[IsGranted('manage_options')]
#[AsDashboardWidget(
    id: 'customizable_widget',
    label: 'Customizable Widget',
)]
class CustomizableWidget extends AbstractDashboardWidget
{
    public function __construct(
        private readonly Request $request,
    ) {
        parent::__construct();
    }

    public function __invoke(): string
    {
        $options = get_option('customizable_widget_options', [
            'post_count' => 5,
            'post_type' => 'post',
        ]);

        $posts = get_posts([
            'post_type' => $options['post_type'],
            'posts_per_page' => $options['post_count'],
            'post_status' => 'publish',
        ]);

        $html = '<ul>';
        foreach ($posts as $post) {
            $html .= sprintf(
                '<li><a href="%s">%s</a></li>',
                esc_url(get_permalink($post)),
                esc_html($post->post_title)
            );
        }
        $html .= '</ul>';

        return $html;
    }

    public function configure(): string
    {
        $options = get_option('customizable_widget_options', [
            'post_count' => 5,
            'post_type' => 'post',
        ]);

        if ($this->request->isMethod('POST')) {
            $options['post_count'] = absint($this->request->request->getInt('widget_post_count', 5));
            $options['post_type'] = $this->request->request->getString('widget_post_type', 'post');
            update_option('customizable_widget_options', $options);
        }

        return sprintf(
            '<p><label for="widget_post_count">%s</label> '
            . '<input type="number" id="widget_post_count" name="widget_post_count" value="%s" min="1" max="20"></p>'
            . '<p><label for="widget_post_type">%s</label> '
            . '<input type="text" id="widget_post_type" name="widget_post_type" value="%s"></p>',
            __('Number of posts:', 'my-plugin'),
            esc_attr((string) $options['post_count']),
            __('Post type:', 'my-plugin'),
            esc_attr($options['post_type']),
        );
    }
}
```

#### Templating 連携で configure を実装

`configure()` でも `render()` ショートカットが使えます。

```php
#[IsGranted('manage_options')]
#[AsDashboardWidget(id: 'templated_config_widget', label: 'Templated Config Widget')]
class TemplatedConfigWidget extends AbstractDashboardWidget
{
    public function __construct(
        private readonly Request $request,
    ) {
        parent::__construct();
    }

    public function __invoke(): string
    {
        return $this->render('dashboard/widget.html.twig');
    }

    public function configure(): string
    {
        if ($this->request->isMethod('POST')) {
            update_option('my_widget_setting', $this->request->request->getString('setting'));
        }

        return $this->render('dashboard/widget_configure.html.twig', [
            'setting' => get_option('my_widget_setting', ''),
        ]);
    }
}
```

### Templating 連携

`DashboardWidgetRegistry` に `TemplateRendererInterface` を渡すと、登録時に各ウィジェットへ自動注入されます。`render()` ショートカットメソッドで `__invoke()` 内から簡潔にテンプレートを呼び出せます。レンダラーが注入されていない状態で `render()` を呼ぶと `\LogicException` がスローされます。

```php
use WPPack\Component\DashboardWidget\DashboardWidgetRegistry;

// Registry に TemplateRendererInterface を渡す
$registry = new DashboardWidgetRegistry($renderer);
$registry->register(new StatsWidget());
```

```php
#[AsDashboardWidget(id: 'stats_widget', label: 'Stats')]
class StatsWidget extends AbstractDashboardWidget
{
    // render() ショートカットを使用
    public function __invoke(): string
    {
        return $this->render('dashboard/stats.html.twig', [
            'post_count' => wp_count_posts()->publish,
        ]);
    }
}
```

DI コンテナで直接 `TemplateRendererInterface` を注入する場合は、コンストラクタインジェクションも引き続き利用できます。

```php
#[AsDashboardWidget(id: 'stats_widget', label: 'Stats')]
class StatsWidget extends AbstractDashboardWidget
{
    public function __construct(
        private readonly TemplateRendererInterface $renderer,
    ) {
        parent::__construct();
    }

    public function __invoke(): string
    {
        return $this->renderer->render('dashboard/stats.html.twig', [
            'post_count' => wp_count_posts()->publish,
        ]);
    }
}
```

## Named Hook アトリビュート

→ [Hook コンポーネントのドキュメント](../hook/dashboard-widget.md) を参照してください。

## ウィジェット登録

ウィジェットは自動検出されません。`wp_dashboard_setup` フック（ネットワーク管理画面のダッシュボードでは `wp_network_dashboard_setup`）で `DashboardWidgetRegistry` に登録します。

```php
use WPPack\Component\Cache\CacheManager;
use WPPack\Component\DashboardWidget\DashboardWidgetRegistry;
use WPPack\Component\HttpFoundation\Request;

add_action('wp_dashboard_setup', function (): void {
    $registry = new DashboardWidgetRegistry();

    $registry->register(new SiteStatsWidget());
    $registry->register(new RecentActivityWidget(new CacheManager()));
    $registry->register(new CustomizableWidget(Request::createFromGlobals()));
});
```

`unregister(string $widgetId)` は、サイトのダッシュボードの `normal` 列にあるウィジェットを削除します。ほかの列のウィジェットは削除されません。

```php
$registry->unregister('dashboard_right_now');
```

DI コンテナを使う場合は、ウィジェットと `DashboardWidgetRegistry` をサービスとして登録し、同じフックの中でコンテナから取得します。Kernel を使うと `Request` は自動で登録されます。

## このコンポーネントの使用場面

**最適な用途：**
- プラグインの統計情報をダッシュボードに表示
- 管理者向けの概要情報の提供
- 設定可能なダッシュボードウィジェットの作成

**代替を検討すべき場合：**
- ダッシュボードウィジェットが不要な場合
- 複雑な UI が必要な場合（管理画面ページを使用）

## 主要クラス

| クラス | 説明 |
|-------|------|
| `AbstractDashboardWidget` | ダッシュボードウィジェットの基底クラス |
| `DashboardWidgetRegistry` | ウィジェットの登録・削除 |
| `Attribute\AsDashboardWidget` | ウィジェット登録アトリビュート |

## プラグイン / テーマでの配置

プラグインやテーマでダッシュボードウィジェットを作成する場合、以下のディレクトリ構成を推奨します。

```
src/
└── DashboardWidget/
    ├── SiteStatsWidget.php
    ├── RecentActivityWidget.php
    └── QuickActionsWidget.php
```

> 詳細は[プラグイン開発ガイド](../../guides/plugin-development.md)、[テーマ開発ガイド](../../guides/theme-development.md)を参照してください。

## 依存関係

### 必須
- **Role コンポーネント** (`wppack/role`) — `#[IsGranted]` による権限チェック
- **HttpFoundation コンポーネント** (`wppack/http-foundation`) — `Request`

### 推奨
- **Templating コンポーネント** (`wppack/templating`) — `render()` によるテンプレートレンダリング
- **DependencyInjection コンポーネント** — サービス注入用
