# Widget

English | [日本語](../../ja/components/widget/README.md)

Defines widgets as classes and registers them with WordPress. Registered widgets appear under "Appearance > Widgets" and also work in the widget areas of the block editor.

## Where to start

| Goal | Page |
|---|---|
| Define and register a widget | [Create your first widget](#create-your-first-widget) on this page |
| Add a settings form to a widget | [Add a settings form](#add-a-settings-form) on this page |
| Generate the HTML with a template | [Use templates](#use-templates) on this page |
| Register a sidebar, unregister a widget | [Register a sidebar](#register-a-sidebar) and [Unregister a widget](#unregister-a-widget) on this page |
| Use the widget hooks | [Widget named hook attributes](../hook/widget.md) |

## Installation

```bash
composer require wppack/widget
```

## Create your first widget

### 1. Define the class

Extend `AbstractWidget` and set the ID and the name with `#[AsWidget]`. `__invoke()` returns the HTML of the widget.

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

| Argument of `#[AsWidget]` | Default | Description |
|---|---|---|
| `id` | (required) | The ID of the widget |
| `label` | (required) | The name shown in the admin |
| `description` | `''` | The description shown in the admin |

Creating an instance of a class without `#[AsWidget]` throws a `\LogicException`.

### 2. Register it with WordPress

Register it with `WidgetRegistry` on the `widgets_init` hook.

```php
use WPPack\Component\Widget\WidgetRegistry;

add_action('widgets_init', static function (): void {
    $registry = new WidgetRegistry();
    $registry->register(new RecentPostsWidget());
});
```

## Add a settings form

If you define `configure()`, its return value is shown as the settings form of the widget. Sanitize the values in `update()` before they are saved. Without `update()`, the input is saved as it is.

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

Without `configure()`, WordPress shows a message that the widget has no options, and no save button.

## Use templates

If you pass a renderer of [Templating](../templating/README.md) (`wppack/templating`) to `WidgetRegistry`, `__invoke()` and `configure()` can use `render()`.

```php
use WPPack\Component\Widget\WidgetRegistry;

$registry = new WidgetRegistry($templateRenderer); // An implementation of TemplateRendererInterface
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

`.html.twig` templates need the [`TwigRenderer`](../templating/twig-templating.md). Calling `render()` without a renderer throws a `\LogicException`.

## Register a sidebar

`registerSidebar()` takes the same array as `register_sidebar()`. Call it on the `widgets_init` hook.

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

## Unregister a widget

`unregister()` takes the class name. It works for the widgets of WordPress core as well as those registered with `WidgetRegistry`.

```php
$registry->unregister(\WP_Widget_Calendar::class);
```
