# SamlLoginPlugin

English | [日本語](../ja/plugins/saml-login-plugin.md)

Lets users log in to WordPress by SAML 2.0 with the account of an IdP such as Okta, Microsoft Entra ID, Google Workspace or Keycloak. The plugin adds a button to the login page, or replaces the login page with the IdP.

```mermaid
sequenceDiagram
    actor B as Browser
    participant W as WordPress
    participant I as IdP

    B->>W: Chooses the button on the login page
    W->>B: Redirects to the IdP
    B->>I: Logs in
    I->>B: Returns a signed Response
    B->>W: POST to /saml/acs
    W->>B: Logs the user in and returns to the page
```

| Goal | Page |
|---|---|
| Connect to an IdP | [Setting up](#setting-up) |
| Look up a setting | [Settings](#settings) |
| Link existing users to accounts of the IdP | [Linking existing users](#linking-existing-users) |
| Create users automatically | [Creating users automatically](#creating-users-automatically) |
| Disable logging in with a password | [SSO only mode](#sso-only-mode) |
| Log out of the IdP as well | [Single logout](#single-logout) |
| Assign roles | [RoleProvisioningPlugin](role-provisioning-plugin.md) |

## Setting up

PHP 8.2 or later and WordPress 7.2 or later are required. Use HTTPS in production.

```bash
composer require wppack/saml-login-plugin
```

### 1. Register WordPress with the IdP

Create a SAML application in the admin of the IdP and register the following values. On a multisite, use the URL of the main site.

| Item | Value |
|---|---|
| ACS URL | `https://example.com/saml/acs` |
| Entity ID | `https://example.com` (the value of `home_url()`) |
| SP metadata | `https://example.com/saml/metadata`, or **Download SP Metadata** on the settings page |

The SP metadata is available after step 2. For where to register them in Okta, Microsoft Entra ID and Google Workspace, see [IdP settings](../components/security/saml/identity-providers.md). In Keycloak, register them as follows.

1. Under **Clients**, create a client of the SAML type.
2. Set **Client ID** to the value of `home_url()`.
3. Set **Valid Redirect URIs** to `https://example.com/saml/acs`.
4. Set **IDP Initiated SSO URL Name** to any name.

### 2. Set the data of the IdP

Activate the plugin and save the entity ID, SSO URL and X.509 certificate of the IdP at **Settings > SAML Login**. You can also use constants or environment variables.

```php
// wp-config.php
define('SAML_IDP_ENTITY_ID', 'http://www.okta.com/exk...');
define('SAML_IDP_SSO_URL', 'https://your-org.okta.com/app/.../sso/saml');
define('SAML_IDP_X509_CERT_FILE', '/etc/saml/idp-cert.pem');
```

| IdP | `SAML_IDP_ENTITY_ID` | `SAML_IDP_SSO_URL` | `SAML_IDP_SLO_URL` |
|---|---|---|---|
| Okta | `http://www.okta.com/exk...` | `https://your-org.okta.com/app/.../sso/saml` | — |
| Microsoft Entra ID | `https://sts.windows.net/{tenant-id}/` | `https://login.microsoftonline.com/{tenant-id}/saml2` | Same as the SSO URL |
| Google Workspace | `https://accounts.google.com/o/saml2?idpid=...` | `https://accounts.google.com/o/saml2/idp?idpid=...` | — |
| Keycloak | `https://keycloak.example.com/realms/master` | `https://keycloak.example.com/realms/master/protocol/saml` | Same as the SSO URL |

The settings page cannot import the metadata (XML) of an IdP. To read the values in code, use [`IdpMetadataParser`](../components/security/saml/identity-providers.md#importing-idp-metadata).

### 3. Set how users are found

By default, no users are created and no existing users are linked. Set this up as described in [Linking existing users](#linking-existing-users) and [Creating users automatically](#creating-users-automatically).

## Settings

Constants take precedence over environment variables, then come the settings in the admin and the defaults. A field that is set as a constant or environment variable cannot be changed in the admin.

| Field in the admin | Constant or environment variable | Default | Meaning |
|---|---|---|---|
| Entity ID (IdP) | `SAML_IDP_ENTITY_ID` | (required) | Entity ID of the IdP |
| SSO URL | `SAML_IDP_SSO_URL` | (required) | SSO URL of the IdP |
| X.509 Certificate | `SAML_IDP_X509_CERT` | (required) | [Certificate](#certificate) of the IdP |
| — | `SAML_IDP_X509_CERT_FILE` | — | Path of the certificate file |
| Single Logout URL | `SAML_IDP_SLO_URL` | — | [Single logout](#single-logout) URL of the IdP |
| Entity ID (SP) | `SAML_SP_ENTITY_ID` | `home_url()` | Entity ID of WordPress. On a multisite, the default is the URL of the main site |
| Metadata Path | `SAML_METADATA_PATH` | `/saml/metadata` | Path of the SP metadata |
| ACS Path | `SAML_ACS_PATH` | `/saml/acs` | Path that receives the Response |
| SLO Path | `SAML_SLO_PATH` | `/saml/slo` | Path of single logout |
| NameID Format | `SAML_SP_NAMEID_FORMAT` | `unspecified` | [Format of the NameID](#format-of-the-nameid) |
| Require Signed Assertions | `SAML_WANT_ASSERTIONS_SIGNED` | `true` | Request signed Assertions from the IdP in the SP metadata. A signature on the Response or the Assertion is required whatever the value |
| Auto-create Users | `SAML_AUTO_PROVISION` | `false` | [Creating users automatically](#creating-users-automatically) |
| Link Existing Users | `SAML_LINK_EXISTING_USERS` | `never` | [Linking existing users](#linking-existing-users) (`never`, `email`) |
| Email Attribute | `SAML_EMAIL_ATTRIBUTE` | `email` | Name of the attribute with the email address |
| First Name Attribute | `SAML_FIRST_NAME_ATTRIBUTE` | `firstName` | Name of the attribute with the first name |
| Last Name Attribute | `SAML_LAST_NAME_ATTRIBUTE` | `lastName` | Name of the attribute with the last name |
| Display Name Attribute | `SAML_DISPLAY_NAME_ATTRIBUTE` | `displayName` | Name of the attribute with the display name |
| SSO Only Mode | `SAML_SSO_ONLY` | `false` | [Replace the login page with the IdP](#sso-only-mode) |

### Certificate

In production, we recommend setting the path of a file with `SAML_IDP_X509_CERT_FILE`. If you set the certificate itself in an environment variable, use a secret management service.

- PEM and its Base64 body alone are supported.
- In an environment variable, line breaks can be written as `\n`.
- If a file contains several certificates, the first one is used.
- `SAML_IDP_X509_CERT_FILE` is not used if there is a certificate in `SAML_IDP_X509_CERT` or in the admin.

### Format of the NameID

Set one of these short names, or a full URN.

| Short name | URN |
|---|---|
| `emailAddress` | `urn:oasis:names:tc:SAML:1.1:nameid-format:emailAddress` |
| `persistent` | `urn:oasis:names:tc:SAML:2.0:nameid-format:persistent` |
| `transient` | `urn:oasis:names:tc:SAML:2.0:nameid-format:transient` |
| `unspecified` | `urn:oasis:names:tc:SAML:1.1:nameid-format:unspecified` |

### Attribute names

Change these if the attribute names of the IdP differ from the defaults. An example for Microsoft Entra ID:

```php
define('SAML_EMAIL_ATTRIBUTE', 'http://schemas.xmlsoap.org/ws/2005/05/identity/claims/emailaddress');
define('SAML_FIRST_NAME_ATTRIBUTE', 'http://schemas.xmlsoap.org/ws/2005/05/identity/claims/givenname');
define('SAML_LAST_NAME_ATTRIBUTE', 'http://schemas.xmlsoap.org/ws/2005/05/identity/claims/surname');
define('SAML_DISPLAY_NAME_ATTRIBUTE', 'http://schemas.xmlsoap.org/ws/2005/05/identity/claims/name');
```

### Multisite

The settings page is in the network admin, and all sites use the same settings. Changing them requires `manage_network_options` in addition to `manage_options`. This prevents the administrator of a site from setting another IdP and logging in as another user of the network.

Only the URLs of the main site are registered with the IdP. For a login started on a subsite with another domain, the main site [forwards the Response to the subsite](../components/security/saml/reference.md#multisite).

## Linking existing users

At the first login, the identifier of the user at the IdP (NameID) is saved with the WordPress user. From then on, the user is found by the NameID.

**Link Existing Users** (`SAML_LINK_EXISTING_USERS`) sets whether a login is linked to an existing user with the same email address.

| Value | Behavior |
|---|---|
| `never` (default) | Not linked. If the email address or login name matches an existing user, the login fails. Users link their account [on the profile screen](#linking-on-the-profile-screen) |
| `email` | Linked if the email address matches. A matching login name does not link |

Use `email` only if the IdP controls the email addresses and usernames. SAML has no attribute that says whether an email address is verified.

A user with another NameID saved is not linked.

### Users created by SCIM

A user created by [ScimPlugin](scim-plugin.md) is linked even with `never` if the login name (`userName` of SCIM) equals the NameID, because the administrators of the IdP decide both values. A matching email address alone does not link them.

### Linking on the profile screen

Logged-in users choose **Link** or **Unlink** under **Single Sign-On** on their profile screen.

- **Link** goes to the IdP and, after authentication, saves the NameID with the logged-in user. The site must use HTTPS, and the link must be completed in the same browser.
- An error is shown if the account is linked to another user, or if another account is linked already.
- In SSO only mode, **Unlink** is not shown, because the link is how the user logs in.

## Creating users automatically

With **Auto-create Users** (`SAML_AUTO_PROVISION`) enabled, a user is created if someone authenticated by the IdP has no matching user.

The role is the "New User Default Role" of the site that handles the login. To assign roles by attributes, use [RoleProvisioningPlugin](role-provisioning-plugin.md).

The email address, first name, last name and display name are updated with the values of the IdP on creation and at every login of an existing user. To save other attributes as user meta, create a [listener for `SamlUserAttributesMappedEvent`](../components/security/saml/users.md#changing-values-before-they-are-saved) and register it as a service in `register()` of your own plugin. Values added by a listener are not sanitized, so sanitize them in the listener.

```php
use WPPack\Component\EventDispatcher\Attribute\AsEventListener;
use WPPack\Component\Security\Bridge\SAML\Event\SamlUserAttributesMappedEvent;

final class CustomSamlMapper
{
    #[AsEventListener]
    public function __invoke(SamlUserAttributesMappedEvent $event): void
    {
        $attributes = $event->getAttributes();
        $meta = $event->getUserMeta();

        // Combine several attributes and save them
        $department = $attributes['department'][0] ?? '';
        $organization = $attributes['organization'][0] ?? '';
        if ($department !== '' && $organization !== '') {
            $meta['org_department'] = sanitize_text_field($organization . ' / ' . $department);
            $event->setUserMeta($meta);
        }
    }
}
```

## SSO only mode

With **SSO Only Mode** (`SAML_SSO_ONLY`) enabled, opening `wp-login.php` goes to the IdP. Logging in with a password is disabled, including direct submissions to `wp-login.php`, XML-RPC and the login forms of other plugins. Application passwords (REST API and XML-RPC) still work.

> [!WARNING]
> If **Link Existing Users** is `never`, existing users who are not linked can no longer log in, nor link their account on the profile screen. Before you enable this mode, ask users to link their accounts, or change the setting to `email` if the IdP controls the email addresses and usernames. The same applies to users created by SCIM if the NameID differs from the login name.

If you cannot log in, for example because the IdP is down, add the following line to `wp-config.php` to log in with a password. It takes precedence over the settings in the admin. Remove it once the IdP is back.

```php
define('SAML_SSO_ONLY', false);
```

## Single logout

With `SAML_IDP_SLO_URL` set, a user who logged in by SAML and logs out of WordPress is logged out of the IdP as well. Without it, only WordPress logs the user out.

When a user logs out of the IdP, the plugin verifies the signature of the request that the IdP sends to `/saml/slo`, and logs the user out of WordPress too. Register `https://example.com/saml/slo` with the IdP as the single logout URL.

## Internals

[saml-security](../components/security/saml/README.md) handles SAML. The plugin provides the settings page, the button in the login form, the links on the profile screen, and the routes.

| Path | Method | Content |
|---|---|---|
| `/saml/metadata` | GET | SP metadata |
| `/saml/acs` | POST | Receives the Response |
| `/saml/slo` | GET | Single logout |
| `/wp-login.php?action=saml_login` | GET | Starts a login. The button on the login page links to it |
| `/wp-json/wppack/v1/saml-login/settings` | GET, POST | Gets and saves the settings |
| `/wp-json/wppack/v1/saml-login/metadata` | GET | Downloads the SP metadata |

The settings are stored in the network option `wppack_saml_login` (in `wp_options` on a single site).

For a login started from the app list of the IdP, the Response received is not used; [a login from WordPress is started instead](../components/security/saml/README.md#logging-in-from-the-app-list-of-the-idp).

## Related documentation

- [IdP settings](../components/security/saml/identity-providers.md)
- [SAML users](../components/security/saml/users.md): how the user is found, and saving attributes
- [SAML reference](../components/security/saml/reference.md): authentication flow, events and hooks, security measures
