# WPPack Widget

[![codecov](https://img.shields.io/codecov/c/github/wppack-io/wppack?component=widget)](https://codecov.io/github/wppack-io/wppack)

Widget system for WordPress. Provides widget definitions via `AbstractWidget` and the `#[AsWidget]` attribute.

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
        return sprintf(
            '<input type="text" name="%s" value="%s">',
            $this->get_field_name('title'),
            esc_attr($instance['title'] ?? ''),
        );
    }
}
```

### Templating Support

`render()` requires a `TemplateRendererInterface` (`wppack/templating`), passed through `WidgetRegistry`:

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

### WidgetRegistry

```php
use WPPack\Component\Widget\WidgetRegistry;

add_action('widgets_init', function () use ($templateRenderer): void {
    $registry = new WidgetRegistry(
        renderer: $templateRenderer, // optional
    );

    $registry->register(new RecentPostsWidget());
    $registry->unregister(\WP_Widget_Calendar::class); // Widgets registered by class name
    $registry->registerSidebar([
        'name' => 'Main Sidebar',
        'id' => 'main-sidebar',
        'before_widget' => '<section id="%1$s" class="widget %2$s">',
        'after_widget' => '</section>',
    ]);
});
```

### Named Hook Attributes

Provided by `wppack/hook`:

```php
use WPPack\Component\Hook\Attribute\Widget\Filter\WidgetTitleFilter;

final class WidgetHooks
{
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
- `#[WidgetDisplayCallbackFilter]` — `widget_display_callback`
- `#[WidgetFormCallbackFilter]` — `widget_form_callback`
- `#[WidgetTextFilter]` — `widget_text`
- `#[WidgetTitleFilter]` — `widget_title`
- `#[WidgetUpdateCallbackFilter]` — `widget_update_callback`

## Documentation

See [docs/components/widget/](../../../docs/components/widget/) for full documentation.

## License

MIT
