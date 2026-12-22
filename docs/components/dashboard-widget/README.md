# DashboardWidget component

English | [日本語](../../ja/components/dashboard-widget/README.md)

**Package:** `wppack/dashboard-widget`
**Namespace:** `WPPack\Component\DashboardWidget\`
**Category:** Admin

An attribute-based component for registering and managing WordPress dashboard widgets (`wp_add_dashboard_widget()`).

## Installation

```bash
composer require wppack/dashboard-widget
```

## Basic concepts

### Before (traditional WordPress)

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

### After (WPPack)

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

The constructor of `AbstractDashboardWidget` reads the attribute, so if you define a constructor, always call `parent::__construct()`.

### AsDashboardWidget attribute

| Parameter | Type | Default | Description |
|-----------|------|-----------|------|
| `id` | `string` | (required) | Widget ID |
| `label` | `string` | (required) | Widget title |
| `context` | `string` | `'normal'` | Column to show the widget in (`normal` / `side` / `column3` / `column4`) |
| `priority` | `string` | `'core'` | Priority within the column (`high` / `core` / `default` / `low`) |

Add `#[IsGranted]` (Role component) to the class to register the widget only for users who meet the condition. If there are several, all of them must be met. Without it, the widget is shown to every user who can view the dashboard.

## Quick start

### Statistics dashboard widget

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

### Widget with dependency injection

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

### Widget with a configure callback

Define a `configure()` method to enable the WordPress settings panel of the dashboard widget. `configure()` takes no arguments and returns a `string`. If you need the request, inject it through the constructor. The settings panel is shown only to users with the WordPress `edit_dashboard` capability, and on save WordPress verifies the nonce before it calls `configure()`.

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

#### Implementing configure with Templating

The `render()` shortcut also works in `configure()`.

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

### Templating integration

Pass a `TemplateRendererInterface` to `DashboardWidgetRegistry` and it is injected into each widget on registration. The `render()` shortcut method then renders a template from `__invoke()`. Calling `render()` when no renderer is injected throws `\LogicException`.

```php
use WPPack\Component\DashboardWidget\DashboardWidgetRegistry;

// Pass a TemplateRendererInterface to the registry
$registry = new DashboardWidgetRegistry($renderer);
$registry->register(new StatsWidget());
```

```php
#[AsDashboardWidget(id: 'stats_widget', label: 'Stats')]
class StatsWidget extends AbstractDashboardWidget
{
    // Use the render() shortcut
    public function __invoke(): string
    {
        return $this->render('dashboard/stats.html.twig', [
            'post_count' => wp_count_posts()->publish,
        ]);
    }
}
```

You can also use constructor injection to inject `TemplateRendererInterface` directly from the DI container.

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

## Named Hook attributes

→ See the [Hook component documentation](../hook/dashboard-widget.md).

## Registering widgets

Widgets are not discovered automatically. Register them in `DashboardWidgetRegistry` on the `wp_dashboard_setup` hook (`wp_network_dashboard_setup` for the network admin dashboard).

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

`unregister(string $widgetId)` removes a widget from the `normal` column of the site dashboard. Widgets in other columns are not removed.

```php
$registry->unregister('dashboard_right_now');
```

With the DI container, register the widgets and `DashboardWidgetRegistry` as services, and get them from the container inside the same hook. The Kernel registers `Request` automatically.

## When to use this component

**Good fit:**
- Showing plugin statistics on the dashboard
- Giving administrators an overview
- Creating configurable dashboard widgets

**Consider an alternative:**
- You do not need dashboard widgets
- You need a complex UI (use an admin page)

## Main classes

| Class | Description |
|-------|------|
| `AbstractDashboardWidget` | Base class for dashboard widgets |
| `DashboardWidgetRegistry` | Registers and removes widgets |
| `Attribute\AsDashboardWidget` | Widget registration attribute |

## Placement in plugins and themes

When you create dashboard widgets in a plugin or theme, we recommend this directory structure.

```
src/
└── DashboardWidget/
    ├── SiteStatsWidget.php
    ├── RecentActivityWidget.php
    └── QuickActionsWidget.php
```

> See the [plugin development guide](../../guides/plugin-development.md) and the [theme development guide](../../guides/theme-development.md) for details.

## Dependencies

### Required
- **Role component** (`wppack/role`) — capability checks with `#[IsGranted]`
- **HttpFoundation component** (`wppack/http-foundation`) — `Request`

### Recommended
- **Templating component** (`wppack/templating`) — template rendering with `render()`
- **DependencyInjection component** — for injecting services
