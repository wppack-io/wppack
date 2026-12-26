# Widget Named Hook アトリビュート

[English](../../../components/hook/widget.md) | 日本語

ウィジェットとサイドバーのフックに対応するアトリビュートです。名前空間は `WPPack\Component\Hook\Attribute\Widget\Action` と `WPPack\Component\Hook\Attribute\Widget\Filter` です。使い方は [Hook](README.md) を参照してください。

## アクション

| アトリビュート | WordPress フック | 説明 |
|---|---|---|
| `#[WidgetsInitAction]` | `widgets_init` | ウィジェットとサイドバーを登録する |
| `#[DynamicSidebarBeforeAction]` | `dynamic_sidebar_before` | サイドバーの表示前に出力する |
| `#[DynamicSidebarAfterAction]` | `dynamic_sidebar_after` | サイドバーの表示後に出力する |

## フィルター

| アトリビュート | WordPress フック | 説明 |
|---|---|---|
| `#[RegisterSidebarFilter]` | `register_sidebar` | サイドバーの登録後に処理を実行する（戻り値は使用されない） |
| `#[DynamicSidebarParamsFilter]` | `dynamic_sidebar_params` | ウィジェットの表示パラメータを変更する |
| `#[DynamicSidebarHasWidgetsFilter]` | `dynamic_sidebar_has_widgets` | サイドバーにウィジェットがあるかどうかの判定を変更する |
| `#[WidgetUpdateCallbackFilter]` | `widget_update_callback` | 保存時にウィジェットの設定を変更する |
| `#[WidgetFormCallbackFilter]` | `widget_form_callback` | ウィジェットのフォームに渡す設定を変更する |
| `#[WidgetDisplayCallbackFilter]` | `widget_display_callback` | 表示時のウィジェットの設定を変更する |
| `#[WidgetTitleFilter]` | `widget_title` | ウィジェットのタイトルを変更する |
| `#[WidgetTextFilter]` | `widget_text` | テキストウィジェットの内容を変更する |

## 使用上の補足

WordPress コアでは、`register_sidebar` はアクションです。`#[RegisterSidebarFilter]` の戻り値は使用されないため、サイドバーの設定は変更できません。

## 例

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

    // false を返すと、フォームを表示しない
    #[WidgetFormCallbackFilter]
    public function setDefaults(array|false $instance, \WP_Widget $widget): array|false
    {
        return $instance === false ? false : wp_parse_args($instance, ['title' => '']);
    }

    // false を返すと、ウィジェットを表示しない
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
