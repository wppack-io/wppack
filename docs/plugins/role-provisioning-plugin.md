# RoleProvisioningPlugin

English | [日本語](../ja/plugins/role-provisioning-plugin.md)

Assigns roles to users by rules, and adds them to the sites of a multisite. The rules apply when a user is registered and when a user logs in by SSO. Their conditions can use the email address, SAML attributes, OAuth claims and more.

```mermaid
flowchart LR
    register["User registration"] --> rules{"Rules<br/>(evaluated from the top)"}
    login["SSO login<br/>(if Sync on Login is enabled)"] --> rules
    rules -->|"first matching rule"| role["Role assigned<br/>User added to sites"]
    rules -->|"no match"| keep["No change"]
```

| Goal | Page |
|---|---|
| Create rules | [Rules](#rules) |
| Use data from SAML or OAuth in conditions | [Using SSO data in conditions](#using-sso-data-in-conditions) |
| Update the role at every login | [Syncing on login](#syncing-on-login) |
| Choose the sites a rule applies to | [Target sites](#target-sites) |

## Setting up

PHP 8.2 or later and WordPress 7.2 or later are required.

```bash
composer require wppack/role-provisioning-plugin
```

Activate the plugin and configure it at **Settings > Role Provisioning**. Constants and environment variables are not supported.

| Field | Default | Meaning |
|---|---|---|
| **Enabled** | On | Assign roles by the rules |
| **Add to Main Site** | Off | Add a user to whom a rule without target sites was applied to the main site too, with the same role (multisite only) |
| **Sync on Login** | Off | [Evaluate the rules again](#syncing-on-login) when a user logs in by SSO |
| **Protected Roles** | `administrator` | The role of users with one of these roles is not changed |
| **Rules** | None | The [rules](#rules) |

On a multisite, the settings page is in the network admin, and all sites use the same rules. Because a rule can assign a role on any site, changing them requires `manage_network_options` in addition to `manage_options`.

The settings are stored in the network option `wppack_role_provisioning` (in `wp_options` on a single site).

## Rules

Rules are evaluated from the top, and only the first matching rule is applied. If a rule has several conditions, all of them must hold. If no rule matches, the role does not change.

A rule without conditions is not saved.

The following example makes users who were created by SAML and whose email address ends with `@company.com` editors. It shows what you enter on the settings page, in the format in which it is stored.

```json
{
  "conditions": [
    {"field": "meta._wppack_sso_source", "operator": "equals", "value": "saml"},
    {"field": "user.email", "operator": "ends_with", "value": "@company.com"}
  ],
  "role": "editor",
  "blogIds": null
}
```

### Fields

| Field | Content | Example |
|---|---|---|
| `user.email` | Email address | `user@example.com` |
| `user.login` | Login name | `john.doe` |
| `user.display_name`, `user.nicename`, `user.url` | The value of the same name in `WP_User` | `John Doe` |
| `meta.<key>` | User meta | `meta._wppack_sso_source` |
| `meta.<key>.<path>` | A value in the JSON of a user meta | `meta._wppack_saml_attributes.groups` (all values), `meta._wppack_saml_attributes.groups.0` (the first value) |

Paths are split at `.`, so attributes with a `.` in their name, such as SAML attribute names in URL form, cannot be used.

### Operators

| Operator | Shown as | Matches if |
|---|---|---|
| `equals` | Equals | It is exactly the value |
| `not_equals` | Not equals | It differs from the value. For a list, no value is equal |
| `contains` | Contains | The string contains the value. For a list, one of the values is exactly this |
| `starts_with` | Starts with | It starts with the value |
| `ends_with` | Ends with | It ends with the value |
| `matches` | Matches (regex) | The regular expression matches. Include the delimiters, for example `/@example\.com$/` |
| `exists` | Exists | It is not empty (no value to enter) |

For a list, such as a SAML attribute, a condition holds if one of the values satisfies it, except with `not_equals`.

### Role

Enter the name of a role. With `{{meta.<key>.<path>}}`, the value of the user meta is used as the role name.

```json
{
  "conditions": [{"field": "meta._wppack_sso_source", "operator": "equals", "value": "saml"}],
  "role": "{{meta._wppack_saml_attributes.wp_role.0}}",
  "blogIds": null
}
```

In this example, the value of the SAML attribute `wp_role`, such as `editor`, becomes the role. SAML attributes are arrays of values, so `.0` selects the first one.

If the role does not exist, the role in the `default_role` option of WordPress is used.

### Target sites

On a multisite, **Sites** (`blogIds`) sets where a rule applies.

| Value | Target |
|---|---|
| None (`null`) | The site that handles the registration or login. For SSO this is the main site. For a SAML login started on a subsite with another domain, it is that subsite |
| Sites chosen (`[1, 3]`) | Only these sites. A user who is not a member is added |

## Using SSO data in conditions

An SSO login saves the following user meta.

| User meta | Content | Saved |
|---|---|---|
| `_wppack_sso_source` | `saml` or `oauth` | When SSO creates the user |
| `_wppack_saml_attributes` | All SAML attributes (JSON) | At every SAML login |
| `_wppack_sso_provider` | Name of the OAuth provider (the key in `OAUTH_PROVIDERS`, for example `google`) | At every OAuth login |
| `_wppack_oauth_claims_<provider>` | All OAuth claims (JSON) | At every OAuth login |

A condition for users whose SAML attribute `groups` contains `admin`:

```json
{"field": "meta._wppack_saml_attributes.groups", "operator": "contains", "value": "admin"}
```

A condition for users who logged in with Google:

```json
{"field": "meta._wppack_sso_provider", "operator": "equals", "value": "google"}
```

## Syncing on login

With **Sync on Login** enabled, the rules are evaluated again at an SSO login if the attributes or claims from the IdP differ from the previous ones.

The role of these users is not changed:

- Users with one of the **Protected Roles**. They are excluded at registration too
- Users whose role an administrator has changed. The role assigned last is recorded in the user meta `_wppack_provisioned_role`; if the current role differs, it is not changed
- Users without a record: those who existed before the plugin was installed, and those who matched no rule

For a rule with target sites, the protected roles and changes by an administrator are checked on each site, and only the sites concerned are left out.

## Internals

| Hook | Behavior |
|---|---|
| `user_register` (priority 20) | Assignment at registration |
| `updated_user_meta` (priority 20) | Sync when `_wppack_saml_attributes` or `_wppack_oauth_claims_*` is updated. Only registered if **Sync on Login** is enabled |

The settings page uses `/wppack/v1/role-provisioning/settings` (GET, POST) of the REST API.

## Related documentation

- [SamlLoginPlugin](saml-login-plugin.md), [OAuthLoginPlugin](oauth-login-plugin.md): logging in by SSO
- [Role component](../components/role/README.md)
