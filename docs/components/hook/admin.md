# Admin named hook attributes

English | [日本語](../../ja/components/hook/admin.md)

Attributes for the hooks of the WordPress admin (menus, notices, assets, list columns and the admin bar). The namespaces are `WPPack\Component\Hook\Attribute\Admin\Action` and `WPPack\Component\Hook\Attribute\Admin\Filter`. For usage, see [Hook](README.md).

## Actions

| Attribute | WordPress hook | Description |
|---|---|---|
| `#[AdminMenuAction]` | `admin_menu` | Register admin menus |
| `#[NetworkAdminMenuAction]` | `network_admin_menu` | Register menus of the network admin |
| `#[UserAdminMenuAction]` | `user_admin_menu` | Register menus of the user admin |
| `#[AdminEnqueueScriptsAction]` | `admin_enqueue_scripts` | Load scripts and styles in the admin |
| `#[AdminHeadAction]` | `admin_head` | Output inside the `<head>` of the admin |
| `#[AdminFooterAction]` | `admin_footer` | Output in the footer of the admin |
| `#[AdminNoticesAction]` | `admin_notices` | Show notices in the admin |
| `#[AllAdminNoticesAction]` | `all_admin_notices` | Show notices on all admin screens |
| `#[NetworkAdminNoticesAction]` | `network_admin_notices` | Show notices in the network admin |
| `#[UserAdminNoticesAction]` | `user_admin_notices` | Show notices in the user admin |
| `#[AdminPrintScriptsAction]` | `admin_print_scripts` | Print scripts in the admin |
| `#[AdminPrintStylesAction]` | `admin_print_styles` | Print styles in the admin |
| `#[AdminPrintFooterScriptsAction]` | `admin_print_footer_scripts` | Print scripts in the admin footer |
| `#[AdminBarMenuAction]` | `admin_bar_menu` | Add items to the admin bar |
| `#[WpBeforeAdminBarRenderAction]` | `wp_before_admin_bar_render` | Run before the admin bar is rendered |
| `#[CurrentScreenAction]` | `current_screen` | Run after the current screen (`WP_Screen`) is set |
| `#[CheckAdminRefererAction]` | `check_admin_referer` | Run when the admin referer is checked |
| `#[ManagePostsCustomColumnAction]` | `manage_posts_custom_column` | Output the value of a custom column in the post list |

## Filters

| Attribute | WordPress hook | Description |
|---|---|---|
| `#[AdminTitleFilter]` | `admin_title` | Change the page title of the admin |
| `#[AdminBodyClassFilter]` | `admin_body_class` | Change the `<body>` classes of the admin |
| `#[AdminFooterTextFilter]` | `admin_footer_text` | Change the text of the admin footer |
| `#[ManagePostsColumnsFilter]` | `manage_posts_columns` | Change the columns of the post list |
| `#[ManagePagesColumnsFilter]` | `manage_pages_columns` | Change the columns of the page list |
| `#[ManageUsersColumnsFilter]` | `manage_users_columns` | Change the columns of the user list |

## Example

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

More examples: [Admin page and notice](examples.md#admin-page-and-notice), [Custom columns in the post list](examples.md#custom-columns-in-the-post-list)
