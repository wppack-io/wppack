# Security Named Hook アトリビュート

[English](../../../components/hook/security.md) | 日本語

認証、パスワード、権限のフックに対応するアトリビュートです。名前空間は `WPPack\Component\Hook\Attribute\Security\Action` と `WPPack\Component\Hook\Attribute\Security\Filter` です。使い方は [Hook](README.md) を参照してください。

## アクション

| アトリビュート | WordPress フック | 説明 |
|---|---|---|
| `#[WpLoginAction]` | `wp_login` | ログインの成功後に処理を実行する |
| `#[WpLoginFailedAction]` | `wp_login_failed` | ログインの失敗後に処理を実行する |
| `#[WpLogoutAction]` | `wp_logout` | ログアウト後に処理を実行する |
| `#[PasswordResetAction]` | `password_reset` | パスワードのリセット前に処理を実行する |
| `#[RetrievePasswordAction]` | `retrieve_password` | パスワードのリセットが要求された時に処理を実行する |

## フィルター

| アトリビュート | WordPress フック | 説明 |
|---|---|---|
| `#[AuthenticateFilter]` | `authenticate` | 認証の結果を変更する |
| `#[DetermineCurrentUserFilter]` | `determine_current_user` | 現在のユーザーを変更する |
| `#[CheckPasswordFilter]` | `check_password` | パスワードの照合結果を変更する |
| `#[UserHasCapFilter]` | `user_has_cap` | ユーザーの権限を変更する |
| `#[MapMetaCapFilter]` | `map_meta_cap` | メタ権限の対応付けを変更する |

## 使用上の補足

`user_has_cap` と `map_meta_cap` の例は、[Role](role.md) を参照してください。

## 例

```php
use WPPack\Component\Hook\Attribute\Security\Action\WpLoginAction;
use WPPack\Component\Hook\Attribute\Security\Action\WpLoginFailedAction;
use WPPack\Component\Hook\Attribute\Security\Filter\AuthenticateFilter;

// ログインに 5 回失敗した IP アドレスを 15 分間拒否する
final class LoginLimitSubscriber
{
    // コアのパスワード認証（優先度 20）より後に実行し、結果を上書きする
    #[AuthenticateFilter(priority: 30)]
    public function rejectBlockedAddress(
        null|\WP_User|\WP_Error $user,
        string $username,
        string $password,
    ): null|\WP_User|\WP_Error {
        return (int) get_transient($this->key()) >= 5
            ? new \WP_Error('rate_limit', __('Too many login attempts.', 'my-plugin'))
            : $user;
    }

    #[WpLoginAction]
    public function onLogin(string $userLogin, \WP_User $user): void
    {
        delete_transient($this->key());
    }

    #[WpLoginFailedAction]
    public function onLoginFailed(string $username, \WP_Error $error): void
    {
        set_transient($this->key(), (int) get_transient($this->key()) + 1, 15 * MINUTE_IN_SECONDS);
    }

    private function key(): string
    {
        return 'login_failures_' . md5($_SERVER['REMOTE_ADDR'] ?? '');
    }
}
```
