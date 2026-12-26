# Ajax Named Hook アトリビュート

[English](../../../components/hook/ajax.md) | 日本語

`admin-ajax.php` のリクエストのフックに対応するアトリビュートです。名前空間は `WPPack\Component\Hook\Attribute\Ajax\Action` です。使い方は [Hook](README.md) を参照してください。

## アクション

| アトリビュート | WordPress フック | 説明 |
|---|---|---|
| `#[WpAjaxAction(string $action)]` | `wp_ajax_{action}` | ログイン中のユーザーのリクエストを処理する |
| `#[WpAjaxNoprivAction(string $action)]` | `wp_ajax_nopriv_{action}` | ログインしていないユーザーのリクエストを処理する |
| `#[CheckAjaxRefererAction]` | `check_ajax_referer` | Ajax のリファラーの検証時に処理を実行する |

## 使用上の補足

`action` には Ajax のアクション名を指定します。`wp_ajax_*` アクションはコールバックに値を渡しません。リクエストの値は、メソッドの引数ではなく `$_POST` や、[HttpFoundation](../http-foundation/README.md) の `Request::createFromGlobals()` から取得します。

## 例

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

ほかの例: [ログインの有無を問わない Ajax の検索](examples.md#ログインの有無を問わない-ajax-の検索)
