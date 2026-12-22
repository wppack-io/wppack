# WPPack Role Provisioning Plugin

Rule-based role provisioning and blog membership management for WordPress.

## Features

- Assign roles to users based on configurable rules
- Support for user metadata conditions (SAML attributes, OAuth claims, etc.)
- Flexible condition engine with multiple operators
- Dynamic role templates from user metadata
- Multisite blog membership management
- SSO login sync (re-evaluate rules when the IdP's attributes change)

## Installation

```bash
composer require wppack/role-provisioning-plugin
```

## Configuration

Settings are available in the WordPress admin under **Settings > Role Provisioning**.

### Sync on Login Protection

When "Sync on Login" is enabled, the following safeguards apply:

- **Protected roles**: Users with protected roles (`administrator`) are never changed. At present, changes to this setting on the settings page are not saved
- **Manual change detection**: When a role is set by provisioning, it's recorded in `_wppack_provisioned_role` meta. If an admin manually changes the role, the mismatch prevents re-evaluation on next login
- **First registration**: Only protected-role check applies; manual-change detection starts after the first provisioning

### Rule Structure

Rules are evaluated top-down. The first matching rule is applied.

Each rule consists of:
- **Conditions** (AND): All conditions must match
- **Role**: WordPress role to assign (or `{{meta.<key>.<path>}}` template)
- **Blog IDs**: Target sites (null = the site handling the registration or login, array = specific sites)

### Condition Fields

| Field | Source | Example |
|-------|--------|---------|
| `user.email` | WP_User->user_email | `user@example.com` |
| `user.login` | WP_User->user_login | `john.doe` |
| `meta.<key>` | User meta value | `meta._wppack_sso_source` |
| `meta.<key>.<path>` | JSON dot-path in meta | `meta._wppack_saml_attributes.groups.0` |

### Operators

| Operator | Description |
|----------|-------------|
| `equals` | Exact match |
| `not_equals` | Not equal |
| `contains` | String contains (arrays are not supported) |
| `starts_with` | Prefix match |
| `ends_with` | Suffix match |
| `matches` | Regex match, with delimiters (e.g. `/@example\.com$/`) |
| `exists` | Value exists (no value needed) |

### Hooks

| Timing | Hook | Purpose |
|--------|------|---------|
| New user | `user_register` | Initial role/blog assignment |
| SSO login (existing) | `updated_user_meta` | Role sync when the SAML attributes / OAuth claims changed |

## Documentation

See [full documentation](../../../docs/plugins/role-provisioning-plugin.md) for details.

## License

MIT
