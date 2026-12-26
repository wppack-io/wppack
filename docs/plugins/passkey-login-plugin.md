# PasskeyLoginPlugin

English | [日本語](../ja/plugins/passkey-login-plugin.md)

Lets users log in to WordPress with passkeys (WebAuthn). The plugin adds a **Log in with Passkey** button to the login page, and lets users register and manage passkeys on their profile screen.

```mermaid
flowchart LR
    profile["Profile screen<br/>(register a passkey)"] --> plugin["PasskeyLoginPlugin"]
    login["Login page<br/>(log in with a passkey)"] --> plugin
    plugin --> table[("Passkey table")]
```

| Goal | Page |
|---|---|
| Set up passkeys | [Setting up](#setting-up) |
| Look up a setting | [Settings](#settings) |
| Register and manage passkeys | [Managing passkeys](#managing-passkeys) |
| Use the same passkey on several sites | [RP ID](#rp-id) |
| Combine with other ways to log in | [With other ways to log in](#with-other-ways-to-log-in) |

## Setting up

PHP 8.2 or later and WordPress 7.2 or later are required. The site must use HTTPS; `localhost` works over HTTP too.

```bash
composer require wppack/passkey-login-plugin
```

Once the plugin is activated, passkeys can be used. Users [register a passkey on their profile screen](#managing-passkeys). Change the settings at **Settings > Passkey Login**.

## Settings

Constants take precedence over environment variables, then come the settings in the admin and the defaults. A field that is set as a constant or environment variable cannot be changed in the admin.

| Field in the admin | Constant or environment variable | Default | Meaning |
|---|---|---|---|
| Enabled | `PASSKEY_ENABLED` | `true` | Use passkeys |
| Relying Party Name | `PASSKEY_RP_NAME` | Site name | Name shown in the passkey prompt |
| Relying Party ID | `PASSKEY_RP_ID` | Domain of the site | [Domain](#rp-id) on which the passkeys work |
| Button Display | `PASSKEY_BUTTON_DISPLAY` | `icon-text` | Form of the button: `icon-text` (Icon + Text), `icon-left` (Icon Left + Text), `icon-only` (Icon Only), `text-only` (Text Only) |
| Allow Signup | `PASSKEY_ALLOW_SIGNUP` | `false` | [Offer to register a passkey](#registering-when-an-account-is-activated) on the account activation page of a multisite (`wp-activate.php`) |
| User Verification | `PASSKEY_REQUIRE_USER_VERIFICATION` | `preferred` | [Verification](#user-verification) by biometrics or a PIN |
| Max Passkeys per User | `PASSKEY_MAX_CREDENTIALS_PER_USER` | `3` | Number of passkeys a user can register. 1 to 20 in the admin |
| COSE Algorithms | `PASSKEY_ALGORITHMS` | `-7,-257` | COSE algorithm IDs accepted at registration, separated by commas |
| Attestation Conveyance | `PASSKEY_ATTESTATION` | `none` | Attestation to request (`none`, `indirect`, `direct`, `enterprise`) |
| Authenticator Attachment | `PASSKEY_AUTHENTICATOR_ATTACHMENT` | No restriction | Restrict the kind of authenticator (`platform`, `cross-platform`) |
| Ceremony Timeout | `PASSKEY_TIMEOUT` | `60000` | Timeout for the operation in the browser, in milliseconds. 1000 to 300000 in the admin |
| Resident Key | `PASSKEY_RESIDENT_KEY` | `required` | Resident key to request (`required`, `preferred`, `discouraged`) |

### RP ID

A passkey is bound to the RP ID (domain) with which it was registered and does not work on other domains. A site on a subdomain can use the parent domain.

```php
// Set on app.example.com, the passkeys work on all subdomains of example.com
define('PASSKEY_RP_ID', 'example.com');
```

### User verification

| Value | Behavior |
|---|---|
| `preferred` (default) | Asks for biometrics or a PIN if possible |
| `required` | Requires biometrics or a PIN |
| `discouraged` | Leaves out biometrics and the PIN |

### Multisite

The settings page is in the network admin, and all sites use the same settings. Changing them requires `manage_network_options` in addition to `manage_options`. This prevents the administrator of a site from changing the RP ID or other settings and affecting logins of the whole network.

The default RP ID is the domain of the main site. Passkeys are shared by the network, and the same passkey works on subdirectory and subdomain subsites. Because of a restriction of WebAuthn, it does not work on a subsite with a domain other than that of the main site.

## Managing passkeys

Under **Passkeys** on their profile screen, users see the list of their passkeys, register one with the **Add Passkey** button, rename them and delete them. The list shows the name, the type (Synced / Device-bound), when the passkey was registered and when it was last used.

Users can manage only their own passkeys, so the section is not shown on the profile screens of other users.

The name at registration comes from the identifier of the authenticator (AAGUID). iCloud Passkey, Google Password Manager, Windows Hello, YubiKey, 1Password and Bitwarden are recognized; others are named "Passkey".

### Registering when an account is activated

With **Allow Signup** enabled on a multisite, new users can register a passkey on the account activation page without logging in. The registration uses a token that is valid once, for 10 minutes from when the page is shown.

## Logging in

Choose the **Log in with Passkey** button on the login page, or one of the passkeys suggested in the username field.

The suggestions are shown if the browser supports Conditional UI (`PublicKeyCredential.isConditionalMediationAvailable()`) and a passkey for the site is registered. In other browsers, use the button.

Users marked as spam on a multisite, and users deactivated by [SCIM](scim-plugin.md), cannot log in with a passkey either.

### With other ways to log in

- **Two Factor plugin**: users with two-factor authentication can log in with a passkey for which user verification was done. A login with a passkey without user verification is refused.
- **SSO only mode**: `SAML_SSO_ONLY` and `OAUTH_SSO_ONLY` disable only logging in with a password. To disable passkeys as well, set `PASSKEY_ENABLED` to `false`.

## Internals

[passkey-security](../components/security/passkey/README.md) handles passkeys. The plugin provides the settings page, the login form, the profile screen and the table.

Passkeys are stored in the table `{base_prefix}wppack_passkey_credentials`, shared by the network. The table is created when the plugin starts.

The settings are stored in the network option `wppack_passkey_login` (in `wp_options` on a single site).

In addition to the [REST API](../components/security/passkey/reference.md#rest-api) for registering, logging in with and managing passkeys, the plugin registers these routes.

| Method | Route | Content |
|---|---|---|
| GET, POST | `/wppack/v1/passkey-login/settings` | Gets and saves the settings |
| POST | `/wppack/v1/passkey/activate/options` | Starts a registration when an account is activated. Only registered if `PASSKEY_ALLOW_SIGNUP` is enabled |
| POST | `/wppack/v1/passkey/activate/verify` | Completes a registration when an account is activated. As above |

## Related documentation

- [Logging in with passkeys](../components/security/passkey/README.md): building passkeys into your own plugin
- [Passkey reference](../components/security/passkey/reference.md): REST API, security measures
