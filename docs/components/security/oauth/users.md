# OAuth users

English | [日本語](../../../ja/components/security/oauth/users.md)

Which WordPress user an IdP account logs in as. This is configured in `OAuthUserResolver`.

## How the user is found

```mermaid
flowchart TB
    start(["Authenticated at the IdP"]) --> bound{"Is a user linked<br/>already?"}
    bound -->|"Yes"| login(["Log in as that user"])
    bound -->|"No"| email{"Is there a user with<br/>the same email address?"}
    email -->|"Yes"| policy{"Does existingUserLinking<br/>allow it?"}
    policy -->|"Yes"| link["Save the link"] --> login
    policy -->|"No"| fail(["The login fails"])
    email -->|"No"| prov{"Is autoProvision on?"}
    prov -->|"Yes"| create["Create the user"] --> login
    prov -->|"No"| fail
```

A link uses the identifier that the IdP issues for each account (the subject ID). Once linked, the account logs in as the same user even if its email address changes at the IdP.

A user whose login name merely equals the subject ID is not linked. The login fails in that case.

## Settings

```php
use WPPack\Component\Security\Authentication\ExistingUserLinking;
use WPPack\Component\Security\Bridge\OAuth\UserResolution\OAuthUserResolver;

$userResolver = new OAuthUserResolver(
    providerName: 'google',               // provider name (used in the meta key)
    userRepository: $userRepository,       // UserRepositoryInterface
    sanitizer: $sanitizer,                 // Sanitizer
    autoProvision: true,                   // JIT provisioning (default: false)
    emailClaim: 'email',                   // email address claim
    firstNameClaim: 'given_name',          // first name claim (OIDC standard)
    lastNameClaim: 'family_name',          // last name claim (OIDC standard)
    displayNameClaim: 'name',              // display name claim
    dispatcher: $eventDispatcher,          // for the provisioning events
    existingUserLinking: ExistingUserLinking::VerifiedEmail,
);
```

A field whose `firstNameClaim`, `lastNameClaim` or `displayNameClaim` is `null` is neither saved nor updated.

## Linking to existing users

`existingUserLinking` sets when a first login is linked to an existing user with the same email address.

| Value | Behavior |
|---|---|
| `ExistingUserLinking::VerifiedEmail` (default) | Links only when the `email_verified` claim is `true` (including the string `"true"` of Cognito) |
| `ExistingUserLinking::Email` | Links when the email address matches. Use it only when the IdP verifies email addresses |
| `ExistingUserLinking::Never` | Does not link. Existing users link after logging in |

> [!WARNING]
> Use `Email` only when the IdP verifies who owns an email address. With an IdP that accepts any address, someone who registers the address of an administrator can log in as that administrator.

- Providers that do not return `email_verified`, such as GitHub, link nobody with the default setting.
- When `emailClaim` names a claim other than `email`, the address is not treated as verified.
- A user who is linked to another account under the same provider name is not linked.

## Linking after login

A logged-in user can link an IdP account to their own account. Use this when the email addresses differ, or with `Never`.

```php
use WPPack\Component\Security\Bridge\OAuth\OAuthAuthorizeController;

$url = add_query_arg([
    'link' => '1',
    '_wpnonce' => wp_create_nonce(OAuthAuthorizeController::LINK_NONCE_ACTION),
], home_url('/oauth/google/authorize'));
```

When it is done, the user returns to the profile screen (or the URL in `return_to`).

| Result | Parameter added to the destination |
|---|---|
| Success | `oauth_linked=1` |
| Failure | `oauth_link_error=1` |

It fails in these cases:

- The account is linked to another user
- The user is linked to another account already (unlink it first)
- The link is completed in a browser other than the one that started it

Without a logged-in user or a valid nonce, the start returns 403.

To unlink, delete the user meta.

```php
use WPPack\Component\Security\Bridge\OAuth\UserResolution\OAuthUserResolver;

delete_user_meta($userId, OAuthUserResolver::subjectMetaKey('google'));
```

Call `BrowserBinding::forget()` on logout. This keeps a link left open at the IdP from being completed with the account of the next person to log in with the same browser.

```php
use WPPack\Component\Security\Authentication\BrowserBinding;
use WPPack\Component\Security\Bridge\OAuth\OAuthEntryPoint;

add_action('wp_logout', static function (): void {
    (new BrowserBinding(OAuthEntryPoint::BINDING_COOKIE_NAME))->forget();
});
```

## Creating users automatically

With `autoProvision: true`, a user who does not exist is created. Everyone with an account at the IdP can then become a user, so limit who can log in, for example with `hostedDomain` of Google or the tenant ID of Entra ID.

The role is the "New User Default Role" of WordPress. To assign roles according to information from the IdP, use the [Role Provisioning plugin](../../../plugins/role-provisioning-plugin.md).

## What is saved

| Saved in | Content | Updated |
|---|---|---|
| First name, last name, display name | The corresponding claims | On every login |
| Email address | The claim in `emailClaim` | Only when the user is created |
| User meta `_wppack_oauth_sub_{providerName}` | The subject ID | When linked |
| User meta `_wppack_oauth_claims_{providerName}` | All claims (JSON) | On every login |
| User meta `_wppack_sso_provider` | The provider name | On every login |

## Finding the user in your own way

Implement `OAuthUserResolverInterface` and pass it to `OAuthAuthenticator` as `userResolver`. Throw an `AuthenticationException` when there is no such user.

```php
interface OAuthUserResolverInterface
{
    /**
     * @param array<string, mixed> $claims
     */
    public function resolveUser(string $subject, array $claims): \WP_User;

    /**
     * A link started by a logged-in user
     *
     * @param array<string, mixed> $claims
     */
    public function linkUser(\WP_User $user, string $subject, array $claims): \WP_User;
}
```
