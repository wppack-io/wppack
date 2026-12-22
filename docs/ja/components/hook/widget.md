# Widget Named Hook アトリビュート

[English](../../../components/hook/widget.md) | 日本語

> Named Hook を使用するサブスクライバーの推奨配置先: `src/Widget/Subscriber/`

Hook コンポーネントは、WordPress ウィジェット機能のための Named Hook アトリビュートを提供します。

## ウィジェット登録フック

### #[WidgetsInitAction]

**WordPress フック:** `widgets_init`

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

## ウィジェット表示フック

### #[DynamicSidebarBeforeAction]

**WordPress フック:** `dynamic_sidebar_before`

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

**WordPress フック:** `dynamic_sidebar_after`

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

**WordPress フック:** `dynamic_sidebar_params`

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

## ウィジェット更新フック

### #[WidgetUpdateCallbackFilter]

**WordPress フック:** `widget_update_callback`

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

**WordPress フック:** `widget_form_callback`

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

**WordPress フック:** `widget_display_callback`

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

## ウィジェットタイトルフック

### #[WidgetTitleFilter]

**WordPress フック:** `widget_title`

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

## サイドバー登録フック

### #[RegisterSidebarFilter]

**WordPress フック:** `register_sidebar`

WordPress コアでは `register_sidebar` はアクションです。戻り値は使われないため、サイドバーの設定は変更できません。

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

## クイックリファレンス

```php
// ウィジェット登録
#[WidgetsInitAction(priority?: int = 10)]            // ウィジェットとサイドバーの登録
#[RegisterSidebarFilter(priority?: int = 10)]         // サイドバー登録後（戻り値は使われない）

// ウィジェット表示
#[DynamicSidebarBeforeAction(priority?: int = 10)]   // サイドバー表示前
#[DynamicSidebarAfterAction(priority?: int = 10)]    // サイドバー表示後
#[DynamicSidebarParamsFilter(priority?: int = 10)]   // ウィジェット表示パラメータの変更

// ウィジェット更新
#[WidgetUpdateCallbackFilter(priority?: int = 10)]   // 保存時のウィジェット設定フィルター
#[WidgetFormCallbackFilter(priority?: int = 10)]     // ウィジェットフォームの変更
#[WidgetDisplayCallbackFilter(priority?: int = 10)]  // ウィジェット表示の制御

// ウィジェットコンテンツ
#[WidgetTitleFilter(priority?: int = 10)]            // ウィジェットタイトルのフィルター
#[WidgetTextFilter(priority?: int = 10)]             // テキストウィジェットコンテンツのフィルター
#[WidgetContentFilter(priority?: int = 10)]          // widget_content（コアは発火しない）

// その他
#[DynamicSidebarHasWidgetsFilter(priority?: int = 10)] // サイドバーのウィジェット有無
#[WidgetAreaPreviewFilter(priority?: int = 10)]        // widget_area_preview（コアは発火しない）
#[WidgetsPrefetchingFilter(priority?: int = 10)]       // widgets_prefetching（コアは発火しない）
```

> [!NOTE]
> `widget_content`、`widget_area_preview`、`widgets_prefetching` は WordPress コアが発火しないフックです。対応するアトリビュートを付けたメソッドは、ほかのコードがこれらのフックを発火した場合にだけ実行されます。カスタム HTML ウィジェットのコンテンツを変更するコアのフックは `widget_custom_html_content` で、汎用の `#[Filter('widget_custom_html_content')]` で登録できます。
