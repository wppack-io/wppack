# OAuthLoginPlugin

English | [日本語](../ja/plugins/oauth-login-plugin.md)

Lets users log in to WordPress by OAuth 2.0 / OpenID Connect with accounts of Google, Microsoft Entra ID, GitHub, LINE, Yahoo! JAPAN and others. 18 kinds of IdPs, and any other IdP that complies with OpenID Connect, can be used at the same time.

```mermaid
sequenceDiagram
    actor B as Browser
    participant W as WordPress
    participant I as IdP

    B->>W: Chooses a button on the login page<br/>/oauth/google/authorize
    W->>B: Redirects to the IdP
    B->>I: Logs in
    I->>B: Returns an authorization code
    B->>W: /oauth/google/callback
    W->>I: Exchanges the code for tokens
    I->>W: ID token, user information
    W->>B: Logs the user in and returns to the page
```

| Goal | Page |
|---|---|
| Connect to an IdP | [Setting up](#setting-up) |
| See examples for each IdP | [Settings for each IdP](#settings-for-each-idp) |
| Look up a setting | [Settings](#settings) |
| Link existing users to accounts of the IdP | [Linking existing users](#linking-existing-users) |
| Create users automatically | [Creating users automatically](#creating-users-automatically) |
| Disable logging in with a password | [SSO only mode](#sso-only-mode) |
| Assign roles | [RoleProvisioningPlugin](role-provisioning-plugin.md) |

## Setting up

PHP 8.2 or later and WordPress 7.2 or later are required. Use HTTPS in production.

```bash
composer require wppack/oauth-login-plugin
```

### 1. Register an application with the IdP

Create an OAuth client in the admin of the IdP and register this callback URL.

```
https://example.com/oauth/{provider name}/callback
```

The provider name is the one you set in step 2, for example `google`. On a multisite, use the URL of the main site.

### 2. Add the provider

Activate the plugin, choose **Add Provider** at **Settings > OAuth Login**, and enter the type, client ID and client secret. **Callback URL** shows the URL to register with the IdP. The login page shows the buttons in the order of the providers.

You can also use the constant `OAUTH_PROVIDERS`. The keys are the provider names.

```php
// wp-config.php
define('OAUTH_PROVIDERS', [
    'google' => [
        'type'          => 'google',
        'client_id'     => 'your-client-id.apps.googleusercontent.com',
        'client_secret' => 'GOCSPX-...',
    ],
]);
```

In the environment variable `OAUTH_PROVIDERS`, set the same content as JSON. Instead of writing `client_secret` in `wp-config.php`, we recommend an environment variable or a secret management service such as AWS Secrets Manager.

These providers can be combined with those added in the admin. For the same name, `OAUTH_PROVIDERS` takes precedence. Providers in `OAUTH_PROVIDERS` cannot be changed in the admin.

### 3. Set how users are found

By default, only existing users whose email address matches one that the IdP reports as verified can log in. Set this up as described in [Linking existing users](#linking-existing-users) and [Creating users automatically](#creating-users-automatically).

## Settings for each IdP

Examples for `OAUTH_PROVIDERS`. To use several IdPs, list them in one array.

```php
define('OAUTH_PROVIDERS', [
    'google' => [
        'type'          => 'google',
        'client_id'     => 'your-client-id.apps.googleusercontent.com',
        'client_secret' => 'GOCSPX-...',
        'hosted_domain' => 'example.com', // Restrict to a Google Workspace domain (optional)
    ],
    'entra-id' => [
        'type'          => 'entra-id',
        'client_id'     => 'xxxxxxxx-xxxx-xxxx-xxxx-xxxxxxxxxxxx',
        'client_secret' => 'your-client-secret',
        'tenant_id'     => 'xxxxxxxx-xxxx-xxxx-xxxx-xxxxxxxxxxxx',
    ],
    'github' => [
        'type'          => 'github',
        'client_id'     => 'Iv1.xxxxxxxxxxxx',
        'client_secret' => 'your-client-secret',
    ],
    'keycloak' => [
        'type'          => 'keycloak',
        'client_id'     => 'wordpress',
        'client_secret' => 'your-client-secret',
        'domain'        => 'keycloak.example.com/realms/master',
    ],
    'my-idp' => [
        'type'          => 'oidc', // Any other IdP that complies with OpenID Connect
        'client_id'     => 'wordpress',
        'client_secret' => 'your-client-secret',
        'discovery_url' => 'https://idp.example.com/.well-known/openid-configuration',
        'label'         => 'My IdP',
    ],
]);
```

| IdP | How to register |
|---|---|
| Google | [Google](../components/security/oauth/providers.md#google). Set the scopes `openid`, `email` and `profile` on the OAuth consent screen |
| Microsoft Entra ID | [Microsoft Entra ID](../components/security/oauth/providers.md#microsoft-entra-id). Add `openid`, `email` and `profile` under **API permissions** |
| GitHub | [GitHub](../components/security/oauth/providers.md#github). Only an email address that is public on the profile is available |
| Keycloak | The steps below |

In Keycloak, register the client as follows.

1. Choose **Create client** under **Clients**, and OpenID Connect for **Client type**.
2. Set **Client ID** to any value, for example `wordpress`.
3. Add the callback URL to **Valid redirect URIs**.
4. Turn on **Client authentication** and get the secret on the **Credentials** tab.

## Settings

### Provider settings

| Field in the admin | Key in `OAUTH_PROVIDERS` | Default | Meaning |
|---|---|---|---|
| Type | `type` | (required) | [Identifier of the provider](../components/security/oauth/providers.md#supported-providers) |
| Name | Key of the array | (required) | Name used in the URLs. Lowercase letters, digits and hyphens only |
| Client ID | `client_id` | (required) | Client ID issued by the IdP |
| Client Secret | `client_secret` | (required) | Secret issued by the IdP |
| Tenant ID | `tenant_id` | — | Required for `entra-id`. [Possible values](../components/security/oauth/providers.md#microsoft-entra-id) |
| Domain | `domain` | — | Required for `okta`, `auth0`, `onelogin`, `keycloak` and `cognito`. [Examples](../components/security/oauth/providers.md#okta-auth0-onelogin-keycloak-cognito) |
| Discovery URL | `discovery_url` | — | Required for `oidc`. URL of the Discovery Document |
| Hosted Domain | `hosted_domain` | — | `google` only. Google Workspace domain that can log in |
| Scopes | `scopes` | Depends on the type | Scopes to request. An array in the constant, separated by spaces in the admin |
| Auto-create Users | `auto_provision` | Value of `OAUTH_AUTO_PROVISION` | [Creating users automatically](#creating-users-automatically) |
| Link Existing Users by Email | `link_existing_users` | `verified_email` | [Linking existing users](#linking-existing-users) |
| Label | `label` | Provider name | Name shown on the button |
| Button Style | `button_style` | Depends on the type | Colors of the button (`light`, `dark`, `brand` and others). The possible values depend on the type |

A provider without its required settings is not used.

The default scopes of most types are `openid`, `email` and `profile`. These types differ:

| Type | Default scopes |
|---|---|
| `amazon` | `profile` |
| `apple` | `openid`, `email`, `name` |
| `discord` | `identify`, `email` |
| `facebook` | `email`, `public_profile` |
| `github` | `user:email` |

### General settings

Constants take precedence over environment variables, then come the settings in the admin and the defaults.

| Field in the admin | Constant or environment variable | Default | Meaning |
|---|---|---|---|
| SSO Only Mode | `OAUTH_SSO_ONLY` | `false` | [Replace the login page with the IdP](#sso-only-mode) |
| Auto-create Users | `OAUTH_AUTO_PROVISION` | `false` | [Creating users automatically](#creating-users-automatically). Can be changed for each provider |
| Button Display | `OAUTH_BUTTON_DISPLAY` | `icon-text` | Form of the buttons: `icon-text` (Icon + Text), `icon-left` (Icon Left + Text), `icon-only` (Icon Only), `text-only` (Text Only) |
| Authorize Path | `OAUTH_AUTHORIZE_PATH` | `/oauth/{provider}/authorize` | Path that starts a login |
| Callback Path | `OAUTH_CALLBACK_PATH` | `/oauth/{provider}/callback` | Path that receives the answer of the IdP |
| Verify Path | `OAUTH_VERIFY_PATH` | `/oauth/{provider}/verify` | Path that takes over a login from the main site on a multisite |

### Multisite

The settings page is in the network admin, and all sites use the same settings. Changing them requires `manage_network_options` in addition to `manage_options`. This prevents the administrator of a site from setting another IdP and logging in as another user of the network.

Only the callback URL of the main site is registered with the IdP. For a login started on a subsite, the main site handles the callback and [hands the login over to the subsite](../components/security/oauth/reference.md#multisite).

## Linking existing users

At the first login, the identifier that the IdP issues for each account (subject ID) is saved with the WordPress user. From then on, the user is found by the subject ID.

**Link Existing Users by Email** (`link_existing_users`) of each provider sets when a login is linked to an existing user with the same email address.

| Value | Behavior |
|---|---|
| `verified_email` (default) | Linked only if the IdP returns `email_verified: true` |
| `email` | Linked if the email address matches. Use it only if the IdP verifies email addresses |
| `never` | Not linked. Users link their account [on the profile screen](#linking-on-the-profile-screen) |

- A matching login name does not link.
- A user linked to another account of the same provider is not linked.
- With an IdP that does not return `email_verified`, such as GitHub, `verified_email` links no one. Link the account on the profile screen.
- Users created by SCIM are linked under the same conditions. The subject ID of OAuth differs from `userName` of SCIM, so they are not treated specially as they are [with SAML](saml-login-plugin.md#users-created-by-scim).

### Linking on the profile screen

Logged-in users choose **Link** or **Unlink** for each provider under **Linked Accounts** on their profile screen.

- **Link** goes to the IdP and, after authentication, saves the subject ID with the logged-in user. The site must use HTTPS.
- An error is shown if the account is linked to another user, or if another account of the same provider is linked already.
- In SSO only mode, **Unlink** is not shown, because the link is how the user logs in.

## Creating users automatically

With **Auto-create Users** (`OAUTH_AUTO_PROVISION`, or `auto_provision` of a provider) enabled, a user is created if someone authenticated by the IdP has no matching user.

The role is the "New User Default Role" of the site that handles the login (the main site on a multisite). To assign roles by claims, use [RoleProvisioningPlugin](role-provisioning-plugin.md).

| Claim | WordPress field | Updated |
|---|---|---|
| `email` | `user_email` | On creation only |
| `name` | `display_name` | On creation and at every login |
| `given_name` | `first_name` | On creation and at every login |
| `family_name` | `last_name` | On creation and at every login |

## SSO only mode

With **SSO Only Mode** (`OAUTH_SSO_ONLY`) enabled, `wp-login.php` is replaced by logging in at the IdP. With one provider, it goes straight to the IdP; with several, it shows only their buttons.

Logging in with a password is disabled, including direct submissions to `wp-login.php`, XML-RPC and the login forms of other plugins. Application passwords (REST API and XML-RPC) still work.

> [!WARNING]
> Existing users who are not linked to an account of the IdP, and are not linked when they log in, can no longer log in, nor link their account on the profile screen.
>
> Entra ID does not send `email_verified`, so the default `verified_email` does not link its users. If `tenant_id` is the tenant ID of your organization and the administrators of the tenant control the email addresses, use `email`. If you use `email` with a setting that allows several tenants, such as `common`, users of other tenants can log in with any email address.

If you cannot log in, for example because the IdP is down, add the following line to `wp-config.php` to log in with a password. It takes precedence over the settings in the admin. Remove it once the IdP is back.

```php
define('OAUTH_SSO_ONLY', false);
```

## Internals

[oauth-security](../components/security/oauth/README.md) handles OAuth. The plugin provides the settings page, the buttons in the login form, the links on the profile screen, and the routes.

| Path | Method | Content |
|---|---|---|
| `/oauth/{provider}/authorize` | GET | Starts a login and redirects to the IdP |
| `/oauth/{provider}/callback` | GET, POST | Receives the answer of the IdP. Apple uses POST |
| `/oauth/{provider}/verify` | POST | Takes over a login from the main site on a multisite |
| `/wp-json/wppack/v1/oauth-login/settings` | GET, POST | Gets and saves the settings |

The settings are stored in the network option `wppack_oauth_login` (in `wp_options` on a single site).

## Related documentation

- [OAuth providers](../components/security/oauth/providers.md): supported providers and how to register
- [OAuth users](../components/security/oauth/users.md): how the user is found, and what is saved
- [OAuth reference](../components/security/oauth/reference.md): authentication flow, events and hooks, security measures
