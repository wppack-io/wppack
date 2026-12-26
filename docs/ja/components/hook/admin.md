# Admin Named Hook アトリビュート

[English](../../../components/hook/admin.md) | 日本語

WordPress の管理画面のフック（メニュー、通知、アセット、一覧のカラム、管理バー）に対応するアトリビュートです。名前空間は `WPPack\Component\Hook\Attribute\Admin\Action` と `WPPack\Component\Hook\Attribute\Admin\Filter` です。使い方は [Hook](README.md) を参照してください。

## アクション

| アトリビュート | WordPress フック | 説明 |
|---|---|---|
| `#[AdminMenuAction]` | `admin_menu` | 管理メニューを登録する |
| `#[NetworkAdminMenuAction]` | `network_admin_menu` | ネットワーク管理画面のメニューを登録する |
| `#[UserAdminMenuAction]` | `user_admin_menu` | ユーザー管理画面のメニューを登録する |
| `#[AdminEnqueueScriptsAction]` | `admin_enqueue_scripts` | 管理画面のスクリプトとスタイルを読み込む |
| `#[AdminHeadAction]` | `admin_head` | 管理画面の `<head>` 内に出力する |
| `#[AdminFooterAction]` | `admin_footer` | 管理画面のフッターに出力する |
| `#[AdminNoticesAction]` | `admin_notices` | 管理画面に通知を表示する |
| `#[AllAdminNoticesAction]` | `all_admin_notices` | すべての管理画面に通知を表示する |
| `#[NetworkAdminNoticesAction]` | `network_admin_notices` | ネットワーク管理画面に通知を表示する |
| `#[UserAdminNoticesAction]` | `user_admin_notices` | ユーザー管理画面に通知を表示する |
| `#[AdminPrintScriptsAction]` | `admin_print_scripts` | 管理画面のスクリプトを出力する |
| `#[AdminPrintStylesAction]` | `admin_print_styles` | 管理画面のスタイルを出力する |
| `#[AdminPrintFooterScriptsAction]` | `admin_print_footer_scripts` | 管理画面のフッターにスクリプトを出力する |
| `#[AdminBarMenuAction]` | `admin_bar_menu` | 管理バーに項目を追加する |
| `#[WpBeforeAdminBarRenderAction]` | `wp_before_admin_bar_render` | 管理バーの出力前に処理を実行する |
| `#[CurrentScreenAction]` | `current_screen` | 現在の画面（`WP_Screen`）が設定された後に処理を実行する |
| `#[CheckAdminRefererAction]` | `check_admin_referer` | 管理画面のリファラーの検証時に処理を実行する |
| `#[ManagePostsCustomColumnAction]` | `manage_posts_custom_column` | 投稿一覧の独自のカラムの値を出力する |

## フィルター

| アトリビュート | WordPress フック | 説明 |
|---|---|---|
| `#[AdminTitleFilter]` | `admin_title` | 管理画面のページタイトルを変更する |
| `#[AdminBodyClassFilter]` | `admin_body_class` | 管理画面の `<body>` のクラスを変更する |
| `#[AdminFooterTextFilter]` | `admin_footer_text` | 管理画面のフッターのテキストを変更する |
| `#[ManagePostsColumnsFilter]` | `manage_posts_columns` | 投稿一覧のカラムを変更する |
| `#[ManagePagesColumnsFilter]` | `manage_pages_columns` | 固定ページ一覧のカラムを変更する |
| `#[ManageUsersColumnsFilter]` | `manage_users_columns` | ユーザー一覧のカラムを変更する |

## 例

```php
use WPPack\Component\Hook\Attribute\Admin\Action\AdminBarMenuAction;
use WPPack\Component\Hook\Attribute\Admin\Filter\AdminBodyClassFilter;

final class AdminBarSubscriber
{
    #[AdminBarMenuAction(priority: 100)]
    public function addToolbarItems(\WP_Admin_Bar $adminBar): void
    {
        if (!current_user_can('manage_options')) {
            return;
        }

        $adminBar->add_node([
            'id' => 'my-plugin-clear-cache',
            'title' => __('Clear Cache', 'my-plugin'),
            'href' => wp_nonce_url(admin_url('admin-post.php?action=clear_cache'), 'clear_cache'),
            'meta' => ['class' => 'my-plugin-toolbar-item'],
        ]);
    }

    #[AdminBodyClassFilter]
    public function addBodyClasses(string $classes): string
    {
        return get_option('my_plugin_dark_mode') ? $classes . ' my-plugin-dark-mode' : $classes;
    }
}
```

ほかの例: [管理画面のページと通知](examples.md#管理画面のページと通知)、[投稿一覧の独自のカラム](examples.md#投稿一覧の独自のカラム)
