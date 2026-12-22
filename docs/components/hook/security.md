# Security named hook attributes

English | [日本語](../../ja/components/hook/security.md)

> Recommended location for subscribers that use named hooks: `src/Security/Subscriber/`

## Authentication hooks

```php
#[WpLoginAction(priority: 10)]              // After a successful login
#[WpLoginFailedAction(priority: 10)]        // After a failed login
#[AuthenticateFilter(priority: 10)]         // Change the authentication process
#[WpLogoutAction(priority: 10)]             // After logout
#[DetermineCurrentUserFilter(priority: 10)] // Filter the current user
```

## Password hooks

```php
#[PasswordResetAction(priority: 10)]        // Before a password is reset
#[RetrievePasswordAction(priority: 10)]     // When a password reset is requested
#[CheckPasswordFilter(priority: 10)]        // Filter the result of the password check
```

## Capability hooks

```php
#[UserHasCapFilter(priority: 10)]           // Filter user capabilities
#[MapMetaCapFilter(priority: 10)]           // Map meta capabilities
```

## Example: authentication security system

```php
use WPPack\Component\Hook\Attribute\Security\Action\WpLoginAction;
use WPPack\Component\Hook\Attribute\Security\Action\WpLoginFailedAction;
use WPPack\Component\Hook\Attribute\Security\Filter\AuthenticateFilter;
use WPPack\Component\Hook\Attribute\Security\Filter\UserHasCapFilter;

class SecuritySystem
{
    // Run after the core password authentication (priority 20) and override its result
    #[AuthenticateFilter(priority: 30)]
    public function enforceRateLimiting($user, string $username, string $password)
    {
        $ip = $this->getClientIp();
        if ($this->rateLimiter->isBlocked($ip)) {
            return new \WP_Error('rate_limit', 'Too many login attempts.');
        }
        return $user;
    }

    #[WpLoginAction(priority: 10)]
    public function onSuccessfulLogin(string $userLogin, \WP_User $user): void
    {
        $this->rateLimiter->clear($this->getClientIp());
    }

    #[WpLoginFailedAction(priority: 10)]
    public function onFailedLogin(string $username, \WP_Error $error): void
    {
        $this->rateLimiter->recordFailure($this->getClientIp());
    }

    #[UserHasCapFilter(priority: 10)]
    public function enforceCapabilitySecurity(
        array $allcaps,
        array $caps,
        array $args,
        \WP_User $user,
    ): array {
        $sensitiveCaps = ['delete_plugins', 'delete_themes', 'edit_users'];
        if (array_intersect($caps, $sensitiveCaps)) {
            if (!$this->hasRecentVerification($user->ID)) {
                return [];
            }
        }
        return $allcaps;
    }
}
```
