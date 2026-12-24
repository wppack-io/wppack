# SamlSecurity

English | [日本語](../../ja/components/security/saml-security.md)

SAML 2.0 SP (Service Provider) authentication bridge

## Overview

| Item | Value |
|------|-----|
| Package | `wppack/saml-security` |
| Namespace | `WPPack\Component\Security\Bridge\SAML\` |
| Layer | Abstraction (Bridge) |
| Main dependencies | `wppack/security`, `litesaml/lightsaml` |

A Bridge package that integrates SAML 2.0 SSO authentication with an external IdP (Okta, Azure AD, Google Workspace and so on) into the WPPack Security component. It wraps `litesaml/lightsaml` and plugs it into the WordPress authentication flow.

## Installation

```bash
composer require wppack/saml-security
```

## Configuration

### IdP settings (IdpSettings)

Defines the IdP (Identity Provider):

```php
use WPPack\Component\Security\Bridge\SAML\Configuration\IdpSettings;

$idpSettings = new IdpSettings(
    entityId: 'https://idp.example.com/metadata',
    ssoUrl: 'https://idp.example.com/sso',
    sloUrl: 'https://idp.example.com/slo',          // Single Logout URL (optional)
    x509Cert: 'MIIC...',
);
```

| Parameter | Type | Description |
|-----------|------|------|
| `entityId` | `string` | Entity ID of the IdP |
| `ssoUrl` | `string` | SSO endpoint URL |
| `sloUrl` | `?string` | SLO endpoint URL |
| `x509Cert` | `string` | X.509 certificate of the IdP, as PEM or as its Base64 body alone. The line breaks of the PEM may be a literal `\n` or lost. Of a certificate chain, the first one is used |

### SP settings (SpSettings)

Defines the SP (Service Provider = the WordPress site):

```php
use WPPack\Component\Security\Bridge\SAML\Configuration\SpSettings;

$spSettings = new SpSettings(
    entityId: 'https://example.com',
    acsUrl: 'https://example.com/saml/acs',
    sloUrl: 'https://example.com/saml/slo',     // optional
    nameIdFormat: 'urn:oasis:names:tc:SAML:1.1:nameid-format:emailAddress',
);
```

| Parameter | Type | Default | Description |
|-----------|------|-----------|------|
| `entityId` | `string` | — | Entity ID of the SP |
| `acsUrl` | `string` | — | Assertion Consumer Service URL |
| `sloUrl` | `?string` | `null` | Single Logout URL |
| `nameIdFormat` | `string` | `urn:oasis:names:tc:SAML:1.1:nameid-format:unspecified` | NameID format written to the SP metadata |

### SAML configuration (SamlConfiguration)

Combines the IdP and SP settings and controls the security options:

```php
use WPPack\Component\Security\Bridge\SAML\Configuration\SamlConfiguration;

$configuration = new SamlConfiguration(
    idpSettings: $idpSettings,
    spSettings: $spSettings,
    wantAssertionsSigned: true,     // WantAssertionsSigned of the SP metadata
);
```

## Importing IdP metadata

### IdpMetadataParser

Creates an `IdpSettings` from the metadata XML that the IdP provides. Instead of setting `entityId`, `ssoUrl`, `x509Cert` and so on by hand, you import the metadata XML as a whole.

```php
use WPPack\Component\Security\Bridge\SAML\Configuration\IdpMetadataParser;

$parser = new IdpMetadataParser();

// From an XML string
$idpSettings = $parser->parseXml($xmlString);

// From a file
$idpSettings = $parser->parseFile('/path/to/idp-metadata.xml');

// From a remote URL (metadata endpoint of the IdP)
$idpSettings = $parser->parseRemoteUrl('https://idp.example.com/metadata');
```

The result is returned as an `IdpSettings` object:

| Metadata element | Mapped to |
|---------------|-------------|
| `entityID` | `IdpSettings::$entityId` |
| `SingleSignOnService[Redirect] Location` | `IdpSettings::$ssoUrl` (the first element when there is none for HTTP-Redirect) |
| `SingleLogoutService[Redirect] Location` | `IdpSettings::$sloUrl` (the first element when there is none for HTTP-Redirect, `null` when there is no element) |
| `KeyDescriptor[signing] X509Certificate` | `IdpSettings::$x509Cert` (the first `KeyDescriptor` when there is no `signing` one) |

When there are several signing certificates, only the first one is used.

An `InvalidArgumentException` is thrown when fetching or parsing fails, or when the metadata lacks a required element.

## Exporting SP metadata

### SpMetadataExporter

Generates the SP metadata XML and writes it to a file:

```php
use WPPack\Component\Security\Bridge\SAML\Configuration\SpMetadataExporter;

$exporter = new SpMetadataExporter($configuration);

// Get as an XML string
$xml = $exporter->toXml();

// Write to a file
$exporter->exportToFile('/path/to/sp-metadata.xml');
```

`toXml()` uses the metadata model of `litesaml/lightsaml` to generate the SP metadata XML from the `SamlConfiguration`.

`exportToFile()` throws a `RuntimeException` when the file cannot be written.

## Authentication flow

### SP-initiated SSO

```mermaid
sequenceDiagram
    actor B as Browser
    participant E as SamlEntryPoint
    participant I as IdP
    participant S as SamlAuthenticator
    participant A as AuthenticationManager

    B->>E: Click the login button<br/>start()
    E->>E: Store the ID of the AuthnRequest and<br/>the hash of the browser's cookie
    E->>I: AuthnRequest (HTTP-Redirect)
    B->>I: Authenticate at the IdP
    I->>S: POST the SAMLResponse to the ACS URL<br/>supports() → true
    Note over S: authenticate()
    S->>S: Validate signature, destination, Issuer, expiry,<br/>Audience, InResponseTo and replay
    S->>S: Dispatch SamlResponseReceivedEvent,<br/>return a SelfValidatingPassport
    S->>S: createToken()<br/>Resolve the user with SamlUserResolver
    S->>S: onAuthenticationSuccess()<br/>Save the NameID and SessionIndex for SLO
    S->>A: RedirectResponse to RelayState (same origin only)
    A->>A: Clear the existing session with wp_clear_auth_cookie()
    A->>A: Establish the session with wp_set_auth_cookie(), fire wp_login
    A->>B: Send the redirect
```

### IdP-initiated SSO

When a login starts at the IdP, a SAMLResponse is also POSTed to the ACS URL and validated by the same `SamlAuthenticator`. However, that Response does not log the user in; an SP-initiated login is started instead. If `RelayState` is not a URL of this site, the login returns to `admin_url()`. For details, see [Browser binding and IdP-initiated login](#browser-binding-and-idp-initiated-login).

## Components

### SamlAuthenticator

The core class, which implements `AuthenticatorInterface` of the Security component.

```php
use WPPack\Component\Security\Bridge\SAML\SamlAuthenticator;
use WPPack\Component\Security\Bridge\SAML\Factory\SamlAuthFactory;

$factory = new SamlAuthFactory($configuration);

$authenticator = new SamlAuthenticator(
    authFactory: $factory,
    userResolver: $userResolver,
    dispatcher: $eventDispatcher,
    blogContext: $blogContext,         // BlogContextInterface
    messageStore: $messageStore,       // SamlMessageStore
    sessionManager: $sessionManager,   // SamlSessionManager (for SLO; optional)
    acsPath: '/saml/acs',              // ACS path (default: /saml/acs)
    crossSiteRedirector: null,         // for multisite (see below)
    entryPoint: $entryPoint,           // to restart an IdP-initiated login (see below; optional)
);
```

- `supports()`: `true` when the request is a POST with a `SAMLResponse` parameter and its path matches `acsPath`. The comparison uses the path without the directory of the site (`SitePath`), so write `/saml/acs` even for a site in a subdirectory such as `https://example.com/blog`
- `authenticate()`: validates the SAMLResponse with `litesaml/lightsaml` and returns a `SelfValidatingPassport`
- `createToken()`: creates a `PostAuthenticationToken` (with the blog ID on a multisite when there is a `crossSiteRedirector`)
- `onAuthenticationSuccess()`: saves the NameID and SessionIndex for SLO, and returns a redirect to a same-origin `RelayState` (otherwise `admin_url()`). `AuthenticationManager` establishes the session
- `onAuthenticationFailure()`: redirects to `wp-login.php?saml_error=true` (error details are only reported through hooks). A failed link returns to where it started with `saml_link_error=1`

`SamlMessageStore` keeps the AuthnRequests that were sent (for 10 minutes) and the Assertions that were used in site transients shared by the network. `SamlSessionManager` saves the NameID and SessionIndex used for SLO in user meta.

Assign `SamlAcsController` to the ACS route. It hands the request to `AuthenticationManager`, which lets `SamlAuthenticator` process it.

### SamlEntryPoint

The entry point of SP-initiated SSO:

```php
use WPPack\Component\Security\Bridge\SAML\SamlEntryPoint;

$entryPoint = new SamlEntryPoint(
    authFactory: $factory,
    authSession: $authSession,       // AuthenticationSession
    request: $request,
    messageStore: $messageStore,     // SamlMessageStore (the same as for SamlAuthenticator)
);

// Redirect to the IdP (does not return)
$entryPoint->start(returnTo: admin_url());

// Get only the login URL (no redirect). Call it before any output
$loginUrl = $entryPoint->getLoginUrl(returnTo: admin_url());
```

`start()` and `getLoginUrl()` may set the browser binding cookie (`wppack_saml_binding`), so call them before any page output. For a login link, point it at a page that calls `start()` (the button of the plugin links to `wp-login.php?action=saml_login`).

#### Browser binding and IdP-initiated login

The ID of an AuthnRequest is stored together with the hash of the cookie of the browser that started it. A Response is accepted only when it arrives from the browser that started the request in its InResponseTo. This prevents an attack in which someone starts a login with their own IdP account, keeps the Response, and has another browser send it, so that the other person is logged in to the attacker's account (login CSRF). The cookie is `SameSite=None; Secure`, because only such a cookie is sent with the cross-site POST from the IdP. A site that is not HTTPS cannot use this cookie, so normal logins are accepted without a browser binding (login CSRF is not prevented; use HTTPS in production).

The binding uses `WPPack\Component\Security\Authentication\BrowserBinding` of the Security component (shared with the OAuth bridge; the cookie name is `SamlEntryPoint::BINDING_COOKIE_NAME`).

An IdP-initiated Response (one without InResponseTo) is validated but not used to log in, because there is no way to tell which browser started it, and the same attack could not be prevented. When `entryPoint` is passed to `SamlAuthenticator`, an SP-initiated login is started on the spot (`onAuthenticationFailure()` receives an `UnsolicitedResponseException` and redirects to the IdP). The user is already logged in at the IdP, so the IdP returns a new Response right away, and logging in from the IdP's app list keeps working. If RelayState is a URL of this site, it becomes the return destination. Without `entryPoint`, an IdP-initiated Response ends in a login error.

#### SSO-only setup (onLoginInit)

Calling `onLoginInit()` from a `login_init` listener disables the WordPress form login and redirects requests for `wp-login.php` to the IdP. The entry point does not register any hook itself (in the SAML Login plugin, `SamlLoginForm` calls it only for SSO-only):

```php
use WPPack\Component\EventDispatcher\Attribute\AsEventListener;

final class SsoOnlyLogin
{
    public function __construct(private readonly SamlEntryPoint $entryPoint) {}

    #[AsEventListener(event: 'login_init')]
    public function onLoginInit(): void
    {
        $this->entryPoint->onLoginInit();
    }
}
```

What `onLoginInit()` does:

| Hook | Description |
|--------|------|
| `login_init` action | Redirects GET requests for `wp-login.php` to the IdP |

It does not register the `login_url` filter. If an AuthnRequest were issued every time a login link is rendered, just rendering a page would store many request IDs, and it would no longer be possible to tell which request a response answers. Login links keep pointing at `wp-login.php`, which redirects to the IdP in `login_init` when visited.

`action` parameters other than `logout`, `postpass` and `confirmaction` (the confirmation of a personal data request), such as `lostpassword` and `register`, are redirected to the IdP. With `?interim-login` (the session-expired modal) it does not redirect. Without `?reauth`, a logged-in user goes to `redirect_to` (default `admin_url()`) instead of the IdP. With `?saml_error`, an error page (403) is shown instead of the login form. `?loggedout=true` is redirected to `home_url()` to avoid a re-authentication loop when SLO is not configured.

### SamlMetadataController

A controller that provides the SP metadata XML to the IdP. It delegates to `SpMetadataExporter`:

```php
use WPPack\Component\Security\Bridge\SAML\Configuration\SpMetadataExporter;
use WPPack\Component\Security\Bridge\SAML\SamlMetadataController;

$exporter = new SpMetadataExporter($configuration);
$controller = new SamlMetadataController($exporter);

// Get as an HTTP response (Content-Type: application/xml)
$response = $controller();
```

Use it when you register the SP metadata URL (for example `https://example.com/saml/metadata`) in the admin console of the IdP.

If you need the XML string itself or want to write it to a file, use `SpMetadataExporter` directly (see "Exporting SP metadata").

### SamlLogoutHandler

Handles SAML Single Logout (SLO). The logout itself is done by `SamlSloController`. It clears the SAML session data and logs the user out only when a LogoutRequest that arrived at `/saml/slo` passes validation and its NameID matches the NameID saved for the current user. A `SAMLResponse` (the answer to a LogoutRequest this SP sent) does not log anyone out; it only redirects. The logout was already done before the request was sent, and logging out here would give any page a way to log its visitors out. Messages are accepted with the HTTP-Redirect binding (GET).

`SamlLogoutListener` starts SLO from a logout in WordPress. At the end of `wp_logout`, it calls `initiateLogout()` for users who have a saved NameID.

```php
use WPPack\Component\Security\Bridge\SAML\SamlLogoutHandler;

$logoutHandler = new SamlLogoutHandler(
    authFactory: $factory,
    redirectAfterLogout: home_url(),
);

// SP-Initiated Logout: send a LogoutRequest to the IdP (does not return once sent)
$logoutHandler->initiateLogout(
    nameId: $nameId,
    sessionIndex: $sessionIndex,
    returnTo: home_url(),
);

// IdP-Initiated Logout: validate the LogoutRequest from the IdP and get the URL of the LogoutResponse
$logoutRequest = $logoutHandler->receiveLogoutRequest($request);
$url = $logoutHandler->logoutResponseUrl($logoutRequest, $relayState);
```

| Method | Description |
|---------|------|
| `initiateLogout()` | Sends a LogoutRequest to the IdP and exits. Returns without doing anything when the IdP has no SLO URL |
| `receiveLogoutRequest()` | Validates and returns a LogoutRequest from the IdP. Checks that the Issuer is the EntityID of the IdP, that it is signed and the signature validates with the IdP's certificate, and that `NotOnOrAfter` has not passed; otherwise throws an `AuthenticationException` |
| `logoutResponseUrl()` | The URL that sends the LogoutResponse to a LogoutRequest (with `InResponseTo`, Status Success) to the SLO URL of the IdP. `null` when the IdP has no SLO URL |
| `isLogoutRequest($request)` | Whether the query has `SAMLRequest` |
| `isLogoutResponse($request)` | Whether the query has `SAMLResponse` |

### SamlAttributesBadge

A Badge that holds the attributes of the SAML response. It is added to the Passport automatically:

```php
use WPPack\Component\Security\Bridge\SAML\Badge\SamlAttributesBadge;

// Get it from the Passport
$badge = $passport->getBadge(SamlAttributesBadge::class);

$nameId = $badge->getNameId();
$email = $badge->getAttribute('email');
$groups = $badge->getAttributeValues('groups');
$sessionIndex = $badge->getSessionIndex();
```

### SamlResponseReceivedEvent

An event dispatched after the SAMLResponse has been validated and before the user is resolved (not dispatched when a logged-in user links an account):

```php
use WPPack\Component\Security\Bridge\SAML\Event\SamlResponseReceivedEvent;

final class SamlAuditListener
{
    public function __invoke(SamlResponseReceivedEvent $event): void
    {
        $nameId = $event->getNameId();
        $attributes = $event->getAttributes();
        $sessionIndex = $event->getSessionIndex();

        // Write an audit log, etc.
    }
}
```

## User resolution

### SamlUserResolverInterface

The interface that resolves a WordPress user from the SAML NameID and attributes:

```php
interface SamlUserResolverInterface
{
    /**
     * @param array<string, list<string>> $attributes
     */
    public function resolveUser(string $nameId, array $attributes): \WP_User;

    /**
     * A link started by a logged-in user
     *
     * @param array<string, list<string>> $attributes
     */
    public function linkUser(\WP_User $user, string $nameId, array $attributes): \WP_User;
}
```

### SamlUserResolver (default implementation)

Provides the default user resolution logic:

```php
use WPPack\Component\Security\Authentication\ExistingUserLinking;
use WPPack\Component\Security\Bridge\SAML\UserResolution\SamlAttributeMapping;
use WPPack\Component\Security\Bridge\SAML\UserResolution\SamlUserResolver;

$userResolver = new SamlUserResolver(
    userRepository: $userRepository,     // UserRepositoryInterface
    sanitizer: $sanitizer,               // Sanitizer
    autoProvision: true,                 // create users who do not exist (default: false)
    emailAttribute: 'email',             // name of the email address attribute
    firstNameAttribute: 'firstName',     // name of the first name attribute
    lastNameAttribute: 'lastName',       // name of the last name attribute
    displayNameAttribute: 'displayName', // name of the display name attribute
    customMappings: [                    // custom attribute mappings
        new SamlAttributeMapping('department', 'department'),
        new SamlAttributeMapping('employeeNumber', 'employee_number'),
    ],
    dispatcher: $eventDispatcher,        // EventDispatcher (for the mapping event)
    existingUserLinking: ExistingUserLinking::Never,
    linkProvisionedUsers: true,          // link users created by SCIM (see below)
);
```

Passing `null` for `firstNameAttribute`, `lastNameAttribute` or `displayNameAttribute` means that the field is neither saved nor synced.

### JIT provisioning

With `autoProvision: true`, a WordPress user is created automatically when SAML authentication succeeds and the user does not exist:

1. Search by the NameID meta (`_wppack_saml_nameid`) — users already bound are resolved first
2. Search by email address with the `email` attribute (after `sanitize_email()`) — fallback for the first login (with `existingUserLinking: ExistingUserLinking::Email`, or for a user created by SCIM whose login name equals the NameID)
3. Search by login name with the NameID (after `sanitize_user()`) — fallback for the first login (only for a user created by SCIM whose login name equals the NameID)
4. If none is found, a new user is created with `wp_insert_user()`

#### NameID binding

At the first login, the SAML NameID is saved in user meta (`_wppack_saml_nameid`). Later logins resolve the user directly through the meta search, so they reach the right account even if the email address or user name changes at the IdP.

#### Linking existing users

`existingUserLinking` (`ExistingUserLinking`) of `SamlUserResolver` decides whether a login ties the NameID to an existing user found by email address (with no saved NameID).

| Value | Behavior |
|---|---|
| `ExistingUserLinking::Never` (default) | Does not link; authentication fails. Existing users link after logging in |
| `ExistingUserLinking::Email` | Links when the email address matches |

SAML has no attribute that says whether an email address is verified, so `ExistingUserLinking::VerifiedEmail` does not link. If the IdP can put any email address in the attributes, someone could log in to an administrator's account just by claiming the same email address. Use `Email` only when the IdP controls email addresses and user names and you are moving existing users to SAML.

A user created by SCIM (one with the user meta `ProvisionedUser::META_KEY`) is linked regardless of `existingUserLinking` when the NameID equals their login name (the `userName` of SCIM). Both the NameID and the `userName` are set by the administrators of the IdP, unlike an email address that users can change themselves. A matching email address alone does not link them. When the IdP that creates users through SCIM is not the SAML IdP, turn this off with `linkProvisionedUsers: false`.

In all other cases, a login name that equals the NameID is never enough to link, whatever the settings. Otherwise a user named `admin` at the IdP would become the `admin` of WordPress. A user who already has a different NameID saved is not linked either, whatever the settings.

With `Never` on a site that logs in only through SSO, users who existed before SSO was introduced (including users created by SCIM whose login name differs from the NameID) are refused at their first SSO login. They cannot log in with a password either, so they cannot link from their profile. Have them link before you switch to SSO-only, or use `Email` if the IdP controls email addresses and user names.

The search by NameID covers the whole network. On a multisite, users who belong only to other sites are found as well.

#### Linking after login

A logged-in user can link a SAML account to their WordPress account. Sending them to the IdP URL returned by `SamlEntryPoint::getLinkUrl($user, $returnTo)` stores the user ID and the hash of the cookie issued to that browser (`wppack_saml_binding`) with the ID of the AuthnRequest. The return destination must be a URL of this site; the default is `profile.php`.

When the Response to that AuthnRequest (with a matching InResponseTo) arrives, `SamlAuthenticator` checks that the cookie is from the same browser and then calls `SamlUserResolverInterface::linkUser()`. It is not possible to hand the URL to another browser and link that person's IdP account to your own user. An IdP-initiated Response (without InResponseTo) does not link. `SamlUserResolver::linkUser()` fails authentication when the NameID is linked to another user, or when the user already has a different NameID (it must be unlinked first). A link is not a login. The Passport gets an `AccountLinkBadge`, `AuthenticationManager` neither sets auth cookies nor fires `wp_login`, and no session for SLO is saved. On success it redirects to the return destination with `saml_linked=1`, and on failure with `saml_link_error=1`. To unlink, just delete the meta `SamlUserResolver::NAMEID_META_KEY`.

A link could lead to account takeover, so it always needs the browser binding. A site that is not HTTPS cannot use the cookie, so linking after login does not complete there (`Linking a SAML account needs an HTTPS site.`). Logging out removes the cookie (`BrowserBinding::forget()`; the SAML Login plugin calls it in `wp_logout`), so a link left open at the IdP cannot complete with the account of the next person to sign in with the same browser.

#### Attribute sanitization

WordPress user fields and the meta of custom mappings are sanitized with WordPress functions before they are saved:

- NameID: `sanitize_user($nameId, true)` — authentication fails if the result is empty
- Email address: `sanitize_email()`
- Name fields (first_name, last_name, display_name) and custom mappings: `sanitize_text_field()`

For an existing user, the profile (email address, names, display name) is synced from the SAML attributes. If the update fails, for example because another user has the email address, authentication fails.

All SAML attributes are also saved as JSON in the user meta `_wppack_saml_attributes` on every login.

### Assigning roles

`SamlUserResolver` does not set a WordPress role from the SAML attributes. A new user gets the "New User Default Role" of WordPress (`default_role`).

To assign roles according to attributes such as groups, use the [Role Provisioning plugin](../../plugins/role-provisioning-plugin.md), which works with the saved `_wppack_saml_attributes`, or a listener of `SamlUserAttributesMappedEvent` (set `$userdata['role']`).

### Customizing the attribute mapping

#### Custom mapping definition (SamlAttributeMapping)

A custom definition that maps a SAML attribute to WordPress user meta. For an attribute with several values, the first value is saved. `SamlAttributeMapping` defines which SAML attribute goes to which meta key:

```php
use WPPack\Component\Security\Bridge\SAML\UserResolution\SamlAttributeMapping;

// Constructor: SamlAttributeMapping(string $samlAttribute, string $metaKey)
new SamlAttributeMapping('department', 'department');
```

Inject the custom mappings into `SamlUserResolver` through DI:

```php
use WPPack\Component\Security\Bridge\SAML\UserResolution\SamlAttributeMapping;
use WPPack\Component\Security\Bridge\SAML\UserResolution\SamlUserResolver;

$builder->findDefinition(SamlUserResolver::class)
    ->setArgument('$customMappings', [
        new SamlAttributeMapping('department', 'department'),
        new SamlAttributeMapping('employeeNumber', 'employee_number'),
        new SamlAttributeMapping('title', 'job_title'),
    ]);
```

The SAML Login plugin creates `SamlUserResolver` with a factory, so this does not work there. Use a listener of `SamlUserAttributesMappedEvent`, described next.

#### Mapping event (SamlUserAttributesMappedEvent)

An event dispatched after the attributes have been mapped and before they are saved. `$userdata` (arguments of `wp_insert_user` / `wp_update_user`) and `$userMeta` (user meta) can be changed; `$attributes`, `$nameId` and `$isNewUser` are read-only.

```php
use WPPack\Component\EventDispatcher\Attribute\AsEventListener;
use WPPack\Component\Security\Bridge\SAML\Event\SamlUserAttributesMappedEvent;

final class CustomSamlAttributeListener
{
    #[AsEventListener(event: SamlUserAttributesMappedEvent::class)]
    public function onAttributesMapped(SamlUserAttributesMappedEvent $event): void
    {
        $attributes = $event->getAttributes();
        $userMeta = $event->getUserMeta();

        // Write a SAML attribute to custom meta
        $costCenter = $attributes['costCenter'][0] ?? null;
        if ($costCenter !== null) {
            $userMeta['cost_center'] = sanitize_text_field($costCenter);
            $event->setUserMeta($userMeta);
        }

        // New users only
        if ($event->isNewUser()) {
            $userMeta['onboarding_status'] = 'pending';
            $event->setUserMeta($userMeta);
        }
    }
}
```

#### Flow

The attributes are mapped in this order:

1. **Default mapping** — converts the standard attributes (email, firstName, lastName, displayName)
2. **Custom mapping** — converts to the meta defined with `SamlAttributeMapping`
3. **Event** — further customization by listeners of `SamlUserAttributesMappedEvent`
4. **Saving** — saved with `wp_insert_user()` / `wp_update_user()` + `update_user_meta()`

### Custom UserResolver

If you need your own user resolution logic, implement `SamlUserResolverInterface`:

```php
use WPPack\Component\Security\Bridge\SAML\UserResolution\SamlUserResolverInterface;
use WPPack\Component\Security\Exception\AuthenticationException;

final class EmployeeNumberUserResolver implements SamlUserResolverInterface
{
    public function resolveUser(string $nameId, array $attributes): \WP_User
    {
        // Find the user by the employee number in user meta
        $employeeNumber = $attributes['employeeNumber'][0] ?? '';
        $users = $employeeNumber !== ''
            ? get_users(['meta_key' => 'employee_number', 'meta_value' => $employeeNumber, 'number' => 1])
            : [];

        return $users[0] ?? throw new AuthenticationException('Unknown employee.');
    }

    public function linkUser(\WP_User $user, string $nameId, array $attributes): \WP_User
    {
        throw new AuthenticationException('Linking is not supported.');
    }
}
```

## Multisite support

### Basic multisite authentication

Authentication on a single site, or on one and the same site of a multisite, works without further configuration. A `SamlAuthenticator` with a `crossSiteRedirector` sets the blog ID in the `PostAuthenticationToken`.

An existing user who logs in is not added as a member of the current blog. Users are added to sites by the rules of the [Role Provisioning plugin](../../plugins/role-provisioning-plugin.md).

### SP settings (multisite)

On a multisite, use the URLs of the main site for the EntityID, ACS URL and SLO URL of the SP. The SAML Login plugin does so automatically. You register a single SP configuration with the IdP, and it handles authentication for all subsites.

```
Single site: home_url()          → https://example.com
Multisite:   get_home_url(main)  → https://main.example.com
```

In the SAML Login plugin, you can change the EntityID with `SAML_SP_ENTITY_ID`, and the ACS and SLO paths with `SAML_ACS_PATH` and `SAML_SLO_PATH` ([SAML Login plugin](../../plugins/saml-login-plugin.md)).

### Cross-site SSO (CrossSiteRedirector)

When the subsites of a multisite have different domains, set the ACS URL at the IdP to the main site only, and let `CrossSiteRedirector` redirect to the right subsite. `SamlLoginPlugin` injects a `CrossSiteRedirector` automatically when it detects a multisite.

```php
use WPPack\Component\Security\Bridge\SAML\Multisite\CrossSiteRedirector;

// With SamlLoginPlugin it is injected automatically; no manual setup needed
// For a manual setup:
$redirector = new CrossSiteRedirector(
    allowedHosts: ['main.example.com', 'sub.example.com'],
    acsPath: '/saml/acs',
);

$authenticator = new SamlAuthenticator(
    authFactory: $factory,
    userResolver: $userResolver,
    dispatcher: $eventDispatcher,
    blogContext: $blogContext,
    messageStore: $messageStore,
    acsPath: '/saml/acs',
    crossSiteRedirector: $redirector,
);
```

### Authentication flow diagram

```mermaid
sequenceDiagram
    actor B as Browser
    participant S as sub.example.com
    participant I as IdP
    participant M as main.example.com

    B->>S: Click login on /wp-login.php
    S->>I: SamlEntryPoint::start(returnTo: 'https://sub.example.com/wp-admin/')<br/>RelayState = 'https://sub.example.com/wp-admin/'
    B->>I: Authenticate
    I->>M: POST the SAMLResponse to /saml/acs
    M->>M: SamlAuthenticator<br/>CrossSiteRedirector::needsRedirect() → true
    M->>S: POST again to sub.example.com/saml/acs<br/>with an auto-submit form
    S->>S: SamlAuthenticator<br/>Normal authentication flow<br/>(the browser's cookie is checked on this site)
    S->>S: AuthenticationManager establishes the session<br/>with wp_set_auth_cookie()
    S->>B: Redirect to sub.example.com/wp-admin/
```

### SLO flow diagram (multisite)

```mermaid
sequenceDiagram
    actor B as Browser
    participant S as sub.example.com
    participant I as IdP
    participant M as main.example.com

    B->>S: Log out
    S->>S: SamlLogoutListener::onLogout()<br/>returnTo = home_url() = 'https://sub.example.com'
    S->>I: LogoutRequest (RelayState = returnTo)
    I->>M: LogoutResponse<br/>/saml/slo?SAMLResponse=...&RelayState=https://sub.example.com
    M->>M: SamlSloController::resolvePostLogoutRedirect()<br/>The host of RelayState is registered in the multisite
    M->>B: Redirect to https://sub.example.com
```

`CrossSiteRedirector` allows a host in these ways:
- Listed in `allowedHosts` (add the domains of a development environment here as well)
- Registered in `get_sites()` of the multisite

The RelayState redirect of `SamlSloController` makes these security checks:
- The scheme is `http` or `https`
- The same host is always allowed
- For a different host, `get_blog_id_from_url()` must confirm that it is a domain registered in the multisite
- If none of these apply, it falls back to `home_url()`

> [!NOTE]
> The ACS URL of the redirect target uses HTTPS. http is used only when RelayState is http and the current site is not HTTPS either.

## IdP setup guide

### Okta

```php
$idpSettings = new IdpSettings(
    entityId: 'http://www.okta.com/exk...',
    ssoUrl: 'https://your-org.okta.com/app/your-app/exk.../sso/saml',
    sloUrl: 'https://your-org.okta.com/app/your-app/exk.../slo/saml',
    x509Cert: '...',  // Okta admin console > SAML Signing Certificates
);

$spSettings = new SpSettings(
    entityId: 'https://example.com',
    acsUrl: 'https://example.com/saml/acs',
);
```

In the Okta admin console:
- **Single sign-on URL**: `https://example.com/saml/acs`
- **Audience URI (SP Entity ID)**: `https://example.com`
- **Name ID format**: EmailAddress

### Azure AD (Entra ID)

```php
$idpSettings = new IdpSettings(
    entityId: 'https://sts.windows.net/{tenant-id}/',
    ssoUrl: 'https://login.microsoftonline.com/{tenant-id}/saml2',
    sloUrl: 'https://login.microsoftonline.com/{tenant-id}/saml2',
    x509Cert: '...',  // Azure Portal > Enterprise Applications > SAML Signing Certificate
);

$spSettings = new SpSettings(
    entityId: 'https://example.com',
    acsUrl: 'https://example.com/saml/acs',
);
```

In the Azure Portal:
- **Identifier (Entity ID)**: `https://example.com`
- **Reply URL (Assertion Consumer Service URL)**: `https://example.com/saml/acs`
- **Sign on URL**: `https://example.com/saml/login`

### Google Workspace

```php
$idpSettings = new IdpSettings(
    entityId: 'https://accounts.google.com/o/saml2?idpid=...',
    ssoUrl: 'https://accounts.google.com/o/saml2/idp?idpid=...',
    sloUrl: null,  // Google Workspace does not support SLO
    x509Cert: '...',  // Google Admin > Apps > SAML apps > Certificate
);

$spSettings = new SpSettings(
    entityId: 'https://example.com',
    acsUrl: 'https://example.com/saml/acs',
);
```

In Google Admin:
- **ACS URL**: `https://example.com/saml/acs`
- **Entity ID**: `https://example.com`
- **Name ID**: Basic Information > Primary email

## Security considerations

| Threat | Countermeasure | Setting |
|------|------|------|
| Replay attacks | The Assertion ID is recorded until it expires, and a second login is refused. InResponseTo must be the ID of a request this SP issued, and is accepted only once | `SamlAuthenticator` / `SamlMessageStore` |
| Login CSRF | A Response is accepted only in the browser that started its request (cookie `wppack_saml_binding`). An IdP-initiated Response does not log in; an SP-initiated login is started instead | `SamlAuthenticator` / `BrowserBinding` |
| Signature forgery | A signature on the Response or Assertion is always required and validated with the IdP's certificate | `SamlAuthenticator` |
| Reuse of an assertion for another SP | Validates that the Destination and the Recipient of SubjectConfirmation are the ACS URL, that AudienceRestriction is the EntityID of the SP, and that the Issuer is the EntityID of the IdP | `SamlAuthenticator` |
| Forced logout | Logs out only for a LogoutRequest signed and issued by the IdP and addressed to the NameID of the current user | `SamlSloController` |
| Open redirect | RelayState is validated with a same-origin check + `wp_validate_redirect()` | `SamlAuthenticator` |
| Account takeover | NameID binding. An existing user found by email address is not linked by default, and a matching login name does not link. A link after login completes only in the browser that started it | `SamlUserResolver` (`existingUserLinking`), `SamlAuthenticator` |
| XSS / profile tampering | SAML attributes are sanitized with `sanitize_text_field()` / `sanitize_email()` | `SamlUserResolver` |
| Session fixation | On successful authentication, the existing session is cleared and a new one issued | `AuthenticationManager` |
| Information leaks | Generic error messages, with details reported through hooks | `SamlAuthenticator` |
| Cross-site attacks | Redirect targets are limited to `allowedHosts` and the domains of the multisite. An HTTPS site sends only to HTTPS | `CrossSiteRedirector` |
| Information leaks on provisioning failure | Error details of `wp_insert_user()` are kept out of the exception and reported with `SamlUserProvisionFailedEvent` | `SamlUserResolver` |
| User enumeration | Uniform error page on authentication failure | `onAuthenticationFailure()` |
| Privilege escalation | No role is set from the SAML attributes. New users get `default_role` | `SamlUserResolver` |

The signature, destination, audience, expiry and replay checks are always made, whatever the value of `wantAssertionsSigned`. `wantAssertionsSigned` only decides whether the SP metadata asks the IdP to sign Assertions.

Use HTTPS in production (ACS URL, SLO URL).

### Security event hooks

These WordPress action hooks fire for audit logs and monitoring:

| Hook | When it fires | Parameters |
|---------|-------------|-----------|
| `wppack_saml_authenticated` | When the SAMLResponse has been validated, before the user is resolved (not for an account link) | `$nameId`, `$attributes` |
| `wppack_saml_authentication_failed` | On authentication failure (not when an IdP-initiated login is restarted) | `$exception` |
| `wppack_saml_authentication_error` | When the SAML message cannot be read, or the IdP returned a failure status | `$errors`, `$lastErrorReason` |
| `wppack_saml_cross_site_redirect` | On a cross-site redirect | `$targetUrl` |

EventDispatcher events (`WPPack\Component\Security\Bridge\SAML\Event\`) are dispatched when users are created and synced:

| Event | When | Data |
|---------|-------------|-----------|
| `SamlUserProvisionedEvent` | After a user was created by JIT provisioning | `$user`, `$nameId`, `$attributes` |
| `SamlUserUpdatedEvent` | After the attributes of an existing user were synced | `$user`, `$attributes` |
| `SamlUserProvisionFailedEvent` | When creating a JIT user failed | `$nameId`, `$error` |
| `SamlUserAttributesMappedEvent` | After the attributes were mapped (before saving) | `$userdata`, `$userMeta`, `$attributes`, `$nameId`, `$isNewUser` |

```php
use WPPack\Component\EventDispatcher\Attribute\AsEventListener;
use WPPack\Component\Security\Bridge\SAML\Event\SamlUserProvisionedEvent;
use WPPack\Component\Security\Bridge\SAML\Event\SamlUserUpdatedEvent;
use WPPack\Component\Security\Bridge\SAML\Event\SamlUserProvisionFailedEvent;

final class SamlAuditListener
{
    #[AsEventListener(event: SamlUserProvisionedEvent::class)]
    public function onUserProvisioned(SamlUserProvisionedEvent $event): void
    {
        // $event->getUser(), $event->getNameId(), $event->getAttributes()
    }

    #[AsEventListener(event: SamlUserUpdatedEvent::class)]
    public function onUserUpdated(SamlUserUpdatedEvent $event): void
    {
        // $event->getUser(), $event->getAttributes()
    }

    #[AsEventListener(event: SamlUserProvisionFailedEvent::class)]
    public function onProvisionFailed(SamlUserProvisionFailedEvent $event): void
    {
        // $event->getNameId(), $event->getError()
    }
}

// WordPress hooks (logging of the whole authentication flow)
add_action('wppack_saml_authenticated', function (string $nameId, array $attributes) use ($logger): void {
    $logger->info('SAML login', ['nameId' => $nameId]);
}, 10, 2);

add_action('wppack_saml_authentication_error', function (array $errors, ?string $reason) use ($logger): void {
    $logger->error('SAML error', ['errors' => $errors, 'reason' => $reason]);
}, 10, 2);
```

## Dependencies

### Required
- **wppack/security** — Security component (`AuthenticatorInterface`, `Passport`, `Badge` and so on)
- **litesaml/lightsaml** ^4.0 — SAML 2.0 protocol handling
- **wppack/event-dispatcher** — dispatches `SamlResponseReceivedEvent`
- **wppack/http-foundation** — `Request` object
- **wppack/sanitizer** — sanitizes the attributes
- **wppack/site** — blog context, site lookup for cross-site SSO
- **wppack/transient** — records AuthnRequests and used Assertions
- **wppack/user** — finds, creates and updates users, metadata for SLO

### Recommended
- **wppack/dependency-injection** — DI container integration
