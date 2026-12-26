# Security named hook attributes

English | [日本語](../../ja/components/hook/security.md)

Attributes for the hooks of authentication, passwords and capabilities. The namespaces are `WPPack\Component\Hook\Attribute\Security\Action` and `WPPack\Component\Hook\Attribute\Security\Filter`. For usage, see [Hook](README.md).

## Actions

| Attribute | WordPress hook | Description |
|---|---|---|
| `#[WpLoginAction]` | `wp_login` | Run after a successful login |
| `#[WpLoginFailedAction]` | `wp_login_failed` | Run after a failed login |
| `#[WpLogoutAction]` | `wp_logout` | Run after logout |
| `#[PasswordResetAction]` | `password_reset` | Run before a password is reset |
| `#[RetrievePasswordAction]` | `retrieve_password` | Run when a password reset is requested |

## Filters

| Attribute | WordPress hook | Description |
|---|---|---|
| `#[AuthenticateFilter]` | `authenticate` | Change the result of the authentication |
| `#[DetermineCurrentUserFilter]` | `determine_current_user` | Change the current user |
| `#[CheckPasswordFilter]` | `check_password` | Change the result of the password check |
| `#[UserHasCapFilter]` | `user_has_cap` | Change the capabilities of a user |
| `#[MapMetaCapFilter]` | `map_meta_cap` | Change the mapping of meta capabilities |

## Notes

For examples of `user_has_cap` and `map_meta_cap`, see [Role](role.md).

## Example

```php
use WPPack\Component\Hook\Attribute\Security\Action\WpLoginAction;
use WPPack\Component\Hook\Attribute\Security\Action\WpLoginFailedAction;
use WPPack\Component\Hook\Attribute\Security\Filter\AuthenticateFilter;

// Reject IP addresses for 15 minutes after five failed logins
final class LoginLimitSubscriber
{
    // Run after the core password authentication (priority 20) and override its result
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
