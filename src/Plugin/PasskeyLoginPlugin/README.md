# wppack/passkey-login-plugin

WordPress plugin for WebAuthn/Passkey passwordless login. Provides passkey registration, authentication, and Conditional UI integration on the WordPress login page.

## Architecture

PasskeyLoginPlugin is a thin bootstrap layer on top of provider-agnostic components:

- **WebAuthn ceremony management** is provided by `wppack/passkey-security` (`CeremonyManager`)
- **Credential storage** is provided by `wppack/passkey-security` (`DatabaseCredentialRepository`)
- **REST API controllers** (register, authenticate, manage credentials) are provided by `wppack/passkey-security`
- **PasskeyLoginPlugin** provides only: plugin bootstrap, configuration, the settings page, DI service registration, DB migration, and the login form, profile and account activation integration

## Installation

```bash
composer require wppack/passkey-login-plugin
```

## Requirements

- PHP 8.2+
- WordPress 7.2 or higher
- HTTPS (required by the WebAuthn specification)

## Configuration

Set environment variables or constants in `wp-config.php`:

```php
// Optional — all settings have sensible defaults
define('PASSKEY_ENABLED', true);                          // Enable/disable passkey login
define('PASSKEY_RP_NAME', 'My Site');                     // Relying Party name (defaults to site name)
define('PASSKEY_RP_ID', 'example.com');                   // Relying Party ID (defaults to domain)
define('PASSKEY_ALLOW_SIGNUP', false);                    // Offer a passkey at account activation (multisite)
define('PASSKEY_REQUIRE_USER_VERIFICATION', 'preferred'); // preferred/required/discouraged
define('PASSKEY_MAX_CREDENTIALS_PER_USER', 3);             // Passkeys per user
```

The full documentation lists the other settings (button display, algorithms, attestation, timeout, etc.).

Settings can also be changed at **Settings > Passkey Login** (the network admin on a multisite). They are stored in the `wppack_passkey_login` option, a network option on a multisite.

Priority: constant > option > environment variable > default.

## DI Services

The plugin registers the following services into the container:

| Service | Description |
|---------|-------------|
| `PasskeyLoginConfiguration` | Configuration via `fromEnvironmentOrOptions()` factory |
| `PasskeyConfiguration` | Bridge configuration constructed from `PasskeyLoginConfiguration` |
| `DatabaseCredentialRepository` | Credential storage using custom DB table |
| `CeremonyManager` | WebAuthn ceremony (registration/authentication) management |
| `AuthenticationController` | REST endpoint for passkey authentication |
| `RegistrationController` | REST endpoint for passkey registration |
| `CredentialController` | REST endpoint for credential management |
| `PasskeyLoginForm` | Login page integration with Conditional UI |

## Documentation

See [full documentation](../../../docs/plugins/passkey-login-plugin.md) for details.

## License

MIT
