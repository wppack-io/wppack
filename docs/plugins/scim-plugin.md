# ScimPlugin

English | [日本語](../ja/plugins/scim-plugin.md)

Lets an IdP such as Microsoft Entra ID, Okta or OneLogin create, update and deactivate WordPress users and groups automatically. The plugin provides the SCIM 2.0 endpoints to register with the IdP.

```mermaid
flowchart LR
    idp["IdP"] -->|"SCIM 2.0<br/>Bearer token"| api["/wp-json/scim/v2/"]
    api -->|"Users"| user["WordPress users"]
    api -->|"Groups"| role["WordPress roles"]
```

| Goal | Page |
|---|---|
| Connect to an IdP | [Setting up](#setting-up) |
| Look up a setting | [Settings](#settings) |
| See how deactivation and groups behave | [Behavior of users and groups](#behavior-of-users-and-groups) |
| Combine with SSO | [With SSO](#with-sso) |
| Save other attributes as user meta | [Saving other attributes](#saving-other-attributes) |

## Setting up

PHP 8.2 or later and WordPress 7.2 or later are required. Use HTTPS in production to protect the Bearer token. Set the permalinks to anything but "Plain".

```bash
composer require wppack/scim-plugin
```

### 1. Set the Bearer token

Activate the plugin and save the token that authenticates the IdP in **Bearer Token** at **Settings > SCIM**. We recommend a random string of at least 64 characters.

You can also use a constant or environment variable. We recommend an environment variable set from a secret management service.

```php
// wp-config.php
define('SCIM_BEARER_TOKEN', 'your-secure-random-token');
```

Until a token is set, the SCIM endpoints are not registered.

### 2. Configure the IdP

Set the SCIM base URL and the token in the admin of the IdP. On a multisite, use the URL of the main site. **SCIM Endpoints** on the settings page shows the URL of each endpoint.

```
https://example.com/wp-json/scim/v2
```

| IdP | Where | Field for the URL | Field for the token |
|---|---|---|---|
| Microsoft Entra ID | **Provisioning** (choose **Automatic**) of an application created under **Enterprise applications** in the Azure Portal | **Tenant URL** | **Secret Token** |
| Okta | **Provisioning > Integration** of a SCIM 2.0 app (**Authentication Mode** is **HTTP Header**) | **SCIM connector base URL** | **Authorization** |
| OneLogin | **Configuration** of a SCIM 2.0 app | **SCIM Base URL** | **SCIM Bearer Token** |

The users that the IdP sends need `userName` and `emails`. `userName` becomes the login name and cannot be changed after creation.

## Settings

Constants take precedence over environment variables, then come the settings in the admin and the defaults. A field that is set as a constant or environment variable cannot be changed in the admin.

| Field in the admin | Constant or environment variable | Default | Meaning |
|---|---|---|---|
| Bearer Token | `SCIM_BEARER_TOKEN` | (required) | Token that authenticates the IdP |
| Auto Provision | `SCIM_AUTO_PROVISION` | `true` | Allow users to be created. With `false`, creation is refused with 403; updates and deactivation still work |
| Default Role | `SCIM_DEFAULT_ROLE` | `subscriber` | Role assigned on creation and reactivation |
| Allow Group Management | `SCIM_ALLOW_GROUP_MANAGEMENT` | `true` | Allow groups (roles) to be created, updated and deleted |
| Allow User Deletion | `SCIM_ALLOW_USER_DELETION` | `false` | Delete the user on DELETE. With `false`, the user is deactivated |
| Max Results | `SCIM_MAX_RESULTS` | `100` | Maximum number of results in a list (1 to 1000) |

### Multisite

The settings page is in the network admin, and all sites use the same settings. Changing them requires `manage_network_options` in addition to `manage_options`. This prevents the administrator of a site from setting a Bearer token and managing the users of the whole network.

## Behavior of users and groups

- **Deactivation**: when a user is deactivated at the IdP, logins are refused, sessions are destroyed and roles are removed. On a multisite, this applies to every site the user belongs to. See [Deactivating users](../components/scim/resources.md#deactivating-users) for details.
- **Reactivation**: the default role is assigned on sites where the user has no role. The roles from before the deactivation are not restored.
- **Groups**: a SCIM group corresponds to a WordPress role. Adding a member to a group does not change the role of the user. To assign roles by membership, create a listener for [`GroupMembershipChangedEvent`](../components/scim/events.md#group-events).

Logins of deactivated users are refused only while the plugin is active and a Bearer token is set.

### With SSO

A user created by SCIM is [linked automatically](saml-login-plugin.md#users-created-by-scim) at the first SAML login if the NameID of SAML equals the login name (`userName`).

OAuth has no such behavior. If you use [SSO only mode](oauth-login-plugin.md#sso-only-mode), check `link_existing_users` of the provider.

### Saving other attributes

To save attributes other than the standard ones as user meta, set the SCIM attributes and their meta keys in `register()` of your own plugin.

```php
use WPPack\Component\Scim\Mapping\ScimAttributeMapping;
use WPPack\Component\Scim\Mapping\UserAttributeMapper;

$builder->findDefinition(UserAttributeMapper::class)
    ->setArgument('$customMappings', [
        new ScimAttributeMapping('userType', 'user_type'),
        new ScimAttributeMapping('urn:ietf:params:scim:schemas:extension:enterprise:2.0:User:department', 'department'),
    ]);
```

For how to specify attributes, and how to convert values with events, see [Mapping custom attributes](../components/scim/attributes.md#mapping-custom-attributes).

## Internals

The [Scim component](../components/scim/README.md) handles SCIM. The plugin provides the settings page, the authentication by Bearer token, and the registration of the endpoints.

The endpoints are registered on the main site only. Logins of deactivated users are refused on every site.

The settings are stored in the network option `wppack_scim` (in `wp_options` on a single site). The settings page uses `/wppack/v1/scim/settings` (GET, POST) of the REST API. The Bearer token is returned as `********`, and saving `********` keeps the stored value.

## Related documentation

- [Users and groups](../components/scim/resources.md): endpoints and their behavior
- [Attributes](../components/scim/attributes.md): where attributes are stored
- [Scim reference](../components/scim/reference.md): authentication flow, discovery endpoints, security measures
