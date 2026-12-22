# PasskeyLoginPlugin

English | [日本語](../ja/plugins/passkey-login-plugin.md)

A plugin that integrates passwordless login with WebAuthn/passkeys into WordPress. It uses the `wppack/passkey-security` component and provides configuration through constants, environment variables or the admin, DI container integration and a REST API.

## Overview

PasskeyLoginPlugin makes the WebAuthn authentication of `wppack/passkey-security` available as a WordPress plugin:

- **Passwordless authentication**: Log in with a passkey, without a password
- **Conditional UI**: Autofill assistance through `autocomplete="username webauthn"` on the username field
- **Configuration**: Through `define()` in `wp-config.php`, environment variables or the admin
- **Device management**: Register, rename and delete passkeys on the user profile screen
- **Device names from the AAGUID**: The device name is guessed from the AAGUID (iCloud Passkey, Google Password Manager, YubiKey, etc.)
- **Multisite support**: The main site's domain is used as the RP ID

## Architecture

### Packages

```
wppack/security              <- Authentication foundation (AuthenticationSession)
    ^
wppack/passkey-security      <- WebAuthn implementation (CeremonyManager, CredentialRepository, ...)
    ^                           + web-auth/webauthn-lib ^5.3
wppack/passkey-login-plugin  <- WordPress integration (DI, REST API, settings, login form)
```

### Layers

```
src/Plugin/PasskeyLoginPlugin/
├── wppack-passkey-login.php                           <- Bootstrap (Kernel::registerPlugin)
├── src/
│   ├── PasskeyLoginPlugin.php                         <- AbstractPlugin implementation
│   ├── Configuration/
│   │   └── PasskeyLoginConfiguration.php              <- Settings VO (constants / options / environment variables)
│   ├── DependencyInjection/
│   │   └── PasskeyLoginPluginServiceProvider.php      <- Service registration
│   ├── Admin/
│   │   ├── PasskeyLoginSettingsPage.php               <- Admin page (React)
│   │   └── PasskeyLoginSettingsController.php         <- Settings REST API
│   ├── Profile/
│   │   └── PasskeyProfileSection.php                  <- User profile screen
│   ├── LoginForm/
│   │   └── PasskeyLoginForm.php                       <- Login form integration
│   ├── Activation/
│   │   ├── PasskeyActivationPrompt.php                <- Registration prompt on the account activation screen
│   │   └── PasskeyActivationController.php            <- Registration REST API for the activation screen
│   └── Migration/
│       └── PasskeyCredentialTable.php                 <- DB migration
├── routes/settings/                                   <- Settings page React app
├── packages/profile/                                  <- Passkey management React app
└── tests/
```

### Authentication flow

#### Passkey registration (attestation)

```
┌─ Browser (profile screen) ───────────────────────────┐
│                                                      │
│  1. Click the "Add Passkey" button                   │
│     → POST /wppack/v1/passkey/register/options       │
│     → CeremonyManager::createRegistrationOptions()   │
│     → Store the challenge in a transient             │
│                                                      │
│  2. navigator.credentials.create() calls the         │
│     authenticator                                    │
│     → Verify the user by fingerprint/Face ID/PIN     │
│                                                      │
│  3. Send the attestation response to the server      │
│     → POST /wppack/v1/passkey/register/verify        │
│     → RegistrationController::verify()               │
│     → Verify, then CredentialRepository::save()      │
│                                                      │
└──────────────────────────────────────────────────────┘
```

#### Passkey authentication (assertion)

```
┌─ Browser (login page) ───────────────────────────────┐
│                                                      │
│  1. Click the "Log in with Passkey" button, or pick  │
│     a passkey from the autofill (Conditional UI)     │
│     → POST /wppack/v1/passkey/authenticate/options   │
│     → CeremonyManager::createAuthenticationOptions() │
│     → Store the challenge in a transient             │
│                                                      │
│  2. navigator.credentials.get() calls the            │
│     authenticator                                    │
│     → Verify the user by fingerprint/Face ID/PIN     │
│                                                      │
│  3. Send the assertion response to the server        │
│     → POST /wppack/v1/passkey/authenticate/verify    │
│     → AuthenticationController::verify()             │
│     → Verify signature → start session → redirect    │
│                                                      │
└──────────────────────────────────────────────────────┘
```

## Dependencies

| Package | Purpose |
|-----------|------|
| wppack/passkey-security | WebAuthn authentication (CeremonyManager, CredentialRepository, AaguidResolver) |
| wppack/security | Authentication foundation (AuthenticationSession) |
| wppack/kernel | Plugin bootstrap (AbstractPlugin) |
| wppack/dependency-injection | DI container |
| wppack/event-dispatcher | Hooks of the login page, the profile and the activation screen (`#[AsEventListener]`) |
| wppack/rest | REST API endpoint definitions |
| wppack/database | DB migration (SchemaManager) |
| wppack/transient | Temporary storage of challenges |
| web-auth/webauthn-lib | WebAuthn protocol implementation (through passkey-security) |

## Namespace

```
WPPack\Plugin\PasskeyLoginPlugin\
```

## Settings

### Environment variables

Configure the plugin with `define()` in `wp-config.php`. Environment variables (`$_ENV`, `getenv()`) are supported too. Whatever is not set there can be set in the admin (Settings > Passkey Login).

Precedence: **constant > option (network option on a multisite) > environment variable > default**

| Variable | Default | Description |
|------|-----------|------|
| `PASSKEY_ENABLED` | `true` | Enables passkey authentication |
| `PASSKEY_RP_NAME` | `''` (uses the site name) | Relying Party name (shown in the passkey prompt) |
| `PASSKEY_RP_ID` | `''` (uses the site domain) | Relying Party ID (domain) |
| `PASSKEY_ALLOW_SIGNUP` | `false` | Offers new users to register a passkey on the account activation screen of a multisite (`wp-activate.php`) |
| `PASSKEY_REQUIRE_USER_VERIFICATION` | `preferred` | User verification requirement |
| `PASSKEY_MAX_CREDENTIALS_PER_USER` | `3` | Maximum number of passkeys per user (1 to 20 in the admin) |
| `PASSKEY_BUTTON_DISPLAY` | `icon-text` | How the login button is displayed (`icon-text`, `icon-left`, `icon-only`, `text-only`) |
| `PASSKEY_ALGORITHMS` | `-7,-257` | COSE algorithm IDs accepted at registration (comma-separated) |
| `PASSKEY_ATTESTATION` | `none` | Attestation conveyance (`none`, `indirect`, `direct`, `enterprise`) |
| `PASSKEY_AUTHENTICATOR_ATTACHMENT` | `''` (no restriction) | Restricts the type of authenticator (`platform`, `cross-platform`) |
| `PASSKEY_TIMEOUT` | `60000` | Timeout of the operation in the browser (milliseconds; 1000 to 300000 in the admin) |
| `PASSKEY_RESIDENT_KEY` | `required` | Resident key requirement (`required`, `preferred`, `discouraged`) |

### RP ID

The RP ID is the domain that determines where a passkey is valid. If it is not set, the site's domain is used automatically:

```php
// Set explicitly
define('PASSKEY_RP_ID', 'example.com');

// A subdomain can use its parent domain:
// with PASSKEY_RP_ID='example.com' on app.example.com,
// passkeys are valid on every subdomain of example.com
```

### User verification

| Value | Description |
|----|------|
| `preferred` | Asks for biometrics/PIN where possible (default) |
| `required` | Requires biometrics/PIN |
| `discouraged` | Skips biometrics/PIN (for security keys only) |

## REST API endpoints

### Authentication (public)

| Method | Path | Description |
|---------|------|------|
| `POST` | `/wppack/v1/passkey/authenticate/options` | Generates an authentication challenge |
| `POST` | `/wppack/v1/passkey/authenticate/verify` | Verifies the assertion response and starts the session |

### Registration (login required)

| Method | Path | Description |
|---------|------|------|
| `POST` | `/wppack/v1/passkey/register/options` | Generates a registration challenge |
| `POST` | `/wppack/v1/passkey/register/verify` | Verifies the attestation response and saves the credential |

### Registration at account activation (activation token required)

These routes are registered only when `PASSKEY_ALLOW_SIGNUP` is enabled. The token is issued on the activation screen and can be used once, within 10 minutes.

| Method | Path | Description |
|---------|------|------|
| `POST` | `/wppack/v1/passkey/activate/options` | Generates a registration challenge |
| `POST` | `/wppack/v1/passkey/activate/verify` | Verifies the attestation response and saves the credential |

### Credential management (login required)

| Method | Path | Description |
|---------|------|------|
| `GET` | `/wppack/v1/passkey/credentials` | Lists your own passkeys |
| `PUT` | `/wppack/v1/passkey/credentials/{id}` | Renames a passkey |
| `DELETE` | `/wppack/v1/passkey/credentials/{id}` | Deletes a passkey |

### Settings (administrators only)

| Method | Path | Description |
|---------|------|------|
| `GET` | `/wppack/v1/passkey-login/settings` | Gets the settings |
| `POST` | `/wppack/v1/passkey-login/settings` | Saves the settings |

## Managing passkeys (user profile)

A "Passkeys" section is added to the user profile screen (`/wp-admin/profile.php`):

- **List of passkeys**: Shows the device name, type (Synced / Device-bound), registration date and last use of the registered passkeys
- **Register a passkey**: The "Add Passkey" button registers a new passkey (up to `PASSKEY_MAX_CREDENTIALS_PER_USER`)
- **Rename**: Changes the device name
- **Delete**: Deletes a passkey you no longer need (with a confirmation dialog)

Users can manage only their own passkeys, so the section is not shown on other users' profile screens. It is not shown while passkeys are disabled (`enabled` is false) either.

## Conditional UI

The plugin adds the `autocomplete="username webauthn"` attribute to the username field of the login form. The browser then offers passkeys as autofill suggestions, and passkey authentication can start without clicking the button.

Conditional UI is active under these conditions:

1. The browser supports `PublicKeyCredential.isConditionalMediationAvailable()`
2. The user has registered a passkey for the site

Browsers without support fall back to modal authentication with the "Log in with Passkey" button.

## Multisite support

- **Settings**: The settings are stored in a network option (`get_site_option` / `update_site_option`) and every site uses the same settings. On a multisite, only users with the `manage_network_options` capability (super admins) can change them; site administrators (`manage_options`) cannot. This prevents a site administrator from changing the RP ID and other settings from their own site and affecting logins across the network. The settings page is in the network admin, whether the plugin is activated for the network or per site. On a single site, the settings are stored in `wp_options` and can be changed in the site's admin with `manage_options`.
- **RP ID**: On a multisite, the main site's domain is used as the RP ID. The same passkey therefore works on subsites in subdirectories and on subdomains. It does not work on subsites mapped to a domain other than the main site's, because of WebAuthn's restrictions
- **Credential table**: The `wp_wppack_passkey_credentials` table uses the base prefix (`$wpdb->base_prefix`) and is shared by the whole network

## Device names from the AAGUID

The device name is guessed from the AAGUID (Authenticator Attestation Globally Unique Identifier). `AaguidResolver` supports these common authenticators:

| AAGUID | Device name |
|--------|-----------|
| `fbfc3007-...` | iCloud Passkey |
| `ea9b8d66-...` | Google Password Manager |
| `0ea242b4-...` | Windows Hello |
| `cb69481e-...` | YubiKey 5 NFC |
| `bada5566-...` | 1Password |
| `d548826e-...` | Bitwarden |

An unknown AAGUID is shown as "Passkey". Users can change the device name on the profile screen.

## Database

The `wp_wppack_passkey_credentials` table is created automatically when the plugin starts:

| Column | Type | Description |
|--------|-----|------|
| `id` | `bigint(20)` | Primary key |
| `user_id` | `bigint(20)` | WordPress user ID |
| `credential_id` | `varchar(1024)` | WebAuthn credential ID (Base64URL) |
| `public_key` | `text` | Public key (Base64) |
| `counter` | `bigint(20)` | Signature counter |
| `transports` | `varchar(255)` | Transports (JSON array) |
| `device_name` | `varchar(255)` | Device name |
| `aaguid` | `char(36)` | AAGUID |
| `backup_eligible` | `tinyint(1)` | Backup eligible (synced passkey) |
| `created_at` | `datetime` | Registration date |
| `last_used_at` | `datetime` | Last use (UTC) |

## Security considerations

- **Challenge management**: Challenges are stored with the Transient API and expire after 5 minutes (300 seconds). The challenge key is returned in the `options` response and received in the `verify` request
- **Replay protection**: The challenge is deleted before verification (single use)
- **Signature counter**: The counter is updated at each authentication and used to detect clones
- **RP ID binding**: A passkey is bound to the RP ID (domain) and cannot be used on other domains
- **Resident key**: The default `residentKey: required` asks for a discoverable credential (passkey)
- **HTTPS required**: Except on `localhost`, neither registration nor authentication works on an HTTP site
- **Refused logins**: Users marked as spam on a multisite and users deactivated by [SCIM](./scim-plugin.md) cannot log in with a passkey either
- **Use with the Two Factor plugin**: Users of two-factor authentication log in directly with a passkey that verified them (biometrics/PIN). A passkey without verification is refused
- **SSO-only sites**: `SAML_SSO_ONLY` / `OAUTH_SSO_ONLY` refuse password logins; they do not turn off the passkey REST API. To rule out passkeys as well, set `PASSKEY_ENABLED` to `false`
