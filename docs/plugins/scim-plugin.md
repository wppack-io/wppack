# ScimPlugin

English | [日本語](../ja/plugins/scim-plugin.md)

A plugin that integrates SCIM 2.0 provisioning into WordPress. It uses the `wppack/scim` component and provides configuration through constants, environment variables or the admin, DI container integration and Bearer token authentication.

## Overview

ScimPlugin makes the SCIM 2.0 provisioning of `wppack/scim` available as a WordPress plugin:

- **User provisioning**: Creates, updates, deactivates and deletes users automatically from the IdP
- **Group management**: Creates, updates and deletes SCIM Groups as WordPress roles
- **Bearer token authentication**: Stateless API authentication
- **Configuration**: Through `define()` in `wp-config.php`, environment variables or the admin
- **Events**: Dispatches provisioning lifecycle events
- **Multisite support**: Routes are registered on the main site only; role definitions are propagated to every site

## Architecture

### Packages

```
wppack/security              ← Authentication foundation (AuthenticationManager, StatelessAuthenticatorInterface)
    ↑
wppack/scim                  ← SCIM 2.0 implementation (Controller, Repository, Mapper, Filter, Patch)
    ↑
wppack/scim-plugin           ← WordPress integration (DI, authentication, settings)
```

### Layers

```
src/Plugin/ScimPlugin/
├── wppack-scim.php                               ← Bootstrap (Kernel::registerPlugin)
├── src/
│   ├── ScimPlugin.php                            ← PluginInterface implementation
│   ├── Admin/
│   │   ├── ScimSettingsPage.php                  ← Settings page UI (WordPress Components)
│   │   └── ScimSettingsController.php            ← Settings REST API
│   ├── Configuration/
│   │   └── ScimConfiguration.php                 ← Settings VO (constants / environment variables / options)
│   └── DependencyInjection/
│       └── ScimPluginServiceProvider.php          ← Service registration
└── tests/
```

## Provisioning flow

### User CREATE

```
┌─ IdP ───────────────────────────────────────────┐
│                                                 │
│  1. POST /wp-json/scim/v2/Users                 │
│     Authorization: Bearer {token}               │
│     Body: { userName, emails, name, ... }       │
│                                                 │
│  2. ScimBearerAuthenticator                     │
│     → Verify the token with hash_equals()       │
│     → Create a ServiceToken (token-based        │
│       authorization)                            │
│                                                 │
│  3. UserController::create()                    │
│     → Check that userName and emails are given  │
│     → UserAttributeMapper::toWordPress()        │
│     → Check for a duplicate externalId          │
│     → Check for a duplicate userName            │
│     → ScimUserRepository::create()              │
│                                                 │
│  4. Dispatch UserProvisionedEvent               │
│                                                 │
│  5. HTTP 201 + SCIM User JSON + Location header │
│                                                 │
└─────────────────────────────────────────────────┘
```

### User UPDATE / PATCH

```
┌─ IdP ───────────────────────────────────────────┐
│                                                 │
│  PUT  /wp-json/scim/v2/Users/{id}               │
│  PATCH /wp-json/scim/v2/Users/{id}              │
│                                                 │
│  → Check userName immutability                  │
│  → Apply the changes with PatchProcessor (PATCH)│
│  → UserAttributeMapper::toWordPress()           │
│  → active=false → deactivate()                  │
│  → active set back to true → reactivate()       │
│  → UserUpdatedEvent, and depending on the change│
│    UserDeactivatedEvent / UserReactivatedEvent  │
│                                                 │
└─────────────────────────────────────────────────┘
```

### Group CRUD

```
┌─ IdP ───────────────────────────────────────────┐
│                                                 │
│  SCIM Group = WordPress role                    │
│                                                 │
│  POST   /scim/v2/Groups     → create role       │
│  PUT    /scim/v2/Groups/{id} → update role      │
│  PATCH  /scim/v2/Groups/{id} → add/remove       │
│                                members          │
│  DELETE /scim/v2/Groups/{id} → delete role      │
│                                                 │
│  When members change:                           │
│  → GroupMembershipChangedEvent(added, removed)  │
│                                                 │
└─────────────────────────────────────────────────┘
```

> **Membership and roles**
>
> - SCIM group membership is stored as user meta (`_wppack_scim_group_{roleName} = '1'`)
> - Adding or removing members does not affect WordPress role assignment (metadata only)
> - To assign roles by membership, write a listener for `GroupMembershipChangedEvent` (`getRoleName()`, `getAdded()`, `getRemoved()`)
> - Deactivating a user (`active=false`) removes their roles with `set_role('')` on every site they belong to, blocks logins (password, SSO and passkey), destroys their sessions and, on a multisite, sets the `deleted` flag in `wp_users`
> - Reactivating a user (`active=true`) assigns `SCIM_DEFAULT_ROLE` on the sites they belong to without a role (the roles from before the deactivation do not come back)

> **Combining with SSO**
>
> A user created by SCIM is linked at their first SAML login if the SAML NameID equals their login name (`userName`), even with `SAML_LINK_EXISTING_USERS=never`. OAuth has no such handling, so on an SSO-only site check the provider's `link_existing_users` ([OAuth Login plugin](./oauth-login-plugin.md)).

## Custom attribute mapping

In addition to the default SCIM attribute mapping, custom SCIM attributes can be mapped to WordPress user meta.

### Declarative mapping (ScimAttributeMapping)

`ScimAttributeMapping` maps the name of a SCIM attribute at the top level of the resource to a WordPress meta key:

```php
use WPPack\Component\Scim\Mapping\ScimAttributeMapping;
use WPPack\Component\Scim\Mapping\UserAttributeMapper;

// Override in a custom ServiceProvider
$builder->findDefinition(UserAttributeMapper::class)
    ->setArgument('$customMappings', [
        new ScimAttributeMapping('userType', 'user_type'),
        new ScimAttributeMapping('preferredLanguage', 'preferred_language'),
    ]);
```

Only attributes with a string value are mapped. They are sanitized with `sanitize_text_field()` and saved as user meta. The saved values are also part of the data that PATCH changes are applied to. They are not included in SCIM responses.

Nested attributes, such as those of the Enterprise extension (`urn:ietf:params:scim:schemas:extension:enterprise:2.0:User`), cannot be mapped this way. Handle them with the event below.

### Customizing with events

For logic the declarative mapping cannot express, such as conditions or combining values, use an event listener:

```php
use WPPack\Component\EventDispatcher\Attribute\AsEventListener;
use WPPack\Component\Scim\Event\ScimUserAttributesMappedEvent;

final class CustomScimMapper
{
    #[AsEventListener]
    public function __invoke(ScimUserAttributesMappedEvent $event): void
    {
        $scim = $event->getScimAttributes();
        $meta = $event->getMeta();

        // Conditional mapping
        if (isset($scim['title']) && str_contains($scim['title'], 'Manager')) {
            $meta['is_manager'] = '1';
        }

        // Nested attribute (Enterprise extension)
        $department = $scim['urn:ietf:params:scim:schemas:extension:enterprise:2.0:User']['department'] ?? null;
        if (is_string($department)) {
            $meta['department'] = sanitize_text_field($department);
        }

        $event->setMeta($meta);
    }
}
```

Register the listener class as a service in the DI container. See the [Scim component documentation](../ja/components/scim/README.md#カスタム属性マッピング) (Japanese) for details.

## Dependencies

| Package | Purpose |
|-----------|------|
| wppack/scim | SCIM 2.0 core implementation (Controller, Repository, Mapper, Filter) |
| wppack/security | Authentication foundation (AuthenticationManager, StatelessAuthenticatorInterface) |
| wppack/dependency-injection | DI container |
| wppack/event-dispatcher | Event system |
| wppack/http-foundation | Request/Response abstraction |
| wppack/kernel | Plugin bootstrap (PluginInterface) |
| wppack/rest | REST API endpoint registration (RestRegistry) |
| wppack/site | Multisite support (BlogSwitcher) |
| wppack/user | User repository (UserRepositoryInterface) |

## Namespace

```
WPPack\Plugin\ScimPlugin\
```

## Settings

### Environment variables

Configure the plugin with `define()` in `wp-config.php`. Environment variables (those `getenv()` can read) are supported too. While `SCIM_BEARER_TOKEN` is not set anywhere, the SCIM endpoints are not registered.

Precedence: **constant > environment variable > option (network option on a multisite) > default**

#### Required

| Variable | Description |
|------|------|
| `SCIM_BEARER_TOKEN` | Bearer token for SCIM API authentication |

#### Optional

| Variable | Default | Description |
|------|-----------|------|
| `SCIM_AUTO_PROVISION` | `true` | Allows SCIM to create users (`false` refuses creation with 403; updates and deactivation still work) |
| `SCIM_DEFAULT_ROLE` | `subscriber` | Role assigned on creation and reactivation |
| `SCIM_ALLOW_GROUP_MANAGEMENT` | `true` | Allows SCIM to create, update and delete groups (roles) |
| `SCIM_ALLOW_USER_DELETION` | `false` | Allows permanent user deletion (false = deactivate only) |
| `SCIM_MAX_RESULTS` | `100` | Maximum number of results of a list request (1 to 1000) |

### Example

```php
// wp-config.php
define('SCIM_BEARER_TOKEN', 'your-secure-random-token');
define('SCIM_DEFAULT_ROLE', 'subscriber');
define('SCIM_ALLOW_USER_DELETION', false);
```

## Endpoints

| Method | Endpoint | Description |
|---------|--------------|------|
| GET | `/wp-json/scim/v2/ServiceProviderConfig` | Service provider configuration |
| GET | `/wp-json/scim/v2/Schemas` | List of schema definitions |
| GET | `/wp-json/scim/v2/Schemas/{id}` | Get a schema |
| GET | `/wp-json/scim/v2/ResourceTypes` | List of resource type definitions |
| GET | `/wp-json/scim/v2/ResourceTypes/{id}` | Get a resource type |
| GET | `/wp-json/scim/v2/Users` | List users (with filtering and pagination) |
| POST | `/wp-json/scim/v2/Users` | Create a user |
| GET | `/wp-json/scim/v2/Users/{id}` | Get a user |
| PUT | `/wp-json/scim/v2/Users/{id}` | Replace a user |
| PATCH | `/wp-json/scim/v2/Users/{id}` | Partially update a user |
| DELETE | `/wp-json/scim/v2/Users/{id}` | Delete a user (deactivates them with `SCIM_ALLOW_USER_DELETION=false`) |
| GET | `/wp-json/scim/v2/Groups` | List groups |
| POST | `/wp-json/scim/v2/Groups` | Create a group |
| GET | `/wp-json/scim/v2/Groups/{id}` | Get a group |
| PUT | `/wp-json/scim/v2/Groups/{id}` | Replace a group |
| PATCH | `/wp-json/scim/v2/Groups/{id}` | Partially update a group |
| DELETE | `/wp-json/scim/v2/Groups/{id}` | Delete a group |

The Bearer token is accepted only on paths that start with `/wp-json/scim/v2`. Use a permalink structure other than "Plain". Creating a user requires `userName` and `emails`, and `userName` cannot be changed afterwards.

## IdP setup guide

### Entra ID (Azure AD)

1. Azure Portal → Enterprise Applications → create a new application
2. Provisioning → set to Automatic
3. Enter the following:
   - Tenant URL: `https://your-site.com/wp-json/scim/v2`
   - Secret Token: the value of `SCIM_BEARER_TOKEN`

```php
// wp-config.php
define('SCIM_BEARER_TOKEN', 'your-azure-provisioning-token');
```

### Okta

1. Applications → create a SCIM 2.0 application
2. Provisioning → set the Integration:
   - SCIM connector base URL: `https://your-site.com/wp-json/scim/v2`
   - Authentication Mode: HTTP Header
   - Authorization: the value of `SCIM_BEARER_TOKEN`

```php
define('SCIM_BEARER_TOKEN', 'your-okta-provisioning-token');
```

### OneLogin

1. Applications → add a SCIM 2.0 application
2. Configuration:
   - SCIM Base URL: `https://your-site.com/wp-json/scim/v2`
   - SCIM Bearer Token: the value of `SCIM_BEARER_TOKEN`

```php
define('SCIM_BEARER_TOKEN', 'your-onelogin-provisioning-token');
```

## Settings page

The plugin provides a settings page in the admin under **Settings > SCIM**. It is built with WordPress Components (`@wordpress/components`) and uses a custom REST API endpoint (`/wppack/v1/scim/settings`).

### Features

- **Bearer token**: Sets the token for SCIM API authentication
- **Provisioning**: Auto provisioning, default role, group management and user deletion
- **Maximum results**: The maximum number of results of a list request
- **Endpoint URLs**: Shows the URL of each SCIM resource (Users, Groups, etc.)

### Security

- Capability check with `#[IsGranted('manage_options')]`. On a multisite, `manage_network_options` is also required
- The settings are stored in a network option (`get_site_option` / `update_site_option`) and every site uses the same settings. On a multisite, only users with the `manage_network_options` capability (super admins) can change them; site administrators (`manage_options`) cannot. This prevents a site administrator from setting a Bearer token on their own site and provisioning users across the network. The settings page is in the network admin, whether the plugin is activated for the network or per site. On a single site, the settings are stored in `wp_options` and can be changed in the site's admin with `manage_options`.
- Items set by a PHP constant or environment variable are shown as read-only
- The Bearer token is masked in API responses (`ScimConfiguration::MASKED_VALUE`)
- If the masked value is sent back as is, the existing value is kept

### REST API endpoints

| Method | Endpoint | Description |
|---------|--------------|------|
| GET | `/wppack/v1/scim/settings` | Gets the current settings |
| POST | `/wppack/v1/scim/settings` | Saves the settings |

## Security considerations

- **Token management**: Use a random string of sufficient length (64 characters or more recommended) for `SCIM_BEARER_TOKEN`. Injecting it through a secret management service is recommended
- **SensitiveParameter**: `ScimConfiguration::$bearerToken` is protected from leaking into stack traces with `#[\SensitiveParameter]`
- **Constant-time comparison**: `hash_equals()` protects against timing attacks
- **HTTPS required**: The Bearer token is sent in plain text, so require HTTPS in production
- **Token-based authorization**: The SCIM API uses a `ServiceToken` and authorizes with a minimal capability (`scim_provision`) that does not depend on a WordPress user. It is not given broad capabilities such as `manage_options`
- **Deletion control**: The default is `SCIM_ALLOW_USER_DELETION=false` (deactivate only). Permanent deletion has to be enabled explicitly
- **Layered user deactivation**: SCIM meta (`_wppack_scim_active = '0'`) + login block (password, SSO and passkey) + destroyed sessions + roles removed on every site the user belongs to + the `deleted` flag in `wp_users` on a multisite
- **Scope of the login block**: Logins of a deactivated user are refused only while the plugin is active and `SCIM_BEARER_TOKEN` is set. API authentication with an application password is not refused (the roles are already removed). Revoke the user's application passwords as well if necessary
- **Multisite**: The SCIM endpoints are registered on the main site only. Logins of a deactivated user are refused on every site. Role definition CRUD is propagated to every site
