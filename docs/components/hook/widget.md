# Widget named hook attributes

English | [日本語](../../ja/components/hook/widget.md)

Attributes for the hooks of widgets and sidebars. The namespaces are `WPPack\Component\Hook\Attribute\Widget\Action` and `WPPack\Component\Hook\Attribute\Widget\Filter`. For usage, see [Hook](README.md).

## Actions

| Attribute | WordPress hook | Description |
|---|---|---|
| `#[WidgetsInitAction]` | `widgets_init` | Register widgets and sidebars |
| `#[DynamicSidebarBeforeAction]` | `dynamic_sidebar_before` | Output before a sidebar is displayed |
| `#[DynamicSidebarAfterAction]` | `dynamic_sidebar_after` | Output after a sidebar is displayed |

## Filters

| Attribute | WordPress hook | Description |
|---|---|---|
| `#[RegisterSidebarFilter]` | `register_sidebar` | Run after a sidebar is registered (the return value is not used) |
| `#[DynamicSidebarParamsFilter]` | `dynamic_sidebar_params` | Change the display parameters of a widget |
| `#[DynamicSidebarHasWidgetsFilter]` | `dynamic_sidebar_has_widgets` | Change whether a sidebar is considered to have widgets |
| `#[WidgetUpdateCallbackFilter]` | `widget_update_callback` | Change the settings of a widget when they are saved |
| `#[WidgetFormCallbackFilter]` | `widget_form_callback` | Change the settings passed to the widget form |
| `#[WidgetDisplayCallbackFilter]` | `widget_display_callback` | Change the settings of a widget when it is displayed |
| `#[WidgetTitleFilter]` | `widget_title` | Change the title of a widget |
| `#[WidgetTextFilter]` | `widget_text` | Change the content of the text widget |

## Notes

In WordPress core, `register_sidebar` is an action. The return value of `#[RegisterSidebarFilter]` is not used, so you cannot change the sidebar settings with it.

## Example

```php
use WPPack\Component\Hook\Attribute\Widget\Action\DynamicSidebarAfterAction;
use WPPack\Component\Hook\Attribute\Widget\Action\DynamicSidebarBeforeAction;
use WPPack\Component\Hook\Attribute\Widget\Action\WidgetsInitAction;
use WPPack\Component\Hook\Attribute\Widget\Filter\DynamicSidebarParamsFilter;
use WPPack\Component\Hook\Attribute\Widget\Filter\WidgetDisplayCallbackFilter;
use WPPack\Component\Hook\Attribute\Widget\Filter\WidgetFormCallbackFilter;
use WPPack\Component\Hook\Attribute\Widget\Filter\WidgetTitleFilter;
use WPPack\Component\Hook\Attribute\Widget\Filter\WidgetUpdateCallbackFilter;
use WPPack\Component\Widget\WidgetRegistry;

final class WidgetSubscriber
{
    public function __construct(
        private readonly WidgetRegistry $widgets,
    ) {}

    #[WidgetsInitAction]
    public function register(): void
    {
        $this->widgets->register(new RecentPostsWidget());
        $this->widgets->registerSidebar([
            'name' => __('Main Sidebar', 'my-theme'),
            'id' => 'main-sidebar',
            'before_widget' => '<section id="%1$s" class="widget %2$s">',
            'after_widget' => '</section>',
        ]);
    }

    #[DynamicSidebarBeforeAction]
    public function openWrapper(int|string $index, bool $hasWidgets): void
    {
        if ($index === 'main-sidebar') {
            echo '<div class="main-sidebar-wrapper">';
        }
    }

    #[DynamicSidebarAfterAction]
    public function closeWrapper(int|string $index, bool $hasWidgets): void
    {
        if ($index === 'main-sidebar') {
            echo '</div>';
        }
    }

    #[DynamicSidebarParamsFilter]
    public function addClass(array $params): array
    {
        $params[0]['before_widget'] = str_replace('class="', 'class="custom-class ', $params[0]['before_widget']);

        return $params;
    }

    #[WidgetUpdateCallbackFilter]
    public function sanitizeTitle(
        array|false $instance,
        array $newInstance,
        array $oldInstance,
        \WP_Widget $widget,
    ): array|false {
        if ($instance !== false && isset($newInstance['title'])) {
            $instance['title'] = sanitize_text_field($newInstance['title']);
        }

        return $instance;
    }

    // Returning false hides the form
    #[WidgetFormCallbackFilter]
    public function setDefaults(array|false $instance, \WP_Widget $widget): array|false
    {
        return $instance === false ? false : wp_parse_args($instance, ['title' => '']);
    }

    // Returning false hides the widget
    #[WidgetDisplayCallbackFilter]
    public function hideOnSinglePosts(array|false $instance, \WP_Widget $widget, array $args): array|false
    {
        return is_single() && !empty($instance['hide_on_single']) ? false : $instance;
    }

    #[WidgetTitleFilter]
    public function addIcon(string $title, mixed $instance = null, mixed $idBase = null): string
    {
        return $idBase === 'search' ? '<i class="icon-search"></i> ' . $title : $title;
    }
}
```
