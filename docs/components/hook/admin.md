# Admin named hook attributes

English | [日本語](../../ja/components/hook/admin.md)

Named hook attributes for hooks of the WordPress admin (menu registration, notices, script loading, column customization, and more).

> Recommended location for subscribers that use named hooks: `src/Admin/Subscriber/`

## Actions

| Attribute | WordPress hook | Description |
|---|---|---|
| `#[AdminMenuAction]` | `admin_menu` | Register admin menus |
| `#[NetworkAdminMenuAction]` | `network_admin_menu` | Register menus of the multisite network admin |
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
| `#[AdminBarMenuAction]` | `admin_bar_menu` | Add menu items to the admin bar |
| `#[WpBeforeAdminBarRenderAction]` | `wp_before_admin_bar_render` | Run before the admin bar is rendered |
| `#[CurrentScreenAction]` | `current_screen` | Run after the current screen object is set |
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

## Code examples

### Register an admin menu and a notice

```php
<?php

declare(strict_types=1);

namespace App\Admin\Subscriber;

use WPPack\Component\Hook\Attribute\Admin\Action\AdminMenuAction;
use WPPack\Component\Hook\Attribute\Admin\Action\AdminEnqueueScriptsAction;
use WPPack\Component\Hook\Attribute\Admin\Action\AdminNoticesAction;

final class AdminPageSubscriber
{
    #[AdminMenuAction]
    public function registerMenu(): void
    {
        add_menu_page(
            __('My Plugin Settings', 'my-plugin'),
            __('My Plugin', 'my-plugin'),
            'manage_options',
            'my-plugin-settings',
            [$this, 'renderSettingsPage'],
            'dashicons-admin-generic',
            80
        );
    }

    #[AdminEnqueueScriptsAction]
    public function enqueueAssets(string $hookSuffix): void
    {
        if ($hookSuffix !== 'toplevel_page_my-plugin-settings') {
            return;
        }

        wp_enqueue_style('my-plugin-admin', plugins_url('assets/admin.css', __DIR__));
        wp_enqueue_script('my-plugin-admin', plugins_url('assets/admin.js', __DIR__), ['jquery'], '1.0.0', true);
    }

    #[AdminNoticesAction]
    public function showSetupNotice(): void
    {
        if (get_option('my_plugin_configured')) {
            return;
        }

        printf(
            '<div class="notice notice-warning is-dismissible"><p>%s</p></div>',
            esc_html__('My Plugin requires configuration. Please visit the settings page.', 'my-plugin')
        );
    }
}
```

### Custom columns in the post list

```php
<?php

declare(strict_types=1);

namespace App\Admin\Subscriber;

use WPPack\Component\Hook\Attribute\Admin\Action\ManagePostsCustomColumnAction;
use WPPack\Component\Hook\Attribute\Admin\Filter\ManagePostsColumnsFilter;

final class PostColumnsSubscriber
{
    #[ManagePostsColumnsFilter]
    public function addColumns(array $columns): array
    {
        $columns['thumbnail'] = __('Thumbnail', 'my-plugin');
        $columns['word_count'] = __('Word Count', 'my-plugin');

        return $columns;
    }

    #[ManagePostsCustomColumnAction]
    public function renderColumnContent(string $columnName, int $postId): void
    {
        match ($columnName) {
            'thumbnail' => $this->renderThumbnail($postId),
            'word_count' => $this->renderWordCount($postId),
            default => null,
        };
    }

    private function renderThumbnail(int $postId): void
    {
        if (has_post_thumbnail($postId)) {
            echo get_the_post_thumbnail($postId, [50, 50]);
        }
    }

    private function renderWordCount(int $postId): void
    {
        $content = get_post_field('post_content', $postId);
        echo esc_html((string) str_word_count(wp_strip_all_tags($content)));
    }
}
```

### Customize the admin bar

```php
<?php

declare(strict_types=1);

namespace App\Admin\Subscriber;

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
        if (get_option('my_plugin_dark_mode')) {
            $classes .= ' my-plugin-dark-mode';
        }

        return $classes;
    }
}
```
