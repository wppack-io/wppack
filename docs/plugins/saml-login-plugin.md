# SamlLoginPlugin

English | [日本語](../ja/plugins/saml-login-plugin.md)

A plugin that integrates SAML 2.0 SSO authentication into WordPress. It uses the `wppack/saml-security` component and provides configuration through constants, environment variables or the admin, DI container integration and routing.

## Overview

SamlLoginPlugin makes the SAML authentication of `wppack/saml-security` available as a WordPress plugin:

- **SSO integration**: Adds an SSO login button to wp-login.php, or replaces it with the IdP login (`SAML_SSO_ONLY`)
- **Configuration**: Through `define()` in `wp-config.php`, environment variables or the admin
- **JIT provisioning**: Creates WordPress users automatically from SAML attributes
- **Account linking**: Links existing users to a SAML account at login or on the profile screen
- **SP metadata**: Publishes the SP metadata XML at `/saml/metadata`
- **SLO support**: Single Logout (IdP-initiated / SP-initiated)

## Architecture

### Packages

```
wppack/security          ← Authentication foundation (AuthenticationManager, AuthenticatorInterface)
    ↑
wppack/saml-security     ← SAML 2.0 implementation (SamlAuthenticator, SamlEntryPoint, ...)
    ↑
wppack/saml-login-plugin ← WordPress integration (DI, routing, settings)
```

### Layers

```
src/Plugin/SamlLoginPlugin/
├── wppack-saml-login.php                        ← Bootstrap (Kernel::registerPlugin)
├── src/
│   ├── SamlLoginPlugin.php                      ← PluginInterface implementation
│   ├── SamlLoginForm.php                        ← Login form (button, SSO-only redirect)
│   ├── SamlAccountLinks.php                     ← Linking and unlinking on the profile screen
│   ├── Admin/
│   │   ├── SamlLoginSettingsPage.php            ← Settings page
│   │   └── SamlLoginSettingsController.php      ← Settings REST API
│   ├── Configuration/
│   │   └── SamlLoginConfiguration.php           ← Settings VO (constants / options / environment variables)
│   └── DependencyInjection/
│       └── SamlLoginPluginServiceProvider.php   ← Service registration
└── tests/
```

The controllers of the endpoints (`SamlMetadataController`, `SamlAcsController`, `SamlSloController`) are in `wppack/saml-security`.

### Authentication flow

#### SP-initiated SSO

```
┌─ Browser ──────────────────────────────────────┐
│                                                │
│  1. Open /wp-login.php                         │
│     → With the login button (automatically if  │
│       SSO-only), SamlEntryPoint redirects to   │
│       the IdP SSO URL                          │
│                                                │
│  2. Authenticate at the IdP (username/password)│
│                                                │
│  3. The IdP POSTs a SAMLResponse to /saml/acs  │
│     → SamlAcsController                        │
│     → AuthenticationManager                    │
│     → SamlAuthenticator::authenticate()        │
│     → SamlUserResolver::resolveUser()          │
│     → Start the session and redirect           │
│                                                │
└────────────────────────────────────────────────┘
```

#### IdP-initiated SSO

```
┌─ Browser ──────────────────────────────────────┐
│                                                │
│  1. Click the WordPress app in the IdP portal  │
│                                                │
│  2. The IdP POSTs a SAMLResponse to /saml/acs  │
│     → This Response does not log the user in:  │
│       SP-initiated SSO is started instead      │
│                                                │
└────────────────────────────────────────────────┘
```

#### Single Logout (SLO)

```
┌─ IdP-initiated SLO ────────────────────────────┐
│                                                │
│  1. The IdP sends a SAMLRequest to /saml/slo   │
│     with GET                                   │
│     → SamlSloController                        │
│     → receiveLogoutRequest() (checks issuer,   │
│       signature and expiry; 400 on failure)    │
│  2. Log out if the NameID is the current user's│
│  3. Return a LogoutResponse to the IdP SLO URL │
│     (home_url() without an SLO URL)            │
│                                                │
└────────────────────────────────────────────────┘
```

In SP-initiated SLO, a LogoutRequest is sent to `SAML_IDP_SLO_URL` when a user who logged in with SAML logs out of WordPress. Without `SAML_IDP_SLO_URL`, the user is logged out of WordPress only.

## Dependencies

| Package | Purpose |
|-----------|------|
| wppack/saml-security | SAML 2.0 authentication (SamlAuthenticator, SamlEntryPoint, SamlLogoutHandler) |
| wppack/security | Authentication foundation (AuthenticationManager, AuthenticatorInterface) |
| wppack/event-dispatcher | Event system (SamlResponseReceivedEvent) |
| wppack/dependency-injection | DI container |
| wppack/kernel | Plugin bootstrap (PluginInterface) |

## Namespace

```
WPPack\Plugin\SamlLoginPlugin\
```

## Settings

### Environment variables

Configure the plugin with `define()` in `wp-config.php`. Environment variables (`$_ENV`, `getenv()`) are supported too. Whatever is not set there can be set in the admin (Settings → SAML Login).

Precedence: **constant > option (network option on a multisite) > environment variable > default**

#### Required

| Variable | Description |
|------|------|
| `SAML_IDP_ENTITY_ID` | IdP Entity ID |
| `SAML_IDP_SSO_URL` | IdP SSO endpoint URL |
| `SAML_IDP_X509_CERT` or `SAML_IDP_X509_CERT_FILE` | IdP certificate (content or file path). See [X.509 certificate](#x509-certificate) |

#### Optional

| Variable | Default | Description |
|------|-----------|------|
| `SAML_IDP_SLO_URL` | `null` | IdP SLO URL (null = SLO disabled) |
| `SAML_SP_ENTITY_ID` | `home_url()` (of the main site on a multisite) | SP Entity ID |
| `SAML_METADATA_PATH` | `/saml/metadata` | Path of the SP metadata |
| `SAML_ACS_PATH` | `/saml/acs` | Path of the ACS |
| `SAML_SLO_PATH` | `/saml/slo` | Path of the SLO endpoint |
| `SAML_SP_NAMEID_FORMAT` | `unspecified` | NameID format |
| `SAML_WANT_ASSERTIONS_SIGNED` | `true` | Asks for signed Assertions in the SP metadata (a signature on the Response or the Assertion is always required) |
| `SAML_SSO_ONLY` | `false` | If `true`, replaces wp-login.php with the IdP login and refuses password logins (see [Linking existing users](#linking-existing-users)) |
| `SAML_AUTO_PROVISION` | `false` | JIT provisioning |
| `SAML_LINK_EXISTING_USERS` | `never` | When a login binds the NameID to an existing user (`never` / `email`) |
| `SAML_EMAIL_ATTRIBUTE` | `email` | Name of the email address attribute |
| `SAML_FIRST_NAME_ATTRIBUTE` | `firstName` | Name of the first name attribute |
| `SAML_LAST_NAME_ATTRIBUTE` | `lastName` | Name of the last name attribute |
| `SAML_DISPLAY_NAME_ATTRIBUTE` | `displayName` | Name of the display name attribute |

### X.509 certificate

A file path is recommended in production:

```php
// File path (recommended)
define('SAML_IDP_X509_CERT_FILE', '/etc/saml/idp-cert.pem');

// Direct value
define('SAML_IDP_X509_CERT', 'MIID...');
```

In both cases, give the certificate as PEM (with the `-----BEGIN CERTIFICATE-----` and `-----END CERTIFICATE-----` lines) or as the Base64 body alone. In an environment variable, line breaks can be written as `\n`. Of a file with several certificates, the first one is used.

If `SAML_IDP_X509_CERT` is set (as a constant, in the admin or as an environment variable), it takes precedence over `SAML_IDP_X509_CERT_FILE`.

### NameID format

Short names can be used:

| Short name | URN |
|--------|-----|
| `emailAddress` | `urn:oasis:names:tc:SAML:1.1:nameid-format:emailAddress` |
| `persistent` | `urn:oasis:names:tc:SAML:2.0:nameid-format:persistent` |
| `transient` | `urn:oasis:names:tc:SAML:2.0:nameid-format:transient` |
| `unspecified` | `urn:oasis:names:tc:SAML:1.1:nameid-format:unspecified` |

A full URN can be given as well.

### Multisite

The settings are stored in a network option (`get_site_option` / `update_site_option`) and every site uses the same settings. On a multisite, only users with the `manage_network_options` capability (super admins) can change them; site administrators (`manage_options`) cannot. This prevents a site administrator from setting another IdP on their own site and logging in as a user of the network, including a super admin. The settings page is in the network admin, whether the plugin is activated for the network or per site. On a single site, the settings are stored in `wp_options` and can be changed in the site's admin with `manage_options`.

The ACS, SLO and metadata URLs are built from the main site's URL. Register only the main site's URLs with the IdP. For a login started on a subsite with another domain, the main site's ACS forwards the Response to the subsite's ACS.

## Configuration from IdP metadata

`IdpMetadataParser` reads the `IdpSettings` (Entity ID, SSO URL, SLO URL and certificate) from the IdP metadata XML. See the [saml-security documentation](../ja/components/security/saml-security.md#idp-メタデータの取り込み) (Japanese) for details.

> [!NOTE]
> The settings page cannot import IdP metadata. Set the values you read as constants or on the settings page. The SP metadata for the IdP is available from "Download SP Metadata" on the settings page or at `/saml/metadata`.

## IdP setup guide

### Keycloak

```php
// wp-config.php
define('SAML_IDP_ENTITY_ID', 'http://localhost:8081/realms/master');
define('SAML_IDP_SSO_URL', 'http://localhost:8081/realms/master/protocol/saml');
define('SAML_IDP_SLO_URL', 'http://localhost:8081/realms/master/protocol/saml');
define('SAML_IDP_X509_CERT_FILE', '/path/to/keycloak-cert.pem');
define('SAML_AUTO_PROVISION', true);
```

In the Keycloak admin console:
1. Clients → Create → SAML Client
2. Client ID: the same value as `home_url()`
3. Valid Redirect URIs: `https://your-site.com/saml/acs`
4. IDP Initiated SSO URL Name: any name

### Okta

```php
define('SAML_IDP_ENTITY_ID', 'http://www.okta.com/exk...');
define('SAML_IDP_SSO_URL', 'https://your-org.okta.com/app/.../sso/saml');
define('SAML_IDP_X509_CERT_FILE', '/path/to/okta-cert.pem');
```

### Azure AD (Entra ID)

```php
define('SAML_IDP_ENTITY_ID', 'https://sts.windows.net/{tenant-id}/');
define('SAML_IDP_SSO_URL', 'https://login.microsoftonline.com/{tenant-id}/saml2');
define('SAML_IDP_SLO_URL', 'https://login.microsoftonline.com/{tenant-id}/saml2');
define('SAML_IDP_X509_CERT_FILE', '/path/to/azure-cert.pem');
```

### Google Workspace

```php
define('SAML_IDP_ENTITY_ID', 'https://accounts.google.com/o/saml2?idpid=...');
define('SAML_IDP_SSO_URL', 'https://accounts.google.com/o/saml2/idp?idpid=...');
define('SAML_IDP_X509_CERT_FILE', '/path/to/google-cert.pem');
```

## User provisioning

### JIT provisioning

With `SAML_AUTO_PROVISION=true`, users authenticated by the IdP who do not exist yet are created automatically:

```php
define('SAML_AUTO_PROVISION', true);
```

The following user data is synced from the SAML attributes (on creation and when an existing user logs in):
- `email` → `user_email`
- `firstName` → `first_name`
- `lastName` → `last_name`
- `displayName` → `display_name`

New users get the "New User Default Role" of the site that handles the login. To assign roles by SAML attributes, use the [Role Provisioning plugin](./role-provisioning-plugin.md).

### Linking existing users

`SAML_LINK_EXISTING_USERS` ("Link Existing Users" on the settings page) decides whether a login is linked to an existing WordPress user who has no NameID stored.

| Value | Behaviour |
|---|---|
| `never` (default) | A login does not link. If the email address or login name from the IdP matches an existing user, authentication fails. Users link their account on their profile after logging in |
| `email` | Links when the email address matches. A matching login name does not link |

Use `email` only when the IdP manages the email addresses and usernames and you are moving existing users to SAML as a whole. SAML has no attribute that says an email address was verified, so there is no counterpart to OAuth's `verified_email`.

```php
define('SAML_LINK_EXISTING_USERS', 'email');
```

The NameID is stored at the first login, and users are resolved by NameID from then on. A user with a different NameID stored is not linked.

A user created by SCIM ([SCIM plugin](./scim-plugin.md)) is linked even with `never` if the NameID equals their login name (the SCIM `userName`), because the IdP's administrators decide both values. A matching email address alone does not link them.

> [!WARNING]
> With `never` on an SSO-only site (`SAML_SSO_ONLY`), users who existed before SSO was introduced are refused at their first SSO login. They cannot log in with a password either, so they cannot link their account from their profile. Have users link their accounts before you make the site SSO-only, or use `email` if the IdP manages the email addresses and usernames. The same applies to users created by SCIM when the NameID and the login name differ (for example, when the NameID is the email address and `userName` is another value).

> [!NOTE]
> With `SAML_SSO_ONLY` enabled, nobody can log in with a password, by username or by email address. This includes direct submissions to `wp-login.php`, XML-RPC and the login forms of other plugins. Application passwords (REST API and XML-RPC) still work. If you are locked out, for example because the IdP is down, add `define('SAML_SSO_ONLY', false);` to `wp-config.php`: it takes precedence over the settings page and lets you log in with a password again. Remove the line once the IdP is back.

### Linking after login

Logged-in users can link and unlink a SAML account under "Single Sign-On" on their profile screen (`profile.php`). "Link" goes to the IdP and, after authentication, stores the NameID for the logged-in user. A link completes only in the browser that started it, and it requires an HTTPS site. If the SAML account is linked to another user, or the user is linked to another SAML account, the profile shows an error. "Unlink" deletes the stored NameID. Linking does not log the user in again. On an SSO-only site (`SAML_SSO_ONLY`) the link is how the user logs in, so "Unlink" is not shown.

#### Customizing attribute names

If the IdP's attribute names differ from the defaults, change them with constants or environment variables:

```php
// For Azure AD (Entra ID)
define('SAML_EMAIL_ATTRIBUTE', 'http://schemas.xmlsoap.org/ws/2005/05/identity/claims/emailaddress');
define('SAML_FIRST_NAME_ATTRIBUTE', 'http://schemas.xmlsoap.org/ws/2005/05/identity/claims/givenname');
define('SAML_LAST_NAME_ATTRIBUTE', 'http://schemas.xmlsoap.org/ws/2005/05/identity/claims/surname');
define('SAML_DISPLAY_NAME_ATTRIBUTE', 'http://schemas.xmlsoap.org/ws/2005/05/identity/claims/name');
```

### Custom attribute mapping

In addition to the default attribute mapping, SAML attributes can be saved as WordPress user meta.

A listener for `SamlUserAttributesMappedEvent` changes the user data and user meta to be saved. The event is dispatched when a user is created and when an existing user logs in. Register the listener class as a service in the DI container. The values are saved without sanitization, so sanitize them in the listener:

```php
use WPPack\Component\EventDispatcher\Attribute\AsEventListener;
use WPPack\Component\Security\Bridge\SAML\Event\SamlUserAttributesMappedEvent;

final class CustomSamlMapper
{
    #[AsEventListener]
    public function __invoke(SamlUserAttributesMappedEvent $event): void
    {
        $attrs = $event->getAttributes();
        $meta = $event->getUserMeta();

        // Combine several attributes and save them as meta
        $dept = $attrs['department'][0] ?? '';
        $org = $attrs['organization'][0] ?? '';
        if ($dept !== '' && $org !== '') {
            $meta['org_department'] = sanitize_text_field($org . ' / ' . $dept);
            $event->setUserMeta($meta);
        }
    }
}
```

See the [saml-security documentation](../ja/components/security/saml-security.md#属性マッピングのカスタマイズ) (Japanese) for details.

## Security considerations

- **Certificate management**: In production, give the file path with `SAML_IDP_X509_CERT_FILE`. If you store the certificate directly in an environment variable, use a secret management service
- **Response validation**: A signature on the Response or the Assertion is always required. The plugin checks that the Destination and Recipient are the ACS URL, the Audience is the SP's EntityID, the Issuer is the IdP's EntityID, and the Response has not expired
- **Replay protection**: An Assertion can log in only once. InResponseTo must be the ID of an unused request this SP issued (stored in a site transient shared by the whole network)
- **Login CSRF protection**: A Response is accepted only in the browser that started the login (cookie `wppack_saml_binding`). A site without HTTPS cannot use the cookie, so logins are not bound to the browser and this protection does not apply. For a login started from the IdP's app list (IdP-initiated), the Response received does not log the user in; a login from the site is started instead. If the user is already logged in at the IdP, this only adds one more redirect
- **Login button**: The "Login with SSO" button points to `wp-login.php?action=saml_login`, and the request to the IdP is created when it is clicked
- **Linking existing users**: `SAML_LINK_EXISTING_USERS=never` (default). A matching email address alone does not log anyone in to an existing account. Users link their account on their profile after logging in
- **SLO**: Unsigned LogoutRequests are rejected. A `SAMLResponse` alone does not log the user out
- **NameID binding**: The user's NameID is stored in `wp_usermeta`, which prevents impersonation by changing the NameID
- **SensitiveParameter**: The certificate is protected from leaking into stack traces with the `#[\SensitiveParameter]` attribute
