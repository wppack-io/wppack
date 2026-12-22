# wppack/scim-plugin

[![codecov](https://img.shields.io/codecov/c/github/wppack-io/wppack?component=scim_plugin)](https://codecov.io/github/wppack-io/wppack)

A WordPress plugin that provides SCIM 2.0 (RFC 7643/7644) provisioning endpoints. Enables automatic user and group provisioning from Identity Providers such as Azure AD, Okta, and OneLogin.

## Installation

```bash
composer require wppack/scim-plugin
```

## Requirements

- PHP 8.2+
- WordPress 7.2 or higher
- SCIM 2.0 compatible Identity Provider (Azure AD, Okta, OneLogin, etc.)

## Architecture

ScimPlugin implements `PluginInterface` and bootstraps via `Kernel::registerPlugin()`:

1. **Bootstrap** registers the plugin with the Kernel
2. **ServiceProvider** registers SCIM controllers, authenticator, and repositories in the DI container
3. **AuthenticationManager** registers `determine_current_user` filter for Bearer token authentication
4. **RestRegistry** registers all SCIM REST controllers (Users, Groups, Schemas, ResourceTypes, ServiceProviderConfig)
5. **Controllers** handle SCIM API requests with event dispatching
6. **Settings page** provides a WordPress admin UI (`Settings > SCIM`) built with WordPress Components for SCIM configuration

## Configuration

Set constants in `wp-config.php`, environment variables, or the settings page. Priority: constant > environment variable > option > default.

```php
// Required
define('SCIM_BEARER_TOKEN', 'your-secure-random-token');

// Optional
define('SCIM_DEFAULT_ROLE', 'subscriber');
define('SCIM_ALLOW_USER_DELETION', false);
```

| Variable | Required | Default | Description |
|----------|----------|---------|-------------|
| `SCIM_BEARER_TOKEN` | Yes | — | Bearer token for SCIM API authentication |
| `SCIM_AUTO_PROVISION` | No | `true` | Allow SCIM to create users |
| `SCIM_DEFAULT_ROLE` | No | `subscriber` | Role given on creation and reactivation |
| `SCIM_ALLOW_GROUP_MANAGEMENT` | No | `true` | Allow SCIM to create, update and delete groups (WordPress roles) |
| `SCIM_ALLOW_USER_DELETION` | No | `false` | Allow permanent user deletion (false = deactivate only) |
| `SCIM_MAX_RESULTS` | No | `100` | Maximum results per list request (1-1000) |

On a multisite, the endpoints are on the main site. A deactivated user is logged out everywhere and refused by password, application password, SSO and passkey logins on every site.

## Endpoints

| Method | Endpoint | Description |
|--------|----------|-------------|
| GET | `/wp-json/scim/v2/ServiceProviderConfig` | Service provider configuration |
| GET | `/wp-json/scim/v2/Schemas` | Schema definitions |
| GET | `/wp-json/scim/v2/ResourceTypes` | Resource type definitions |
| GET/POST | `/wp-json/scim/v2/Users` | List/create users |
| GET/PUT/PATCH/DELETE | `/wp-json/scim/v2/Users/{id}` | User operations |
| GET/POST | `/wp-json/scim/v2/Groups` | List/create groups |
| GET/PUT/PATCH/DELETE | `/wp-json/scim/v2/Groups/{id}` | Group operations |

## Settings Page

The plugin provides a settings page at **Settings > SCIM** in the WordPress admin. Built with WordPress Components (`@wordpress/components`), it allows:

- Configuring Bearer token, default role, and provisioning options
- Viewing the SCIM endpoint URLs
- Toggling group management and user deletion

Settings sourced from PHP constants or environment variables are displayed as readonly. The Bearer token is masked in API responses.

## Documentation

See [full documentation](../../../docs/plugins/scim-plugin.md) for details.

## License

MIT
