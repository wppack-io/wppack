# DashboardWidget

English | [日本語](../../ja/components/dashboard-widget/README.md)

Defines dashboard widgets as classes and registers them with WordPress.

## Where to start

| Goal | Page |
|---|---|
| Define and register a widget | [Create your first widget](#create-your-first-widget) on this page |
| Set where and to whom the widget is shown | [Widget settings](#widget-settings) on this page |
| Add a settings form to a widget | [Add a settings form](#add-a-settings-form) on this page |
| Generate the HTML with a template | [Use templates](#use-templates) on this page |
| Remove a widget of WordPress | [Remove a widget](#remove-a-widget) on this page |
| Use the dashboard hooks | [DashboardWidget named hook attributes](../hook/dashboard-widget.md) |

## Installation

```bash
composer require wppack/dashboard-widget
```

## Create your first widget

### 1. Define the class

Extend `AbstractDashboardWidget` and set the ID and the title with `#[AsDashboardWidget]`. `__invoke()` returns the HTML of the widget.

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

In a plugin, we recommend `src/DashboardWidget/` for the widget classes ([plugin development guide](../../guides/plugin-development.md)).

### 2. Register the widget

Register it with `DashboardWidgetRegistry` on the `wp_dashboard_setup` hook. For the dashboard of the network admin, use the `wp_network_dashboard_setup` hook.

```php
use WPPack\Component\DashboardWidget\DashboardWidgetRegistry;

add_action('wp_dashboard_setup', static function (): void {
    $registry = new DashboardWidgetRegistry();
    $registry->register(new SiteStatsWidget());
});
```

Widgets are not discovered automatically. With a DI container, register the widgets and `DashboardWidgetRegistry` as services, and get them from the container in the same hook.

## Widget settings

| Argument of `#[AsDashboardWidget]` | Default | Description |
|---|---|---|
| `id` | (required) | The ID of the widget |
| `label` | (required) | The title of the widget |
| `context` | `'normal'` | The column (`normal`, `side`, `column3`, `column4`) |
| `priority` | `'core'` | The priority within the column (`high`, `core`, `default`, `low`) |

Creating an instance of a class without `#[AsDashboardWidget]` throws a `\LogicException`.

With the `#[IsGranted]` attribute of [Role](../role/README.md), only users who meet the condition see the widget. If there are several, all of them must be met. Without it, everyone who can open the dashboard sees the widget.

## Inject services

Receive services in the constructor. If you define a constructor, call `parent::__construct()`: the parent constructor reads the values of `#[AsDashboardWidget]`.

This example caches a list of posts for 5 minutes with [Cache](../cache/README.md) (`wppack/cache`).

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

## Add a settings form

If you define `configure()`, the widget gets a link to its settings form. The method is called both to display and to save the form, and returns the HTML of the form fields.

Read the submitted values from the `Request` of [HttpFoundation](../http-foundation/README.md). With [Kernel](../kernel/README.md), `Request` is registered as a service automatically.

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

Only users with the `edit_dashboard` capability see the settings form. When it is saved, WordPress verifies the nonce before it calls `configure()`.

## Use templates

If you pass a renderer of [Templating](../templating/README.md) (`wppack/templating`) to `DashboardWidgetRegistry`, `__invoke()` and `configure()` can use `render()`.

```php
use WPPack\Component\DashboardWidget\DashboardWidgetRegistry;

$registry = new DashboardWidgetRegistry($renderer); // An implementation of TemplateRendererInterface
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

Calling `render()` without a renderer throws a `\LogicException`. You can also receive `TemplateRendererInterface` in the constructor, like any other service.

## Remove a widget

`unregister()` removes the widget with the given ID from every column of the site dashboard. Call it on the `wp_dashboard_setup` hook.

```php
$registry->unregister('dashboard_right_now');
```
