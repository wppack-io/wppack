# SAML users

English | [日本語](../../../ja/components/security/saml/users.md)

Which WordPress user an IdP account logs in as, and what is saved. This is configured in `SamlUserResolver`.

## How the user is found

```mermaid
flowchart TB
    start(["The Response is valid"]) --> bound{"Is a user linked<br/>to the NameID?"}
    bound -->|"Yes"| login(["Log in as that user"])
    bound -->|"No"| found{"Is there a user with the same<br/>email address or login name?"}
    found -->|"Yes"| policy{"Are the conditions<br/>for linking met?"}
    policy -->|"Yes"| link["Save the link"] --> login
    policy -->|"No"| fail(["The login fails"])
    found -->|"No"| prov{"Is autoProvision on?"}
    prov -->|"Yes"| create["Create the user"] --> login
    prov -->|"No"| fail
```

The NameID is the value with which the IdP identifies the user. On a multisite, users are searched on the whole network.

## Settings

```php
use WPPack\Component\Security\Authentication\ExistingUserLinking;
use WPPack\Component\Security\Bridge\SAML\UserResolution\SamlAttributeMapping;
use WPPack\Component\Security\Bridge\SAML\UserResolution\SamlUserResolver;

$userResolver = new SamlUserResolver(
    userRepository: $userRepository,     // UserRepositoryInterface
    sanitizer: $sanitizer,               // Sanitizer
    autoProvision: true,                 // create users who do not exist (default: false)
    emailAttribute: 'email',             // name of the email address attribute
    firstNameAttribute: 'firstName',     // name of the first name attribute
    lastNameAttribute: 'lastName',       // name of the last name attribute
    displayNameAttribute: 'displayName', // name of the display name attribute
    customMappings: [                    // custom attribute mappings
        new SamlAttributeMapping('department', 'department'),
        new SamlAttributeMapping('employeeNumber', 'employee_number'),
    ],
    dispatcher: $eventDispatcher,        // EventDispatcher (for the mapping event)
    existingUserLinking: ExistingUserLinking::Never,
    linkProvisionedUsers: true,          // link users created by SCIM
);
```

A field whose `firstNameAttribute`, `lastNameAttribute` or `displayNameAttribute` is `null` is neither saved nor updated.

## Linking to existing users

`existingUserLinking` sets whether a first login is linked to an existing user with the same email address.

| Value | Behavior |
|---|---|
| `ExistingUserLinking::Never` (default) | Does not link. Existing users [link after logging in](#linking-after-login) |
| `ExistingUserLinking::Email` | Links when the email address matches |

> [!WARNING]
> Use `Email` only with an IdP where only its administrators can change email addresses. With an IdP that accepts any address, someone who registers the address of an administrator can log in as that administrator.

- SAML has no attribute that tells whether an email address is verified, so `ExistingUserLinking::VerifiedEmail` links nobody.
- A user whose login name merely equals the NameID is not linked, except users created by SCIM.
- A user who is linked to another NameID is not linked.

Once the IdP replaces the login page, existing users who are not linked can no longer log in. Have them link first, or use `Email`.

### Users created by SCIM

A user created by [SCIM](../../scim/README.md) is linked when the `userName` equals the NameID, whatever `existingUserLinking` says. If SCIM and SAML use different IdPs, turn this off with `linkProvisionedUsers: false`.

## Linking after login

A logged-in user can link an IdP account to their own account. Verify a nonce where the link points to, and send the user to the URL of `getLinkUrl()`.

```php
add_action('admin_post_link_saml', static function () use ($entryPoint): void {
    check_admin_referer('link_saml');

    wp_redirect($entryPoint->getLinkUrl(wp_get_current_user()));
    exit;
});

// The link to show, on the profile screen for example
$url = wp_nonce_url(admin_url('admin-post.php?action=link_saml'), 'link_saml');
```

When it is done, the user returns to the profile screen (or the URL in the second argument of `getLinkUrl()`).

| Result | Parameter added to the destination |
|---|---|
| Success | `saml_linked=1` |
| Failure | `saml_link_error=1` |

It fails in these cases:

- The account is linked to another user
- The user is linked to another account already (unlink it first)
- The link is completed in a browser other than the one that started it
- The site does not use HTTPS

To unlink, delete the user meta.

```php
use WPPack\Component\Security\Bridge\SAML\UserResolution\SamlUserResolver;

delete_user_meta($userId, SamlUserResolver::NAMEID_META_KEY);
```

Call `BrowserBinding::forget()` on logout. This keeps a link left open at the IdP from being completed with the account of the next person to log in with the same browser.

```php
use WPPack\Component\Security\Authentication\BrowserBinding;
use WPPack\Component\Security\Bridge\SAML\SamlEntryPoint;

add_action('wp_logout', static function (): void {
    (new BrowserBinding(SamlEntryPoint::BINDING_COOKIE_NAME))->forget();
});
```

## Creating users automatically

With `autoProvision: true`, a user who does not exist is created. The login name is the NameID. The role is the "New User Default Role" of WordPress.

To assign roles according to attributes such as groups, use the [Role Provisioning plugin](../../../plugins/role-provisioning-plugin.md), or set `$userdata['role']` in [the event before the attributes are saved](#changing-values-before-they-are-saved).

## Saving attributes

| Saved in | Content |
|---|---|
| Email address, first name, last name, display name | The attributes set in `SamlUserResolver` |
| User meta of `customMappings` | The first value of the attribute |
| User meta `_wppack_saml_attributes` | All attributes (JSON) |

They are updated on every login. If the update fails, for example because another user has the email address, the login fails.

Values are sanitized with `sanitize_user()`, `sanitize_email()` and `sanitize_text_field()` of WordPress before they are saved.

### Changing values before they are saved

A listener of `SamlUserAttributesMappedEvent` can add or change the values to save: `$userdata` (the argument of `wp_insert_user()`) and `$userMeta`. This is also the way to save attributes as user meta with the SAML Login plugin.

```php
use WPPack\Component\EventDispatcher\Attribute\AsEventListener;
use WPPack\Component\Security\Bridge\SAML\Event\SamlUserAttributesMappedEvent;

final class CustomSamlAttributeListener
{
    #[AsEventListener(event: SamlUserAttributesMappedEvent::class)]
    public function onAttributesMapped(SamlUserAttributesMappedEvent $event): void
    {
        $attributes = $event->getAttributes();
        $userMeta = $event->getUserMeta();

        // Write a SAML attribute to custom meta
        $costCenter = $attributes['costCenter'][0] ?? null;
        if ($costCenter !== null) {
            $userMeta['cost_center'] = sanitize_text_field($costCenter);
            $event->setUserMeta($userMeta);
        }

        // New users only
        if ($event->isNewUser()) {
            $userMeta['onboarding_status'] = 'pending';
            $event->setUserMeta($userMeta);
        }
    }
}
```

## Finding the user in your own way

Implement `SamlUserResolverInterface` and pass it to `SamlAuthenticator` as `userResolver`. Throw an `AuthenticationException` when there is no such user.

```php
use WPPack\Component\Security\Bridge\SAML\UserResolution\SamlUserResolverInterface;
use WPPack\Component\Security\Exception\AuthenticationException;

final class EmployeeNumberUserResolver implements SamlUserResolverInterface
{
    public function resolveUser(string $nameId, array $attributes): \WP_User
    {
        // Find the user by the employee number in user meta
        $employeeNumber = $attributes['employeeNumber'][0] ?? '';
        $users = $employeeNumber !== ''
            ? get_users(['meta_key' => 'employee_number', 'meta_value' => $employeeNumber, 'number' => 1])
            : [];

        return $users[0] ?? throw new AuthenticationException('Unknown employee.');
    }

    public function linkUser(\WP_User $user, string $nameId, array $attributes): \WP_User
    {
        throw new AuthenticationException('Linking is not supported.');
    }
}
```
