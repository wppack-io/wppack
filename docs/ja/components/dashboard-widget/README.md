# DashboardWidget

[English](../../../components/dashboard-widget/README.md) | 日本語

ダッシュボードのウィジェットをクラスとして定義し、WordPress に登録するコンポーネントです。

## 目的別の案内

| 目的 | ページ |
|---|---|
| ウィジェットを定義し、登録する | このページの[最初のウィジェットを作成する](#最初のウィジェットを作成する) |
| 表示する位置とユーザーを指定する | このページの[ウィジェットの設定](#ウィジェットの設定) |
| ウィジェットに設定フォームを追加する | このページの[設定フォームを追加する](#設定フォームを追加する) |
| テンプレートで HTML を生成する | このページの[テンプレートを使用する](#テンプレートを使用する) |
| WordPress のウィジェットを削除する | このページの[ウィジェットを削除する](#ウィジェットを削除する) |
| ダッシュボードのフックを使用する | [DashboardWidget Named Hook アトリビュート](../hook/dashboard-widget.md) |

## インストール

```bash
composer require wppack/dashboard-widget
```

## 最初のウィジェットを作成する

### 1. クラスを定義する

`AbstractDashboardWidget` を継承し、`#[AsDashboardWidget]` で ID とタイトルを指定します。`__invoke()` は、ウィジェットの HTML を返します。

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
final class SiteStatsWidget extends AbstractDashboardWidget
{
    public function __invoke(): string
    {
        return sprintf(
            '<ul><li>%s</li><li>%s</li><li>%s</li></ul>',
            sprintf(__('Published Posts: %d', 'my-plugin'), wp_count_posts()->publish),
            sprintf(__('Approved Comments: %d', 'my-plugin'), wp_count_comments()->approved),
            sprintf(__('Total Users: %d', 'my-plugin'), count_users()['total_users']),
        );
    }
}
```

プラグインでは、ウィジェットのクラスを `src/DashboardWidget/` に配置することを推奨します（[プラグイン開発ガイド](../../guides/plugin-development.md)）。

### 2. ウィジェットを登録する

`wp_dashboard_setup` フックで、`DashboardWidgetRegistry` に登録します。ネットワーク管理画面のダッシュボードでは、`wp_network_dashboard_setup` フックを使用します。

```php
use WPPack\Component\DashboardWidget\DashboardWidgetRegistry;

add_action('wp_dashboard_setup', static function (): void {
    $registry = new DashboardWidgetRegistry();
    $registry->register(new SiteStatsWidget());
});
```

ウィジェットは自動的には検出されません。DI コンテナを使用する場合は、ウィジェットと `DashboardWidgetRegistry` をサービスとして登録し、同じフックの中でコンテナから取得します。

## ウィジェットの設定

| `#[AsDashboardWidget]` の引数 | デフォルト | 説明 |
|---|---|---|
| `id` | （必須） | ウィジェットの ID |
| `label` | （必須） | ウィジェットのタイトル |
| `context` | `'normal'` | 表示する列（`normal`、`side`、`column3`、`column4`） |
| `priority` | `'core'` | 列内の優先度（`high`、`core`、`default`、`low`） |

`#[AsDashboardWidget]` がないクラスのインスタンスを作成すると、`\LogicException` がスローされます。

[Role](../role/README.md) の `#[IsGranted]` を付けると、条件を満たすユーザーにだけウィジェットが表示されます。複数指定した場合は、すべての条件を満たす必要があります。指定しない場合は、ダッシュボードを表示できるすべてのユーザーに表示されます。

## サービスを注入する

サービスは、コンストラクタで受け取ります。コンストラクタを定義する場合は、`parent::__construct()` を呼び出してください。`#[AsDashboardWidget]` の値は、親クラスのコンストラクタで読み取られます。

次の例では、[Cache](../cache/README.md)（`wppack/cache`）で投稿の一覧を 5 分間キャッシュします。

```php
use WPPack\Component\Cache\CacheManager;
use WPPack\Component\DashboardWidget\AbstractDashboardWidget;
use WPPack\Component\DashboardWidget\Attribute\AsDashboardWidget;
use WPPack\Component\Role\Attribute\IsGranted;

#[IsGranted('edit_posts')]
#[AsDashboardWidget(id: 'recent_activity_widget', label: 'Recent Activity')]
final class RecentActivityWidget extends AbstractDashboardWidget
{
    public function __construct(
        private readonly CacheManager $cache,
    ) {
        parent::__construct();
    }

    public function __invoke(): string
    {
        $posts = $this->cache->get('recent_activity', 'my-plugin');

        if (!is_array($posts)) {
            $posts = get_posts([
                'post_status' => 'publish',
                'posts_per_page' => 5,
                'orderby' => 'modified',
                'order' => 'DESC',
            ]);
            $this->cache->set('recent_activity', $posts, 'my-plugin', 300);
        }

        if ($posts === []) {
            return '<p>' . esc_html__('No recent activity.', 'my-plugin') . '</p>';
        }

        $html = '<ul>';
        foreach ($posts as $post) {
            $html .= sprintf(
                '<li><a href="%s">%s</a> (%s)</li>',
                esc_url(get_edit_post_link($post->ID) ?? ''),
                esc_html($post->post_title),
                esc_html(human_time_diff(strtotime($post->post_modified_gmt))),
            );
        }

        return $html . '</ul>';
    }
}
```

## 設定フォームを追加する

`configure()` を定義すると、ウィジェットに設定フォームを表示するリンクが追加されます。フォームの表示と保存の両方で呼び出され、フォームの入力欄の HTML を返します。

送信された値は、[HttpFoundation](../http-foundation/README.md) の `Request` で取得します。[Kernel](../kernel/README.md) を使用する場合、`Request` は自動的にサービスとして登録されます。

```php
use WPPack\Component\DashboardWidget\AbstractDashboardWidget;
use WPPack\Component\DashboardWidget\Attribute\AsDashboardWidget;
use WPPack\Component\HttpFoundation\Request;

#[AsDashboardWidget(id: 'latest_posts_widget', label: 'Latest Posts')]
final class LatestPostsWidget extends AbstractDashboardWidget
{
    public function __construct(
        private readonly Request $request,
    ) {
        parent::__construct();
    }

    public function __invoke(): string
    {
        $posts = get_posts([
            'post_status' => 'publish',
            'posts_per_page' => (int) get_option('latest_posts_widget_count', 5),
        ]);

        $html = '<ul>';
        foreach ($posts as $post) {
            $html .= sprintf(
                '<li><a href="%s">%s</a></li>',
                esc_url(get_permalink($post)),
                esc_html($post->post_title),
            );
        }

        return $html . '</ul>';
    }

    public function configure(): string
    {
        if ($this->request->isMethod('POST')) {
            update_option('latest_posts_widget_count', absint($this->request->request->getInt('widget_post_count', 5)));
        }

        return sprintf(
            '<p><label for="widget_post_count">%s</label> '
            . '<input type="number" id="widget_post_count" name="widget_post_count" value="%d" min="1" max="20"></p>',
            esc_html__('Number of posts:', 'my-plugin'),
            (int) get_option('latest_posts_widget_count', 5),
        );
    }
}
```

設定フォームは、`edit_dashboard` 権限を持つユーザーにだけ表示されます。保存時の nonce は、`configure()` を呼び出す前に WordPress が検証します。

## テンプレートを使用する

[Templating](../templating/README.md)（`wppack/templating`）のレンダラーを `DashboardWidgetRegistry` に渡すと、`__invoke()` と `configure()` で `render()` を使用できます。

```php
use WPPack\Component\DashboardWidget\DashboardWidgetRegistry;

$registry = new DashboardWidgetRegistry($renderer); // TemplateRendererInterface の実装
$registry->register(new StatsWidget());
```

```php
use WPPack\Component\DashboardWidget\AbstractDashboardWidget;
use WPPack\Component\DashboardWidget\Attribute\AsDashboardWidget;

#[AsDashboardWidget(id: 'stats_widget', label: 'Stats')]
final class StatsWidget extends AbstractDashboardWidget
{
    public function __invoke(): string
    {
        return $this->render('dashboard/stats.html.twig', [
            'post_count' => wp_count_posts()->publish,
        ]);
    }
}
```

レンダラーを渡していない場合に `render()` を呼び出すと、`\LogicException` がスローされます。`TemplateRendererInterface` を、ほかのサービスと同じようにコンストラクタで受け取ることもできます。

## ウィジェットを削除する

`unregister()` は、指定した ID のウィジェットを、サイトのダッシュボードのすべての列から削除します。`wp_dashboard_setup` フックで呼び出します。

```php
$registry->unregister('dashboard_right_now');
```
