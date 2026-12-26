# SAML reference

English | [日本語](../../../ja/components/security/saml/reference.md)

The settings, the order of processing, the classes and the hooks. For the setup, see [Logging in with SAML](README.md).

## Settings

### IdpSettings

| Parameter | Type | Description |
|-----------|------|------|
| `entityId` | `string` | Entity ID of the IdP |
| `ssoUrl` | `string` | SSO endpoint URL |
| `sloUrl` | `?string` | SLO endpoint URL |
| `x509Cert` | `string` | X.509 certificate of the IdP, as PEM or as its Base64 body alone. The line breaks of the PEM may be a literal `\n` or lost. Of a certificate chain, the first one is used |

### SpSettings

| Parameter | Type | Default | Description |
|-----------|------|-----------|------|
| `entityId` | `string` | — | Entity ID of the SP |
| `acsUrl` | `string` | — | Assertion Consumer Service URL |
| `sloUrl` | `?string` | `null` | Single Logout URL |
| `nameIdFormat` | `string` | `urn:oasis:names:tc:SAML:1.1:nameid-format:unspecified` | NameID format written to the SP metadata |

### SamlConfiguration

| Parameter | Type | Default | Description |
|---|---|---|---|
| `idpSettings` | `IdpSettings` | — | Settings of the IdP |
| `spSettings` | `SpSettings` | — | Settings of the SP |
| `wantAssertionsSigned` | `bool` | `true` | Whether the SP metadata asks the IdP to sign the Assertion |

A signature of the Response or the Assertion is required whatever the value of `wantAssertionsSigned`.

## Authentication flow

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

A Response of a login started at the IdP (without `InResponseTo`) is validated and discarded, and `SamlEntryPoint` starts the login again, because it cannot be verified which browser started it.

## Binding to the browser

The start of a login sets a cookie (`wppack_saml_binding`), and the Response completes the login only when the same cookie arrives. This prevents an attacker from having someone submit a Response of the attacker's account, which would log them in to that account (login CSRF).

The cookie is `SameSite=None; Secure`, so it needs HTTPS. Without HTTPS, a login is accepted without the binding, and the linking of an account fails.

## Multisite

Only the entity ID and the ACS URL of the main site are registered with the IdP. When the sites have different domains, `CrossSiteRedirector` forwards the Response to the site where the login started.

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

- The Response is forwarded only to hosts in `allowedHosts` and to the domains of sites registered in the network.
- The target is HTTPS. http is used only when the return URL is http and the current site is not HTTPS either.
- A user who logs in is not added to the members of the site. Use the [Role Provisioning plugin](../../../plugins/role-provisioning-plugin.md) for that.

## Single logout

The flow of a logout in WordPress (on a multisite):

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

- A LogoutRequest of the IdP logs a user out only when its signature is valid and its NameID is the one of the current user.
- `/saml/slo` accepts messages of the HTTP-Redirect binding (GET).
- The destination after the logout is limited to URLs of the same host or of sites registered in the network. Otherwise it is `home_url()`.

| Method | Description |
|---------|------|
| `initiateLogout()` | Sends a LogoutRequest to the IdP and exits. Returns without doing anything when the IdP has no SLO URL |
| `receiveLogoutRequest()` | Validates and returns a LogoutRequest from the IdP. Checks that the Issuer is the EntityID of the IdP, that it is signed and the signature validates with the IdP's certificate, and that `NotOnOrAfter` has not passed; otherwise throws an `AuthenticationException` |
| `logoutResponseUrl()` | The URL that sends the LogoutResponse to a LogoutRequest (with `InResponseTo`, Status Success) to the SLO URL of the IdP. `null` when the IdP has no SLO URL |
| `isLogoutRequest($request)` | Whether the query has `SAMLRequest` |
| `isLogoutResponse($request)` | Whether the query has `SAMLResponse` |

## Classes

| Class | Role |
|---|---|
| `SamlEntryPoint` | Starts a login |
| `SamlAuthenticator` | Validates the Response and logs the user in |
| `SamlAcsController` | Route of the ACS URL |
| `SamlMetadataController` | Route of the SP metadata |
| `SamlSloController` | Route of SLO |
| `SamlLogoutHandler` | Sends and receives the messages of SLO |
| `SamlLogoutListener` | Starts SLO on a logout in WordPress |
| `SamlUserResolver` | Finds the WordPress user ([users](users.md)) |
| `SamlMessageStore` | Stores the AuthnRequests sent (10 minutes) and the Assertions used |
| `SamlSessionManager` | Stores the NameID and SessionIndex for SLO |
| `SamlAttributesBadge` | Badge of the Passport with the NameID and attributes |

### SamlEntryPoint

| Method | Behavior |
|---|---|
| `start($returnTo)` | Redirects to the IdP and exits |
| `getLoginUrl($returnTo)` | Returns the URL at the IdP |
| `getLinkUrl($user, $returnTo)` | Returns the URL that links an account. Verify a nonce before calling it |
| `onLoginInit()` | Redirects a GET of `wp-login.php` to the IdP |

They may set a cookie, so call them before any output.

### SamlAttributesBadge

```php
use WPPack\Component\Security\Bridge\SAML\Badge\SamlAttributesBadge;

// Get it from the Passport
$badge = $passport->getBadge(SamlAttributesBadge::class);

$nameId = $badge->getNameId();
$email = $badge->getAttribute('email');
$groups = $badge->getAttributeValues('groups');
$sessionIndex = $badge->getSessionIndex();
```

## Events and hooks

| Event | When | Data |
|---------|-------------|-----------|
| `SamlResponseReceivedEvent` | After the Response was validated, before the user is found (not for a link) | `$nameId`, `$attributes`, `$sessionIndex` |
| `SamlUserProvisionedEvent` | After a user was created by JIT provisioning | `$user`, `$nameId`, `$attributes` |
| `SamlUserUpdatedEvent` | After the attributes of an existing user were synced | `$user`, `$attributes` |
| `SamlUserProvisionFailedEvent` | When creating a JIT user failed | `$nameId`, `$error` |
| `SamlUserAttributesMappedEvent` | After the attributes were mapped (before saving) | `$userdata`, `$userMeta`, `$attributes`, `$nameId`, `$isNewUser` |

| Hook | When it fires | Parameters |
|---------|-------------|-----------|
| `wppack_saml_authenticated` | When the SAMLResponse has been validated, before the user is resolved (not for an account link) | `$nameId`, `$attributes` |
| `wppack_saml_authentication_failed` | On authentication failure (not when an IdP-initiated login is restarted) | `$exception` |
| `wppack_saml_authentication_error` | When the SAML message cannot be read, or the IdP returned a failure status | `$errors`, `$lastErrorReason` |
| `wppack_saml_cross_site_redirect` | On a cross-site redirect | `$targetUrl` |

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

## Security measures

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
