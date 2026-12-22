# Ajax named hook attributes

English | [日本語](../../ja/components/hook/ajax.md)

Named hook attributes for hooks of WordPress Ajax requests (handler registration for logged-in and logged-out users, referer checks, and more).

> Recommended location for subscribers that use named hooks: `src/Ajax/Subscriber/`

## Actions

| Attribute | WordPress hook | Description |
|---|---|---|
| `#[WpAjaxAction(action: 'my_action')]` | `wp_ajax_{action}` | Ajax handler for logged-in users |
| `#[WpAjaxNoprivAction(action: 'my_action')]` | `wp_ajax_nopriv_{action}` | Ajax handler for logged-out users |
| `#[CheckAjaxRefererAction]` | `check_ajax_referer` | Run when the Ajax referer is checked |

> `WpAjaxAction` and `WpAjaxNoprivAction` take the Ajax action name in the required `action` parameter. The name is expanded to the WordPress hook name `wp_ajax_{action}` / `wp_ajax_nopriv_{action}`.

## Filters

There are no filter attributes for admin Ajax.

## Code examples

### Ajax handler for logged-in users

```php
<?php

declare(strict_types=1);

namespace App\Ajax\Subscriber;

use WPPack\Component\Hook\Attribute\Ajax\Action\WpAjaxAction;

final class UserPreferenceAjaxSubscriber
{
    #[WpAjaxAction(action: 'save_user_preference')]
    public function savePreference(): void
    {
        check_ajax_referer('user_preference_nonce', 'nonce');

        $key = sanitize_key($_POST['key'] ?? '');
        $value = sanitize_text_field($_POST['value'] ?? '');

        if ($key === '' || $value === '') {
            wp_send_json_error(['message' => __('Invalid parameters.', 'my-plugin')], 400);
        }

        update_user_meta(get_current_user_id(), "preference_{$key}", $value);

        wp_send_json_success(['message' => __('Preference saved.', 'my-plugin')]);
    }
}
```

### Handler for both logged-in and logged-out users

```php
<?php

declare(strict_types=1);

namespace App\Ajax\Subscriber;

use WPPack\Component\Hook\Attribute\Ajax\Action\WpAjaxAction;
use WPPack\Component\Hook\Attribute\Ajax\Action\WpAjaxNoprivAction;

final class SearchAjaxSubscriber
{
    #[WpAjaxAction(action: 'live_search')]
    #[WpAjaxNoprivAction(action: 'live_search')]
    public function handleLiveSearch(): void
    {
        check_ajax_referer('live_search_nonce', 'nonce');

        $query = sanitize_text_field($_GET['q'] ?? '');
        if (mb_strlen($query) < 2) {
            wp_send_json_error(['message' => __('Query too short.', 'my-plugin')], 400);
        }

        $results = new \WP_Query([
            'post_type' => 'post',
            'post_status' => 'publish',
            's' => $query,
            'posts_per_page' => 10,
        ]);

        $items = array_map(
            fn(\WP_Post $post) => [
                'id' => $post->ID,
                'title' => $post->post_title,
                'url' => get_permalink($post),
                'excerpt' => wp_trim_words($post->post_excerpt ?: $post->post_content, 20),
            ],
            $results->posts
        );

        wp_send_json_success(['items' => $items, 'total' => $results->found_posts]);
    }
}
```

### Customize the Ajax referer check

```php
<?php

declare(strict_types=1);

namespace App\Ajax\Subscriber;

use Psr\Log\LoggerInterface;
use WPPack\Component\Hook\Attribute\Ajax\Action\CheckAjaxRefererAction;

final class AjaxSecuritySubscriber
{
    public function __construct(
        private readonly LoggerInterface $logger,
    ) {}

    #[CheckAjaxRefererAction]
    public function onCheckAjaxReferer(int|string $action, int|false $result): void
    {
        if ($result === false) {
            // Log the failed referer check
            $this->logger->warning('Ajax referer check failed', [
                'action' => $action,
                'ip' => $_SERVER['REMOTE_ADDR'] ?? 'unknown',
            ]);
        }
    }
}
```
