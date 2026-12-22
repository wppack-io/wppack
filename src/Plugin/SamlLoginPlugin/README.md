# wppack/saml-login-plugin

[![codecov](https://img.shields.io/codecov/c/github/wppack-io/wppack?component=saml_login_plugin)](https://codecov.io/github/wppack-io/wppack)

WordPress plugin for SAML 2.0 SSO authentication. Integrates the `wppack/saml-security` component as a WordPress plugin with DI, routing, and configuration by constants, environment variables or the settings page.

## Installation

```bash
composer require wppack/saml-login-plugin
```

## Requirements

- PHP 8.2+
- WordPress 7.2 or higher
- SAML 2.0 compatible Identity Provider (Keycloak, Okta, Azure AD, Google Workspace, etc.)

## Architecture

SamlLoginPlugin implements `PluginInterface` and bootstraps via `Kernel::registerPlugin()`:

1. **Bootstrap** (`wppack-saml-login.php`) registers the plugin with the Kernel
2. **ServiceProvider** registers SAML authenticator, entry point, and route services in the DI container
3. **AuthenticationManager** registers `authenticate` and `determine_current_user` filters
4. **SamlLoginForm** adds an SSO button to wp-login.php, or with `SAML_SSO_ONLY` redirects it to the IdP (`SamlEntryPoint`)
5. **RouteRegistry** handles `/saml/metadata`, `/saml/acs`, and `/saml/slo` endpoints

## Configuration

Set constants in `wp-config.php`, environment variables, or the settings page (**Settings > SAML Login**). Priority: constant > option > environment variable > default.

```php
// Required
define('SAML_IDP_ENTITY_ID', 'https://idp.example.com/realms/master');
define('SAML_IDP_SSO_URL', 'https://idp.example.com/realms/master/protocol/saml');
define('SAML_IDP_X509_CERT_FILE', '/path/to/idp-cert.pem');

// Optional
define('SAML_AUTO_PROVISION', true);
```

### Required Variables

| Variable | Description |
|----------|-------------|
| `SAML_IDP_ENTITY_ID` | IdP Entity ID |
| `SAML_IDP_SSO_URL` | IdP SSO endpoint URL |
| `SAML_IDP_X509_CERT` or `SAML_IDP_X509_CERT_FILE` | IdP certificate (value or file path): the Base64 body only, without the `BEGIN`/`END CERTIFICATE` lines. The value takes precedence over the file |

### Optional Variables

| Variable | Default | Description |
|----------|---------|-------------|
| `SAML_IDP_SLO_URL` | `null` | IdP SLO URL (null = SLO disabled) |
| `SAML_SP_ENTITY_ID` | `home_url()` | SP Entity ID |
| `SAML_METADATA_PATH` | `/saml/metadata` | SP metadata path |
| `SAML_ACS_PATH` | `/saml/acs` | ACS path |
| `SAML_SLO_PATH` | `/saml/slo` | SLO path |
| `SAML_SP_NAMEID_FORMAT` | `unspecified` | NameID format |
| `SAML_WANT_ASSERTIONS_SIGNED` | `true` | Ask for signed assertions in the SP metadata (a signed Response or Assertion is always required) |
| `SAML_SSO_ONLY` | `false` | Replace wp-login.php with the IdP login and refuse passwords |
| `SAML_AUTO_PROVISION` | `false` | JIT user provisioning |
| `SAML_LINK_EXISTING_USERS` | `never` | `email` binds the NameID to an existing user found by email on their first login (a matching login never links); use it only when the IdP controls the email. With `never`, users link their SAML account from their profile |
| `SAML_EMAIL_ATTRIBUTE` | `email` | Email attribute name |
| `SAML_FIRST_NAME_ATTRIBUTE` | `firstName` | First name attribute name |
| `SAML_LAST_NAME_ATTRIBUTE` | `lastName` | Last name attribute name |
| `SAML_DISPLAY_NAME_ATTRIBUTE` | `displayName` | Display name attribute name |

With SSO only, nobody can log in with a password (application passwords for the APIs still work). If the IdP is down, `define('SAML_SSO_ONLY', false);` in `wp-config.php` overrides the settings page and lets passwords in again.

New users get the site's default role; use `wppack/role-provisioning-plugin` to assign roles by SAML attributes.

## Documentation

See [full documentation](../../../docs/plugins/saml-login-plugin.md) for details.

## License

MIT
