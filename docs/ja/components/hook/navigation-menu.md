# NavigationMenu Named Hook アトリビュート

[English](../../../components/hook/navigation-menu.md) | 日本語

ナビゲーションメニューのフック（表示、メニュー項目、メニューの管理）に対応するアトリビュートです。名前空間は `WPPack\Component\Hook\Attribute\NavigationMenu\Action` と `WPPack\Component\Hook\Attribute\NavigationMenu\Filter` です。使い方は [Hook](README.md) を参照してください。

## アクション

| アトリビュート | WordPress フック | 説明 |
|---|---|---|
| `#[WpNavMenuItemCustomFieldsAction]` | `wp_nav_menu_item_custom_fields` | 管理画面のメニュー項目に独自の入力欄を追加する |
| `#[WpUpdateNavMenuItemAction]` | `wp_update_nav_menu_item` | メニュー項目の独自のデータを保存する |
| `#[WpCreateNavMenuAction]` | `wp_create_nav_menu` | メニューの作成後に処理を実行する |
| `#[WpUpdateNavMenuAction]` | `wp_update_nav_menu` | メニューの更新後に処理を実行する |
| `#[WpDeleteNavMenuAction]` | `wp_delete_nav_menu` | メニューの削除後に処理を実行する |

## フィルター

| アトリビュート | WordPress フック | 説明 |
|---|---|---|
| `#[WpNavMenuArgsFilter]` | `wp_nav_menu_args` | `wp_nav_menu()` の引数を変更する |
| `#[WpNavMenuItemsFilter]` | `wp_nav_menu_items` | メニュー項目の HTML を変更する |
| `#[WpNavMenuObjectsFilter]` | `wp_nav_menu_objects` | レンダリング前にメニュー項目のオブジェクトを変更する |
| `#[PreWpNavMenuFilter]` | `pre_wp_nav_menu` | メニューの出力を差し替える |
| `#[WpSetupNavMenuItemFilter]` | `wp_setup_nav_menu_item` | メニュー項目のオブジェクトの初期化時に値を変更する |
| `#[NavMenuCssClassFilter]` | `nav_menu_css_class` | メニュー項目の CSS クラスを変更する |
| `#[NavMenuItemIdFilter]` | `nav_menu_item_id` | メニュー項目の `id` 属性を変更する |
| `#[NavMenuLinkAttributesFilter]` | `nav_menu_link_attributes` | メニュー項目のリンクの属性を変更する |

## 使用上の補足

メニューの位置を登録するには、[ライフサイクルのアトリビュート](README.md#ライフサイクル)の `#[InitAction]` を使用します。DI コンテナで登録するサブスクライバーは、`after_setup_theme` フックより後に登録されます。`wp_nav_menu_item_custom_fields` は、メニュー項目の ID を数値文字列で渡します。

## 例

```php
use WPPack\Component\Hook\Attribute\NavigationMenu\Filter\NavMenuCssClassFilter;
use WPPack\Component\Hook\Attribute\NavigationMenu\Filter\WpNavMenuArgsFilter;
use WPPack\Component\Hook\Attribute\NavigationMenu\Filter\WpNavMenuItemsFilter;

final class MenuSubscriber
{
    #[WpNavMenuArgsFilter]
    public function customizeArgs(array $args): array
    {
        if ($args['theme_location'] === 'primary') {
            $args['menu_class'] = 'my-menu my-menu--primary';
            $args['depth'] = 3;
        }

        return $args;
    }

    #[WpNavMenuItemsFilter]
    public function addSearchForm(string $items, \stdClass $args): string
    {
        if ($args->theme_location === 'primary') {
            $items .= '<li class="menu-item menu-item-search">' . get_search_form(['echo' => false]) . '</li>';
        }

        return $items;
    }

    #[NavMenuCssClassFilter]
    public function addDepthClass(array $classes, \WP_Post $item, \stdClass $args, int $depth): array
    {
        $classes[] = 'menu-item-depth-' . $depth;

        return $classes;
    }
}
```

ほかの例: [メニュー項目のアイコン](examples.md#メニュー項目のアイコン)
