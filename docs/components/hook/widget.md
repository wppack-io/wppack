# Widget named hook attributes

English | [日本語](../../ja/components/hook/widget.md)

> Recommended location for subscribers that use named hooks: `src/Widget/Subscriber/`

The Hook component provides named hook attributes for the WordPress widget features.

## Widget registration hooks

### #[WidgetsInitAction]

**WordPress hook:** `widgets_init`

```php
use WPPack\Component\Hook\Attribute\Widget\Action\WidgetsInitAction;
use WPPack\Component\Widget\WidgetRegistry;

class WidgetManager
{
    private WidgetRegistry $widgetRegistry;

    public function __construct(WidgetRegistry $widgetRegistry)
    {
        $this->widgetRegistry = $widgetRegistry;
    }

    #[WidgetsInitAction]
    public function registerWidgets(): void
    {
        $this->widgetRegistry->register(new RecentPostsWidget());
        $this->widgetRegistry->register(new SocialLinksWidget());
        $this->widgetRegistry->register(new NewsletterWidget());

        $this->widgetRegistry->registerSidebar([
            'name' => __('Main Sidebar', 'wppack'),
            'id' => 'main-sidebar',
            'description' => __('The primary widget area', 'wppack'),
            'before_widget' => '<section id="%1$s" class="widget %2$s">',
            'after_widget' => '</section>',
            'before_title' => '<h3 class="widget-title">',
            'after_title' => '</h3>',
        ]);
    }

    #[WidgetsInitAction(priority: 20)]
    public function registerConditionalWidgets(): void
    {
        if (class_exists('WooCommerce')) {
            $this->widgetRegistry->register(new ProductCarouselWidget());
        }
    }
}
```

## Widget display hooks

### #[DynamicSidebarBeforeAction]

**WordPress hook:** `dynamic_sidebar_before`

```php
use WPPack\Component\Hook\Attribute\Widget\Action\DynamicSidebarBeforeAction;

class SidebarManager
{
    #[DynamicSidebarBeforeAction]
    public function beforeSidebarDisplay(int|string $index, bool $has_widgets): void
    {
        if ($index === 'main-sidebar') {
            echo '<div class="main-sidebar-wrapper">';
        }
    }
}
```

### #[DynamicSidebarAfterAction]

**WordPress hook:** `dynamic_sidebar_after`

```php
use WPPack\Component\Hook\Attribute\Widget\Action\DynamicSidebarAfterAction;

class SidebarEnhancer
{
    #[DynamicSidebarAfterAction]
    public function afterSidebarDisplay(int|string $index, bool $had_widgets): void
    {
        if ($index === 'main-sidebar') {
            echo '</div>';
        }

        if (!$had_widgets && $index === 'footer-widgets') {
            echo '<div class="no-widgets-message">';
            echo '<p>' . __('No widgets in this area yet.', 'wppack') . '</p>';
            echo '</div>';
        }
    }
}
```

### #[DynamicSidebarParamsFilter]

**WordPress hook:** `dynamic_sidebar_params`

```php
use WPPack\Component\Hook\Attribute\Widget\Filter\DynamicSidebarParamsFilter;

class WidgetCustomizer
{
    #[DynamicSidebarParamsFilter]
    public function customizeWidgetParams(array $params): array
    {
        global $wp_registered_widgets;

        $widget_id = $params[0]['widget_id'];
        $widget_obj = $wp_registered_widgets[$widget_id];

        if (isset($widget_obj['classname'])) {
            $params[0]['before_widget'] = str_replace(
                'class="',
                'class="custom-class ',
                $params[0]['before_widget']
            );
        }

        return $params;
    }
}
```

## Widget update hooks

### #[WidgetUpdateCallbackFilter]

**WordPress hook:** `widget_update_callback`

```php
use WPPack\Component\Hook\Attribute\Widget\Filter\WidgetUpdateCallbackFilter;

class WidgetValidator
{
    #[WidgetUpdateCallbackFilter]
    public function validateWidgetUpdate($instance, $new_instance, $old_instance, $widget)
    {
        if (isset($new_instance['title'])) {
            $instance['title'] = sanitize_text_field($new_instance['title']);
        }

        $instance['_last_validated'] = current_time('timestamp');

        return $instance;
    }
}
```

### #[WidgetFormCallbackFilter]

**WordPress hook:** `widget_form_callback`

```php
use WPPack\Component\Hook\Attribute\Widget\Filter\WidgetFormCallbackFilter;

class WidgetFormEnhancer
{
    #[WidgetFormCallbackFilter]
    public function enhanceWidgetForm($instance, $widget)
    {
        if ($this->shouldHideWidget($widget)) {
            return false;
        }

        $defaults = $this->getWidgetDefaults(get_class($widget));
        $instance = wp_parse_args($instance, $defaults);

        return $instance;
    }
}
```

### #[WidgetDisplayCallbackFilter]

**WordPress hook:** `widget_display_callback`

```php
use WPPack\Component\Hook\Attribute\Widget\Filter\WidgetDisplayCallbackFilter;

class WidgetVisibility
{
    #[WidgetDisplayCallbackFilter]
    public function controlWidgetDisplay($instance, $widget, $args)
    {
        if ($this->shouldHideWidget($instance, $widget)) {
            return false;
        }

        if (is_single() && isset($instance['single_post_mode'])) {
            $instance = $this->applySinglePostMode($instance);
        }

        return $instance;
    }
}
```

## Widget title hooks

### #[WidgetTitleFilter]

**WordPress hook:** `widget_title`

```php
use WPPack\Component\Hook\Attribute\Widget\Filter\WidgetTitleFilter;

class WidgetTitleFormatter
{
    #[WidgetTitleFilter]
    public function formatWidgetTitle(string $title, $instance = null, $id_base = null): string
    {
        if ($id_base && $icon = $this->getWidgetIcon($id_base)) {
            $title = sprintf('<i class="%s"></i> %s', $icon, $title);
        }

        return $title;
    }
}
```

## Sidebar registration hooks

### #[RegisterSidebarFilter]

**WordPress hook:** `register_sidebar`

In WordPress core, `register_sidebar` is an action. The return value is not used, so you cannot change the sidebar settings with it.

```php
use WPPack\Component\Hook\Attribute\Widget\Filter\RegisterSidebarFilter;

class SidebarRegistrar
{
    #[RegisterSidebarFilter]
    public function onSidebarRegistered(array $sidebar): array
    {
        if ($sidebar['id'] === 'main-sidebar') {
            // additional initialization
        }

        return $sidebar;
    }
}
```

## Quick reference

```php
// Widget registration
#[WidgetsInitAction(priority?: int = 10)]            // Register widgets and sidebars
#[RegisterSidebarFilter(priority?: int = 10)]         // After a sidebar is registered (the return value is not used)

// Widget display
#[DynamicSidebarBeforeAction(priority?: int = 10)]   // Before a sidebar is displayed
#[DynamicSidebarAfterAction(priority?: int = 10)]    // After a sidebar is displayed
#[DynamicSidebarParamsFilter(priority?: int = 10)]   // Change the widget display parameters

// Widget updates
#[WidgetUpdateCallbackFilter(priority?: int = 10)]   // Filter the widget settings on save
#[WidgetFormCallbackFilter(priority?: int = 10)]     // Change the widget form
#[WidgetDisplayCallbackFilter(priority?: int = 10)]  // Control the widget display

// Widget content
#[WidgetTitleFilter(priority?: int = 10)]            // Filter the widget title
#[WidgetTextFilter(priority?: int = 10)]             // Filter the content of the text widget
#[WidgetContentFilter(priority?: int = 10)]          // widget_content (not fired by core)

// Other
#[DynamicSidebarHasWidgetsFilter(priority?: int = 10)] // Whether a sidebar has widgets
#[WidgetAreaPreviewFilter(priority?: int = 10)]        // widget_area_preview (not fired by core)
#[WidgetsPrefetchingFilter(priority?: int = 10)]       // widgets_prefetching (not fired by core)
```

> [!NOTE]
> WordPress core does not fire `widget_content`, `widget_area_preview`, or `widgets_prefetching`. Methods with the corresponding attributes run only if other code fires these hooks. The core hook that changes the content of the Custom HTML widget is `widget_custom_html_content`. Register it with the generic `#[Filter('widget_custom_html_content')]`.
