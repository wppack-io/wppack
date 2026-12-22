# Role Provisioning Plugin

English | [日本語](../ja/plugins/role-provisioning-plugin.md)

A plugin for rule-based role assignment and site membership.

## Overview

Assigns roles automatically, based on the rules you configure, when a user is registered and when they log in by SSO. Roles can be controlled by any condition, such as SAML attributes, OAuth claims or the email address.

## Installation

```bash
composer require wppack/role-provisioning-plugin
```

## Settings

Configure the plugin in the WordPress admin under **Settings > Role Provisioning**. It cannot be configured with constants or environment variables.

### Basic settings

| Setting | Description |
|------|------|
| Enabled | Enables the role provisioning rules |
| Add to Main Site | Also adds a user to whom a rule with `blogIds` `null` was applied to the main site, with the same role (multisite) |
| Sync on Login | Re-evaluates the rules when the attributes the IdP sends at an SSO login differ from the previous ones |
| Protected Roles | Roles that provisioning does not change (default: administrator) |

### Protection when syncing on login

When "Sync on Login" is enabled, the following protections apply:

1. **Protected roles**: Users with a protected role are excluded from re-evaluation
2. **Manual changes**: When provisioning sets a role, it is recorded in the `_wppack_provisioned_role` meta. If an administrator has changed the role by hand (current role ≠ recorded value), re-evaluation is skipped at the next login. With `blogIds`, this is checked on each target site, and only the sites where the role was changed by hand (or is protected) are skipped. Users without a record (those who existed before the plugin was installed, or who matched no rule) are skipped too
3. **Initial registration**: On `user_register`, only the protected roles are checked. Detection of manual changes does not apply to the initial registration

### Rule syntax

Rules are evaluated from top to bottom and the first match is applied. All `conditions` must hold (AND). A rule without conditions is not saved. If no rule matches, the role does not change.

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

### Condition fields

| Field | Source | Example |
|-----------|--------|-----|
| `user.email` | WP_User->user_email | `user@example.com` |
| `user.login` | WP_User->user_login | `john.doe` |
| `user.display_name` / `user.nicename` / `user.url` | The WP_User value of the same name | `John Doe` |
| `meta.<key>` | User meta value | `meta._wppack_sso_source` → `saml` |
| `meta.<key>.<path>` | JSON dot-notation path into the meta value | `meta._wppack_saml_attributes.groups` (all values), `meta._wppack_saml_attributes.groups.0` (the first) |

Paths are split at `.`, so attributes with a `.` in their name (such as SAML attribute names in URL form) cannot be addressed.

### Operators

| Operator | Description |
|--------|------|
| `equals` | Exact match |
| `not_equals` | Does not match |
| `contains` | Contained in the string. For a list, one of its values is exactly this |
| `starts_with` | Prefix match |
| `ends_with` | Suffix match |
| `matches` | Regular expression match. Write the pattern with its delimiters (e.g. `/@example\.com$/`) |
| `exists` | The value exists (no value needed) |

For a list, such as the values of a SAML attribute, the other operators hold if one of its values satisfies them; `not_equals` holds if none equals the value.

### Dynamic role templates

With `{{meta.<key>.<path>}}` in `role`, the user meta value itself is used as the role name.

```json
{
  "conditions": [{"field": "meta._wppack_sso_source", "operator": "equals", "value": "saml"}],
  "role": "{{meta._wppack_saml_attributes.wp_role.0}}",
  "blogIds": null
}
```

The value of the SAML attribute `wp_role` (e.g. `editor`) becomes the WordPress role as is. SAML attributes are arrays of values, so `.0` points to the first one. If the role name is invalid, the role in WordPress's `default_role` option is used instead.

### Target sites

`blogIds` controls the sites a rule applies to.

| Value | Behaviour |
|----|------|
| `null` | Applies to the site handling the registration or login (the main site for SSO; for a SAML login started on a subsite with another domain, that subsite) |
| `[1, 3]` | Applies only to the given sites. The user is added if they are not a member |

### Multisite

Because rules can give a role on any site, the settings are stored in a network option (`get_site_option` / `update_site_option`) and every site uses the same rules. On a multisite, only users with the `manage_network_options` capability (super admins) can change the settings; site administrators (`manage_options`) cannot. This prevents a site administrator from creating a rule that gives an administrator role on another site, including the main site. The settings page is in the network admin, whether the plugin is activated for the network or per site. On a single site, the settings are stored in `wp_options` and can be changed in the site's admin with `manage_options`.

## SSO integration

### SAML

The following meta is saved automatically at a SAML login. `_wppack_sso_source` is set only for users created by a SAML login:

| Meta key | Value |
|---------|-----|
| `_wppack_sso_source` | `saml` |
| `_wppack_saml_attributes` | All SAML attributes (JSON) |

Example rule condition:
```json
{"field": "meta._wppack_saml_attributes.groups", "operator": "contains", "value": "admin"}
```

This holds if one of the values of `groups` is `admin`.

### OAuth

The following meta is saved automatically at an OAuth login. `_wppack_sso_source` is set only for users created by an OAuth login:

| Meta key | Value |
|---------|-----|
| `_wppack_sso_source` | `oauth` |
| `_wppack_sso_provider` | Provider name (the key in `OAUTH_PROVIDERS`, e.g. `google`) |
| `_wppack_oauth_claims_<provider>` | All claims (JSON) |

Example rule condition:
```json
{"field": "meta._wppack_sso_provider", "operator": "equals", "value": "google"}
```

## Hooks

| When | Hook | Purpose |
|-----------|--------|------|
| New user registration | `user_register` (priority 20) | Initial role and site assignment |
| SSO login (existing user) | `updated_user_meta` (priority 20) | Role sync when the value of `_wppack_saml_attributes` / `_wppack_oauth_claims_*` changed (when "Sync on Login" is enabled) |
