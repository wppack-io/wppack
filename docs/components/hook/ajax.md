# Ajax named hook attributes

English | [日本語](../../ja/components/hook/ajax.md)

Attributes for the hooks of the requests to `admin-ajax.php`. The namespace is `WPPack\Component\Hook\Attribute\Ajax\Action`. For usage, see [Hook](README.md).

## Actions

| Attribute | WordPress hook | Description |
|---|---|---|
| `#[WpAjaxAction(string $action)]` | `wp_ajax_{action}` | Handle requests of logged-in users |
| `#[WpAjaxNoprivAction(string $action)]` | `wp_ajax_nopriv_{action}` | Handle requests of logged-out users |
| `#[CheckAjaxRefererAction]` | `check_ajax_referer` | Run when the Ajax referer is checked |

## Notes

`action` is the name of the Ajax action. The `wp_ajax_*` actions pass no values to the callback. Read the request from `$_POST`, or with `Request::createFromGlobals()` of [HttpFoundation](../http-foundation/README.md), instead of from method arguments.

## Example

```php
use Psr\Log\LoggerInterface;
use WPPack\Component\Hook\Attribute\Ajax\Action\CheckAjaxRefererAction;
use WPPack\Component\Hook\Attribute\Ajax\Action\WpAjaxAction;

final class UserPreferenceSubscriber
{
    public function __construct(
        private readonly LoggerInterface $logger,
    ) {}

    #[WpAjaxAction('save_user_preference')]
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

    #[CheckAjaxRefererAction]
    public function logFailedCheck(int|string $action, int|false $result): void
    {
        if ($result === false) {
            $this->logger->warning('Ajax referer check failed', ['action' => $action]);
        }
    }
}
```

More examples: [Ajax search with and without login](examples.md#ajax-search-with-and-without-login)
