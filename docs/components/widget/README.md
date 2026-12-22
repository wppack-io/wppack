# Widget component

English | [日本語](../../ja/components/widget/README.md)

**Package:** `wppack/widget`
**Namespace:** `WPPack\Component\Widget\`
**Category:** Presentation

This component defines WordPress widgets with `AbstractWidget` and the `#[AsWidget]` attribute, and registers them with `WidgetRegistry`. The Named Hook attributes for the Widgets API hooks are provided by the Hook component.

## Installation

```bash
composer require wppack/widget
```

## Basic concepts

### Before (traditional WordPress)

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

### After (WPPack)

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

## Core classes

### AbstractWidget

An abstract base class that extends `WP_Widget`. It resolves the metadata (id / label / description) from the `#[AsWidget]` attribute and passes it to `parent::__construct()`.

Subclasses implement `__invoke(array $args, array $instance): string` and return the widget output. The `widget()` method, which is the WordPress callback, calls `__invoke()` and echoes the return value.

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

    // update() is optional — the default implementation returns $newInstance as is
    public function update($newInstance, $oldInstance): array
    {
        return ['title' => sanitize_text_field($newInstance['title'] ?? '')];
    }
}
```

Creating an instance without the `#[AsWidget]` attribute throws `LogicException`.

### The configure() pattern (widget form)

If a subclass defines the optional `configure(array $instance): string` method, `form()` echoes its return value automatically. Without `configure()`, `form()` defers to `WP_Widget::form()`, which shows a message that the widget has no options, and the save button is hidden.

```php
#[AsWidget(id: 'social_links', label: 'Social Links', description: 'Social media links')]
class SocialLinksWidget extends AbstractWidget
{
    public function __invoke(array $args, array $instance): string
    {
        return $args['before_widget'] . '<ul class="social-links">...</ul>' . $args['after_widget'];
    }

    // Optional — if defined, form() echoes the return value automatically
    public function configure(array $instance): string
    {
        $title = $instance['title'] ?? '';
        return sprintf('<input type="text" name="%s" value="%s">', $this->get_field_name('title'), esc_attr($title));
    }
}
```

### Templating support

With `wppack/templating` installed, the `render()` method delegates to a template engine. You can use it in both `__invoke()` and `configure()`.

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

`.html.twig` templates require `TwigRenderer` from the [Twig bridge](../templating/twig-templating.md). Calling `render()` when no `TemplateRendererInterface` is set throws `LogicException`.

### WidgetRegistry

A service class that wraps the WordPress functions for registering widgets and sidebars. It can be injected from the DI container. `register()` takes an `AbstractWidget` instance and injects `TemplateRendererInterface` into it automatically. Register widgets on the `widgets_init` hook.

```php
use WPPack\Component\Widget\WidgetRegistry;

$registry = new WidgetRegistry(
    renderer: $templateRenderer,      // TemplateRendererInterface (optional)
);

// Register widgets (instances)
$registry->register(new RecentPostsWidget());
$registry->register(new SocialLinksWidget());

// Unregister a widget that was registered by class name (such as a core widget)
$registry->unregister(\WP_Widget_Calendar::class);

// Register a sidebar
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

`unregister()` calls `unregister_widget()` with a class name. WordPress does not track widgets registered as instances by class name, so `unregister()` cannot remove widgets registered with `WidgetRegistry::register()`.

## Hook attributes

→ See [Hook component — Widget](../hook/widget.md) for details.

## Class reference

| Class | Description |
|-------|------|
| `AbstractWidget` | Abstract wrapper for `WP_Widget`. `__invoke()` returns the widget output, `configure()` the settings form, and `render()` delegates to Templating |
| `WidgetRegistry` | Service for registering widgets and sidebars. Supports Templating |
| `Attribute\AsWidget` | Class-level attribute (id / label / description) |

## WordPress integration

- Widgets appear under **Appearance > Widgets** as usual
- Compatible with **block editor widget areas**
- Works with every **widget-ready theme**
- Stays compatible with the **WordPress Widgets API**

## Placement in plugins and themes

When you create widget classes in a plugin or theme, we recommend this directory structure.

```
src/
└── Widget/
    ├── RecentPostsWidget.php
    ├── SocialLinksWidget.php
    └── NewsletterWidget.php
```

> See the [plugin development guide](../../guides/plugin-development.md) and the [theme development guide](../../guides/theme-development.md) for details.

## Dependencies

### Recommended (suggest)
- **wppack/templating** — template rendering with `render()`

### Other
- **Hook component** — for Named Hook attributes
- **Cache component** — for performance optimization
- **Option component** — for extended settings storage
