# OAuthLoginPlugin

English | [日本語](../ja/plugins/oauth-login-plugin.md)

A plugin that integrates multi-provider OAuth 2.0 / OpenID Connect authentication into WordPress. It uses the `wppack/oauth-security` component and provides configuration through constants or the admin, DI container integration and routing.

## Overview

OAuthLoginPlugin makes the OAuth/OIDC authentication of `wppack/oauth-security` available as a WordPress plugin:

- **Multiple providers**: Use 18 IdPs, including Google, Microsoft Entra ID, GitHub, LINE and Yahoo! JAPAN, and generic OpenID Connect (`oidc`) at the same time
- **SSO integration**: Adds OAuth login buttons to wp-login.php, or replaces it entirely
- **Configuration**: Through `define()` in `wp-config.php` or the admin (environment variables are not read)
- **JIT provisioning**: Creates WordPress users automatically from the ID token / UserInfo
- **Account linking**: Links existing users to an OAuth account at login or on the profile screen
- **PKCE support**: Authorization Code Flow with PKCE (except GitHub and Facebook)

## Architecture

### Packages

```
wppack/security            ← Authentication foundation (AuthenticationManager, AuthenticatorInterface)
    ^
wppack/oauth-security      ← OAuth 2.0 / OIDC implementation (OAuthAuthenticator, OAuthEntryPoint, ...)
    ^
wppack/oauth-login-plugin  ← WordPress integration (DI, routing, settings)
```

### Layers

```
src/Plugin/OAuthLoginPlugin/
├── wppack-oauth-login.php                        ← Bootstrap (Kernel::registerPlugin)
├── src/
│   ├── OAuthLoginPlugin.php                      ← PluginInterface implementation
│   ├── OAuthLoginForm.php                        ← Login form (renders the buttons)
│   ├── OAuthAccountLinks.php                     ← Linking and unlinking on the profile screen
│   ├── Admin/
│   │   ├── OAuthLoginSettingsPage.php            ← Settings page
│   │   └── OAuthLoginSettingsController.php      ← Settings REST API
│   ├── Configuration/
│   │   ├── OAuthLoginConfiguration.php           ← Settings VO (constants / options)
│   │   └── ProviderConfiguration.php             ← Per-provider settings VO
│   └── DependencyInjection/
│       └── OAuthLoginPluginServiceProvider.php   ← Service registration
└── tests/
```

The controllers of the endpoints (`OAuthAuthorizeController`, `OAuthCallbackController`, `OAuthVerifyController`) are in `wppack/oauth-security`.

### Authentication flow

#### SP-initiated OAuth (Authorization Code Flow with PKCE)

```
┌─ Browser ──────────────────────────────────────────────────┐
│                                                            │
│  1. Open /wp-login.php                                     │
│     → OAuthLoginForm shows the OAuth login buttons         │
│     (SSO-only with one provider: redirects directly)       │
│                                                            │
│  2. Click the "Login with Google" button                   │
│     → /oauth/google/authorize                              │
│     → OAuthAuthorizeController                             │
│     → OAuthEntryPoint creates state + PKCE code_verifier   │
│     → Redirect to the IdP's Authorization Endpoint         │
│                                                            │
│  3. Authenticate at the IdP (username/password, MFA, etc.) │
│                                                            │
│  4. The IdP returns an authorization code to               │
│     /oauth/google/callback                                 │
│     → OAuthCallbackController                              │
│     → AuthenticationManager → OAuthAuthenticator           │
│     → TokenExchanger exchanges the code for tokens         │
│     → Validate the ID token / fetch UserInfo               │
│     → OAuthUserResolver resolves the user                  │
│     → Start the session and redirect                       │
│                                                            │
└────────────────────────────────────────────────────────────┘
```

#### Cross-site authentication on a multisite

```
┌─ Multisite ──────────────────────────────────────────────────────┐
│                                                                  │
│  1. Click a login button on a subsite (blog2.example.com)        │
│     → /oauth/google/authorize → redirect to the IdP              │
│                                                                  │
│  2. The IdP calls back /oauth/google/callback on the main site   │
│     (redirect_uri is always built from the main site's URL)      │
│                                                                  │
│  3. The main site exchanges the token and resolves the user      │
│     → CrossSiteRedirector creates a one-time token               │
│     → POST redirect to /oauth/google/verify on the subsite       │
│                                                                  │
│  4. OAuthVerifyController on the subsite verifies the token      │
│     → Start the session and redirect to the original page        │
│                                                                  │
└──────────────────────────────────────────────────────────────────┘
```

## Dependencies

| Package | Purpose |
|-----------|------|
| wppack/oauth-security | OAuth 2.0 / OIDC authentication (OAuthAuthenticator, OAuthEntryPoint, TokenExchanger) |
| wppack/security | Authentication foundation (AuthenticationManager, AuthenticatorInterface, AuthenticationSession) |
| wppack/event-dispatcher | Event system |
| wppack/dependency-injection | DI container |
| wppack/kernel | Plugin bootstrap (PluginInterface) |

## Namespace

```
WPPack\Plugin\OAuthLoginPlugin\
```

## Settings

### OAUTH_PROVIDERS

Define the `OAUTH_PROVIDERS` constant as an array in `wp-config.php`. The keys are the provider names (used in the URL paths) and the values are the provider settings. They can be combined with providers added in the admin; for the same name, the constant takes precedence. A provider that lacks a required item is not used.

Provider names may contain only lowercase letters, digits and hyphens (`/^[a-z0-9\-]+$/`).

#### Google

```php
define('OAUTH_PROVIDERS', [
    'google' => [
        'type'          => 'google',
        'client_id'     => 'your-client-id.apps.googleusercontent.com',
        'client_secret' => 'GOCSPX-...',
        'hosted_domain' => 'example.com',  // Optional: restrict to a Google Workspace domain
        'label'         => 'Google',       // Optional: button label
    ],
]);
```

#### Microsoft Entra ID

```php
define('OAUTH_PROVIDERS', [
    'entra-id' => [
        'type'          => 'entra-id',
        'client_id'     => 'xxxxxxxx-xxxx-xxxx-xxxx-xxxxxxxxxxxx',
        'client_secret' => 'your-client-secret',
        'tenant_id'     => 'xxxxxxxx-xxxx-xxxx-xxxx-xxxxxxxxxxxx', // Required
        'label'         => 'Entra ID',
    ],
]);
```

#### GitHub

```php
define('OAUTH_PROVIDERS', [
    'github' => [
        'type'          => 'github',
        'client_id'     => 'Iv1.xxxxxxxxxxxx',
        'client_secret' => 'your-client-secret',
        'scopes'        => ['user:email'],  // Default: ['user:email']
        'label'         => 'GitHub',
    ],
]);
```

#### Generic OIDC

```php
define('OAUTH_PROVIDERS', [
    'keycloak' => [
        'type'          => 'oidc',
        'client_id'     => 'wordpress',
        'client_secret' => 'your-client-secret',
        'discovery_url' => 'https://keycloak.example.com/realms/master/.well-known/openid-configuration',
        'label'         => 'Keycloak',
    ],
]);
```

#### Using several providers at once

```php
define('OAUTH_PROVIDERS', [
    'google' => [
        'type'          => 'google',
        'client_id'     => 'google-client-id',
        'client_secret' => 'google-client-secret',
        'hosted_domain' => 'example.com',
        'label'         => 'Google',
    ],
    'entra-id' => [
        'type'          => 'entra-id',
        'client_id'     => 'entra-client-id',
        'client_secret' => 'entra-client-secret',
        'tenant_id'     => 'your-tenant-id',
        'label'         => 'Entra ID',
    ],
    'github' => [
        'type'          => 'github',
        'client_id'     => 'github-client-id',
        'client_secret' => 'github-client-secret',
        'label'         => 'GitHub',
    ],
]);
```

### Provider parameters

#### Required

| Parameter | Description |
|-----------|------|
| `type` | Provider type (`google`, `entra-id`, `github`, `oidc`, etc.; see the list below) |
| `client_id` | OAuth Client ID |
| `client_secret` | OAuth Client Secret |

The available types are `amazon`, `apple`, `auth0`, `cognito`, `d-account`, `discord`, `entra-id`, `facebook`, `github`, `google`, `keycloak`, `line`, `microsoft` (personal accounts), `oidc`, `okta`, `onelogin`, `slack`, `yahoo` and `yahoo-japan`.

> [!WARNING]
> `d-account` cannot complete a login: the provider has no JWKS URI, and the plugin has no setting for it, so the ID token cannot be verified.

#### Optional

| Parameter | Default | Description |
|-----------|-----------|------|
| `label` | Provider name | Label of the login button |
| `tenant_id` | - | Microsoft Entra ID tenant ID (required for the `entra-id` type). A GUID or `common` / `organizations` / `consumers` |
| `hosted_domain` | `null` | Google Workspace domain restriction (for the `google` type) |
| `discovery_url` | `null` | OIDC Discovery URL (required for the `oidc` type) |
| `scopes` | Depends on the type | OAuth scopes: an array in `OAUTH_PROVIDERS`, space-separated on the settings page. `['openid', 'email', 'profile']` for most types, `['user:email']` for GitHub |
| `auto_provision` | Global value | JIT provisioning for this provider |
| `link_existing_users` | `verified_email` | When a login is linked to an existing user (`verified_email` / `email` / `never`) |
| `domain` | - | Provider domain (required for the `okta`, `auth0`, `onelogin`, `keycloak` and `cognito` types) |
| `button_style` | `null` | Button style (`light`, `dark`, `brand`, etc.; the available values depend on the type) |

### Global settings

| Constant | Default | Description |
|------|-----------|------|
| `OAUTH_SSO_ONLY` | `false` | If `true`, replaces wp-login.php with the OAuth login. With one provider it redirects directly to the IdP; with several it shows only the provider buttons. Password logins are refused (see [Linking existing users](#linking-existing-users)) |
| `OAUTH_AUTO_PROVISION` | `false` | JIT user provisioning (can be overridden by each provider's `auto_provision`) |
| `OAUTH_AUTHORIZE_PATH` | `/oauth/{provider}/authorize` | Path of the authorization endpoint |
| `OAUTH_CALLBACK_PATH` | `/oauth/{provider}/callback` | Path of the callback endpoint |
| `OAUTH_VERIFY_PATH` | `/oauth/{provider}/verify` | Path of the verification endpoint |
| `OAUTH_BUTTON_DISPLAY` | `icon-text` | How the login buttons are displayed (`icon-text`, `icon-left`, `icon-only`, `text-only`) |

The precedence is **constant > option (network option on a multisite) > default**.

## Multisite support

The settings are stored in a network option (`get_site_option` / `update_site_option`) and every site uses the same settings. On a multisite, only users with the `manage_network_options` capability (super admins) can change them; site administrators (`manage_options`) cannot. This prevents a site administrator from setting another IdP on their own site and logging in as a user of the network, including a super admin. The settings page is in the network admin, whether the plugin is activated for the network or per site. On a single site, the settings are stored in `wp_options` and can be changed in the site's admin with `manage_options`.

On a multisite, the OAuth `redirect_uri` is built from the main site's URL, so that only one Callback URL has to be registered with the IdP.

```
redirect_uri = get_home_url(main_site_id, '/oauth/{provider}/callback')
```

### Cross-site redirect

An authentication request from a subsite is handled as follows:

1. The authorization request starts at the subsite's `/oauth/{provider}/authorize` (with the original URL in `return_to`)
2. The IdP calls back the main site's `/oauth/{provider}/callback`
3. `CrossSiteRedirector` stores a one-time token in a site transient shared by the network
4. The browser is redirected to the subsite's `/oauth/{provider}/verify` with an automatic form POST
5. `OAuthVerifyController` verifies the token and the subsite's binding cookie, and starts the session on the subsite

The state is also stored in a site transient shared by the network, so the main site can receive the callback of a login started on a subsite.

## User provisioning

### JIT provisioning

With `OAUTH_AUTO_PROVISION` set to `true` (or `auto_provision` set for a provider), users authenticated by the IdP who do not exist yet are created automatically:

```php
define('OAUTH_AUTO_PROVISION', true);
```

The following user data is set from the ID token / UserInfo:
- `email` → `user_email` (on creation only)
- `name` → `display_name`
- `given_name` → `first_name`
- `family_name` → `last_name`

Everything except `user_email` is also synced each time an existing user logs in.

New users get the "New User Default Role" of the site that handles the login (the main site on a multisite). To assign roles by claims, use the [Role Provisioning plugin](./role-provisioning-plugin.md).

### Linking existing users

Each provider's `link_existing_users` decides whether a login is linked to an existing WordPress user. On the settings page, choose it under "Link Existing Users by Email" for each provider.

| Value | Behaviour |
|---|---|
| `verified_email` (default) | Links only when the provider returns the email address with `email_verified: true` and the user with that address has no subject ID yet |
| `email` | Links when the email address matches. Use it only when the IdP verifies email addresses |
| `never` | A login does not link. Users link their account on their profile after logging in |

A matching login name does not link. Providers that do not return `email_verified`, such as GitHub, are not linked to existing users with `verified_email`; use linking after login instead.

> [!WARNING]
> On an SSO-only site (`OAUTH_SSO_ONLY`), existing users whom a login does not link (users who existed before SSO was introduced, or users created by SCIM) cannot log in. They cannot log in with a password either, so they cannot link their account from their profile. Entra ID does not send `email_verified`, so the default `verified_email` does not link its users. If `tenant_id` is your own tenant ID (not `common` or `organizations`) and the tenant's administrators manage the email addresses, use `email`. With `email` on a multi-tenant setup (such as `common`), users of other tenants can claim any email address.
>
> Unlike SAML, there is no special linking for users created by SCIM. The OAuth subject ID is a different value from the SCIM `userName`, and there is no IdP-managed value to match them by.

> [!NOTE]
> With `OAUTH_SSO_ONLY` enabled, nobody can log in with a password, by username or by email address. This includes direct submissions to `wp-login.php`, XML-RPC and the login forms of other plugins. Application passwords (REST API and XML-RPC) still work. If you are locked out, for example because the IdP is down, add `define('OAUTH_SSO_ONLY', false);` to `wp-config.php`: it takes precedence over the settings page and lets you log in with a password again. Remove the line once the IdP is back.

```php
define('OAUTH_PROVIDERS', [
    'github' => [
        'type'                => 'github',
        'client_id'           => '...',
        'client_secret'       => '...',
        'link_existing_users' => 'never',
    ],
]);
```

### Linking after login

Logged-in users can link and unlink an OAuth account for each provider under "Linked Accounts" on their profile screen (`profile.php`). "Link" goes to the authorization endpoint with a nonce and, after authentication at the IdP, stores the subject ID for the logged-in user. If the account is linked to another user, or the user is linked to another account of the same provider, the profile shows an error. "Unlink" deletes the stored subject ID. Linking does not log the user in again. On an SSO-only site (`OAUTH_SSO_ONLY`) the link is how the user logs in, so "Unlink" is not shown.

## IdP setup guide

### Google

1. [Google Cloud Console](https://console.cloud.google.com/) → APIs & Services → Credentials
2. Create an OAuth 2.0 Client ID
3. Authorized redirect URI: `https://your-site.com/oauth/google/callback`
4. Set the scopes `email`, `profile` and `openid` on the OAuth consent screen

```php
define('OAUTH_PROVIDERS', [
    'google' => [
        'type'          => 'google',
        'client_id'     => 'your-client-id.apps.googleusercontent.com',
        'client_secret' => 'GOCSPX-...',
        'hosted_domain' => 'example.com', // Google Workspace domain restriction
    ],
]);
```

### Microsoft Entra ID

1. [Azure Portal](https://portal.azure.com/) → Microsoft Entra ID → App registrations → New registration
2. Redirect URI: `https://your-site.com/oauth/entra-id/callback` (Web platform)
3. Certificates & secrets → create a new client secret
4. API permissions → add `openid`, `email` and `profile`

```php
define('OAUTH_PROVIDERS', [
    'entra-id' => [
        'type'          => 'entra-id',
        'client_id'     => 'xxxxxxxx-xxxx-xxxx-xxxx-xxxxxxxxxxxx',
        'client_secret' => 'your-client-secret',
        'tenant_id'     => 'xxxxxxxx-xxxx-xxxx-xxxx-xxxxxxxxxxxx',
    ],
]);
```

### GitHub

1. [GitHub Settings](https://github.com/settings/developers) → OAuth Apps → New OAuth App
2. Authorization callback URL: `https://your-site.com/oauth/github/callback`
3. Get the Client ID and Client Secret

```php
define('OAUTH_PROVIDERS', [
    'github' => [
        'type'          => 'github',
        'client_id'     => 'Iv1.xxxxxxxxxxxx',
        'client_secret' => 'your-client-secret',
    ],
]);
```

> [!NOTE]
> GitHub supports OAuth 2.0 only (not OpenID Connect). It issues no ID token, so the user data comes from the UserInfo API (`/user`). Only an email address that is public on the GitHub profile is available.

### Keycloak

1. Keycloak admin console → Clients → Create client
2. Client type: OpenID Connect
3. Client ID: any (e.g. `wordpress`)
4. Valid redirect URIs: `https://your-site.com/oauth/keycloak/callback`
5. Client authentication: On → get the Client Secret on the Credentials tab

```php
define('OAUTH_PROVIDERS', [
    'keycloak' => [
        'type'          => 'keycloak',
        'client_id'     => 'wordpress',
        'client_secret' => 'your-client-secret',
        'domain'        => 'keycloak.example.com/realms/master',
    ],
]);
```

### Settings in the admin

The plugin can also be configured in the admin (Settings → OAuth Login; on a multisite, Settings in the network admin):

- **Providers**: Add, delete and reorder providers
- **Brand styles**: Choose a button style (light, dark, brand, etc.) for each provider
- **Button display**: Icon + Text / Icon Left + Text / Icon Only / Text Only
- **Button preview**: A live preview of the selected style

Providers defined by a constant (`OAUTH_PROVIDERS`) cannot be edited in the admin (they are shown as read-only). Providers defined in the option (the network option on a multisite) can be edited there.

## Security considerations

- **PKCE (Proof Key for Code Exchange)**: Authorization Code Flow with PKCE is used for every provider except GitHub and Facebook. It protects against interception of the authorization code
- **State validation**: A state parameter is generated and validated to prevent CSRF attacks. It is kept in a site transient for 10 minutes, and checked and deleted at the callback
- **Browser binding**: The browser that starts a login gets a `wppack_oauth_binding` cookie, and the callback completes only in a browser with the same cookie. Someone tricked into opening the callback URL of a login another person started is not logged in to that account (login CSRF protection). On a site without HTTPS, this protection does not apply to logins that return with a POST from another origin (Apple, or another domain of a multisite), and accounts cannot be linked that way
- **HTTPS**: Use HTTPS in production. IdPs generally require HTTPS for the OAuth redirect_uri as well
- **`#[\SensitiveParameter]`**: `client_secret` is protected from leaking into stack traces with the `#[\SensitiveParameter]` attribute
- **hostedDomain validation**: With `hosted_domain` set for the Google provider, only accounts of that domain can authenticate. The `hd` claim of the ID token is checked on the server
- **ID token validation**: For OIDC providers, the public keys are fetched from the JWKS endpoint, and the ID token's signature, issuer, audience, expiry and nonce are validated
- **Secret management**: Instead of writing `client_secret` directly in `wp-config.php`, use environment variables or a secret management service (such as AWS Secrets Manager)

## Endpoints

| Method | Path | Description |
|---------|------|------|
| GET | `/oauth/{provider}/authorize` | Starts the authorization request. Generates the state and the PKCE code_verifier and redirects to the IdP's Authorization Endpoint |
| GET, POST | `/oauth/{provider}/callback` | Callback from the IdP. Exchanges the authorization code for tokens and completes the user's authentication. POST is for Apple (`response_mode=form_post`) |
| POST | `/oauth/{provider}/verify` | Cross-site token verification on a multisite. Verifies the one-time token issued by the main site and starts the session on the subsite |

The paths have the form `/oauth/{provider}/...` by default. They can be changed individually with `OAUTH_AUTHORIZE_PATH`, `OAUTH_CALLBACK_PATH` and `OAUTH_VERIFY_PATH`.
