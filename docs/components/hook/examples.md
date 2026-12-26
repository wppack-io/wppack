# Named hook examples

English | [日本語](../../ja/components/hook/examples.md)

Examples that combine several hooks. To register the subscribers, see [Hook](README.md#register-your-first-hook).

## Admin page and notice

Registers a menu, assets only for its page, and a notice that is shown until the plugin is configured.

```php
use WPPack\Component\Hook\Attribute\Admin\Action\AdminEnqueueScriptsAction;
use WPPack\Component\Hook\Attribute\Admin\Action\AdminMenuAction;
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
            [$this, 'renderPage'],
            'dashicons-admin-generic',
            80,
        );
    }

    public function renderPage(): void
    {
        echo '<div class="wrap"><h1>' . esc_html__('My Plugin Settings', 'my-plugin') . '</h1></div>';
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
            esc_html__('My Plugin requires configuration. Please visit the settings page.', 'my-plugin'),
        );
    }
}
```

## Custom columns in the post list

Adds columns for the thumbnail and the word count to the post list.

```php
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
    public function renderColumn(string $columnName, int $postId): void
    {
        if ($columnName === 'thumbnail') {
            echo get_the_post_thumbnail($postId, [50, 50]);
        } elseif ($columnName === 'word_count') {
            echo str_word_count(wp_strip_all_tags(get_post_field('post_content', $postId)));
        }
    }
}
```

## Ajax search with and without login

With both `#[WpAjaxAction]` and `#[WpAjaxNoprivAction]` on one method, it handles the requests of logged-in and logged-out users.

```php
use WPPack\Component\Hook\Attribute\Ajax\Action\WpAjaxAction;
use WPPack\Component\Hook\Attribute\Ajax\Action\WpAjaxNoprivAction;

final class LiveSearchSubscriber
{
    #[WpAjaxAction('live_search')]
    #[WpAjaxNoprivAction('live_search')]
    public function search(): void
    {
        check_ajax_referer('live_search_nonce', 'nonce');

        $keyword = sanitize_text_field($_GET['q'] ?? '');
        if (mb_strlen($keyword) < 2) {
            wp_send_json_error(['message' => __('Query too short.', 'my-plugin')], 400);
        }

        $query = new \WP_Query([
            'post_type' => 'post',
            'post_status' => 'publish',
            's' => $keyword,
            'posts_per_page' => 10,
        ]);

        $items = array_map(static fn(\WP_Post $post): array => [
            'id' => $post->ID,
            'title' => $post->post_title,
            'url' => get_permalink($post),
            'excerpt' => wp_trim_words($post->post_excerpt ?: $post->post_content, 20),
        ], $query->posts);

        wp_send_json_success(['items' => $items, 'total' => $query->found_posts]);
    }
}
```

## Upload validation

Limits the file size by role and rejects invalid filenames. Setting a message in `error` stops the upload.

```php
use WPPack\Component\Hook\Attribute\Media\Filter\WpHandleUploadPrefilterFilter;

final class UploadSubscriber
{
    private const LIMITS = [
        'administrator' => 100 * MB_IN_BYTES,
        'editor' => 50 * MB_IN_BYTES,
        'author' => 25 * MB_IN_BYTES,
    ];

    #[WpHandleUploadPrefilterFilter]
    public function validate(array $file): array
    {
        $limit = $this->limit();

        if ($file['size'] > $limit) {
            $file['error'] = sprintf(
                __('File size exceeds maximum allowed size of %s.', 'my-plugin'),
                size_format($limit),
            );
        } elseif (!preg_match('/^[A-Za-z0-9._-]+$/', $file['name'])) {
            $file['error'] = __('Invalid filename. Please use only letters, numbers, dots, hyphens, and underscores.', 'my-plugin');
        }

        return $file;
    }

    private function limit(): int
    {
        foreach (self::LIMITS as $role => $limit) {
            if (in_array($role, wp_get_current_user()->roles, true)) {
                return $limit;
            }
        }

        return 5 * MB_IN_BYTES;
    }
}
```

## Icons for menu items

Adds a field to the menu item editor, and uses the saved value when the menu is displayed.

```php
use WPPack\Component\Hook\Attribute\NavigationMenu\Action\WpNavMenuItemCustomFieldsAction;
use WPPack\Component\Hook\Attribute\NavigationMenu\Action\WpUpdateNavMenuItemAction;
use WPPack\Component\Hook\Attribute\NavigationMenu\Filter\WpNavMenuObjectsFilter;

final class MenuIconSubscriber
{
    #[WpNavMenuItemCustomFieldsAction]
    public function renderField(string $itemId, \WP_Post $item, int $depth, ?\stdClass $args): void
    {
        printf(
            '<p class="field-icon description description-wide"><label>%s<br>'
            . '<input type="text" name="menu-item-icon[%s]" class="widefat" value="%s"></label></p>',
            esc_html__('Icon', 'my-plugin'),
            esc_attr($itemId),
            esc_attr(get_post_meta((int) $itemId, '_menu_item_icon', true)),
        );
    }

    #[WpUpdateNavMenuItemAction]
    public function saveField(int $menuId, int $itemId, array $args): void
    {
        if (isset($_POST['menu-item-icon'][$itemId])) {
            update_post_meta($itemId, '_menu_item_icon', sanitize_text_field($_POST['menu-item-icon'][$itemId]));
        }
    }

    #[WpNavMenuObjectsFilter]
    public function addIcons(array $items, \stdClass $args): array
    {
        foreach ($items as $item) {
            $icon = get_post_meta($item->ID, '_menu_item_icon', true);
            if ($icon) {
                $item->classes[] = 'has-icon';
                $item->title = sprintf('<i class="icon-%s"></i> %s', esc_attr($icon), $item->title);
            }
        }

        return $items;
    }
}
```

## User profile fields

Different hooks fire for the user's own profile and for the profile of another user. Add both attributes to support both screens.

```php
use WPPack\Component\Hook\Attribute\User\Action\EditUserProfileAction;
use WPPack\Component\Hook\Attribute\User\Action\EditUserProfileUpdateAction;
use WPPack\Component\Hook\Attribute\User\Action\PersonalOptionsUpdateAction;
use WPPack\Component\Hook\Attribute\User\Action\ShowUserProfileAction;

final class ProfileFieldSubscriber
{
    #[ShowUserProfileAction]
    #[EditUserProfileAction]
    public function renderField(\WP_User $user): void
    {
        ?>
        <h3><?php esc_html_e('Additional Profile Information', 'my-plugin'); ?></h3>
        <table class="form-table">
            <tr>
                <th><label for="bio_extended"><?php esc_html_e('Extended Bio', 'my-plugin'); ?></label></th>
                <td>
                    <textarea name="bio_extended" id="bio_extended" rows="5" cols="30"><?php
                        echo esc_textarea(get_user_meta($user->ID, 'bio_extended', true));
                    ?></textarea>
                </td>
            </tr>
        </table>
        <?php
    }

    #[PersonalOptionsUpdateAction]
    #[EditUserProfileUpdateAction]
    public function saveField(int $userId): void
    {
        if (current_user_can('edit_user', $userId) && isset($_POST['bio_extended'])) {
            update_user_meta($userId, 'bio_extended', sanitize_textarea_field($_POST['bio_extended']));
        }
    }
}
```

## Custom update server

Gets the update information and the plugin details from your own server. `UpdateClient` is your own class that queries the server.

```php
use WPPack\Component\Hook\Attribute\Plugin\Filter\PluginsApiFilter;
use WPPack\Component\Hook\Attribute\Plugin\Filter\PreSetSiteTransientUpdatePluginsFilter;

final class UpdateSubscriber
{
    private const PLUGIN = 'my-plugin/my-plugin.php';

    public function __construct(
        private readonly UpdateClient $client,
    ) {}

    #[PreSetSiteTransientUpdatePluginsFilter]
    public function addUpdate(mixed $transient): mixed
    {
        if (empty($transient->checked[self::PLUGIN])) {
            return $transient;
        }

        $update = $this->client->fetchUpdate();
        if (version_compare($update->new_version, $transient->checked[self::PLUGIN], '>')) {
            $transient->response[self::PLUGIN] = $update;
        }

        return $transient;
    }

    #[PluginsApiFilter]
    public function overrideDetails(mixed $result, string $action, object $args): mixed
    {
        return $action === 'plugin_information' && ($args->slug ?? '') === 'my-plugin'
            ? $this->client->fetchDetails()
            : $result;
    }
}
```
