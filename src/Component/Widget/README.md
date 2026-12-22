# WPPack Widget

[![codecov](https://img.shields.io/codecov/c/github/wppack-io/wppack?component=widget)](https://codecov.io/github/wppack-io/wppack)

A WordPress widget system component. Provides widget definitions via `AbstractWidget` + `#[AsWidget]` attributes, along with Named Hook Attributes.

## Installation

```bash
composer require wppack/widget
```

## Usage

### Widget Definition

```php
use WPPack\Component\Widget\AbstractWidget;
use WPPack\Component\Widget\Attribute\AsWidget;

#[AsWidget(id: 'recent_posts', label: 'Recent Posts', description: 'Display recent posts')]
class RecentPostsWidget extends AbstractWidget
{
    public function __invoke(array $args, array $instance): string
    {
        return $args['before_widget'] . '<p>Hello</p>' . $args['after_widget'];
    }

    // Optional — form() automatically echoes the return value
    public function configure(array $instance): string
    {
        return '<input type="text" name="title">';
    }
}
```

### Templating Support

```php
#[AsWidget(id: 'recent_posts', label: 'Recent Posts', description: 'Display recent posts')]
class RecentPostsWidget extends AbstractWidget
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

### DI Parameter Injection

```php
use WPPack\Component\HttpFoundation\Request;
use WPPack\Component\Security\Attribute\CurrentUser;

#[AsWidget(id: 'user_greeting', label: 'User Greeting')]
class UserGreetingWidget extends AbstractWidget
{
    public function __invoke(array $args, array $instance, Request $request, #[CurrentUser] \WP_User $user): string
    {
        return sprintf('<p>Hello, %s!</p>', esc_html($user->display_name));
    }
}
```

### WidgetRegistry

```php
use WPPack\Component\HttpFoundation\ArgumentResolver;
use WPPack\Component\HttpFoundation\RequestValueResolver;
use WPPack\Component\Widget\WidgetRegistry;

$registry = new WidgetRegistry(
    renderer: $templateRenderer,      // optional
    argumentResolver: new ArgumentResolver([  // optional
        new RequestValueResolver($request),
    ]),
);

$registry->register(new RecentPostsWidget());
$registry->unregister(RecentPostsWidget::class);
$registry->registerSidebar([
    'name' => 'Main Sidebar',
    'id' => 'main-sidebar',
    'before_widget' => '<section id="%1$s" class="widget %2$s">',
    'after_widget' => '</section>',
    'before_title' => '<h3 class="widget-title">',
    'after_title' => '</h3>',
]);
```

### Named Hook Attributes

```php
use WPPack\Component\Hook\Attribute\Widget\Action\WidgetsInitAction;
use WPPack\Component\Hook\Attribute\Widget\Filter\WidgetTitleFilter;

final class WidgetHooks
{
    #[WidgetsInitAction]
    public function registerWidgets(): void
    {
        // Register widgets
    }

    #[WidgetTitleFilter(priority: 5)]
    public function filterTitle(string $title): string
    {
        return $title;
    }
}
```

**Action Attributes:**
- `#[WidgetsInitAction]` — `widgets_init`
- `#[DynamicSidebarBeforeAction]` — `dynamic_sidebar_before`
- `#[DynamicSidebarAfterAction]` — `dynamic_sidebar_after`

**Filter Attributes:**
- `#[DynamicSidebarHasWidgetsFilter]` — `dynamic_sidebar_has_widgets`
- `#[DynamicSidebarParamsFilter]` — `dynamic_sidebar_params`
- `#[RegisterSidebarFilter]` — `register_sidebar`
- `#[WidgetAreaPreviewFilter]` — `widget_area_preview`
- `#[WidgetContentFilter]` — `widget_content`
- `#[WidgetDisplayCallbackFilter]` — `widget_display_callback`
- `#[WidgetFormCallbackFilter]` — `widget_form_callback`
- `#[WidgetTextFilter]` — `widget_text`
- `#[WidgetTitleFilter]` — `widget_title`
- `#[WidgetUpdateCallbackFilter]` — `widget_update_callback`
- `#[WidgetsPrefetchingFilter]` — `widgets_prefetching`

## Documentation

See [docs/ja/components/widget/](../../../docs/ja/components/widget/) (Japanese) for full documentation.

## License

MIT
