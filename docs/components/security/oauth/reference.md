# OAuth reference

English | [日本語](../../../ja/components/security/oauth/reference.md)

The settings, the order of processing, the classes and the hooks. For the setup, see [Logging in with OAuth / OpenID Connect](README.md).

## OAuthConfiguration

| Parameter | Type | Default | Description |
|-----------|------|-----------|------|
| `clientId` | `string` | — | OAuth client ID |
| `clientSecret` | `string` | — | OAuth client secret |
| `redirectUri` | `string` | — | Callback URL |
| `scopes` | `list<string>` | `['openid', 'email', 'profile']` | Requested scopes |
| `authorizationEndpoint` | `?string` | `null` | Authorization endpoint (for Generic) |
| `tokenEndpoint` | `?string` | `null` | Token endpoint |
| `userinfoEndpoint` | `?string` | `null` | UserInfo endpoint |
| `jwksUri` | `?string` | `null` | JWKS URI |
| `issuer` | `?string` | `null` | Issuer |
| `discoveryUrl` | `?string` | `null` | OIDC Discovery URL |
| `endSessionEndpoint` | `?string` | `null` | Logout endpoint |
| `pkceEnabled` | `bool` | `true` | Whether PKCE is enabled |

The endpoints and `issuer` can be omitted for providers with built-in values. Values set here take precedence.

## Authentication flow

```mermaid
sequenceDiagram
    actor B as Browser
    participant E as OAuthEntryPoint
    participant I as IdP
    participant O as OAuthAuthenticator
    participant A as AuthenticationManager

    B->>E: Click the login button<br/>start()
    E->>E: Create state, nonce and PKCE code_verifier,<br/>store them in a site transient
    E->>B: Set the binding cookie, store its hash with the state,<br/>redirect to the authorization endpoint
    B->>I: Authenticate at the IdP
    I->>B: Redirect to the callback URL with<br/>?code=xxx&state=yyy (POST for form_post)
    B->>O: supports() → true (GET / POST + code + state)
    Note over O: authenticate()
    O->>O: Validate the state (read from the site transient, one-time)
    O->>O: Check that the binding cookie matches the hash<br/>of the state (against login CSRF)
    O->>I: Exchange code → token (TokenExchanger)
    O->>O: Validate the ID token (IdTokenValidator + JwksProvider)
    O->>O: Dispatch OAuthResponseReceivedEvent,<br/>return a SelfValidatingPassport
    O->>O: createToken()<br/>Resolve the user with OAuthUserResolver
    O->>A: onAuthenticationSuccess()<br/>RedirectResponse to the returnTo stored with the state
    A->>A: Clear the existing session with wp_clear_auth_cookie()
    A->>A: Establish the session with wp_set_auth_cookie(), fire wp_login
    A->>B: Send the redirect
```

A failed connection to the token endpoint, JWKS or UserInfo, or a failed validation of the ID token, is a failed login, not a fatal error.

## Multisite

On a network whose sites have different domains, only the callback URL of the main site is registered with the IdP. `CrossSiteRedirector` hands the result over to the site where the login started.

```php
use WPPack\Component\Security\Bridge\OAuth\Multisite\CrossSiteRedirector;
use WPPack\Component\Site\BlogContext;
use WPPack\Component\Site\SiteRepository;
use WPPack\Component\Transient\SiteTransientManager;

$redirector = new CrossSiteRedirector(
    blogContext: new BlogContext(),
    siteRepository: new SiteRepository(),
    transientManager: new SiteTransientManager(),
    allowedHosts: ['main.example.com', 'sub.example.com'],
    verifyPath: '/oauth/verify',
);

$authenticator = new OAuthAuthenticator(
    // ...
    crossSiteRedirector: $redirector,
);
```

Set `redirectUri` to the URL of the main site, and assign `OAuthVerifyController` to the route of `verifyPath`. The result is handed over only to hosts in `allowedHosts` and to the domains of sites registered in the network.

```mermaid
sequenceDiagram
    actor B as Browser
    participant S as sub.example.com
    participant I as IdP
    participant M as main.example.com

    B->>S: Click login
    S->>S: OAuthEntryPoint::start(returnTo: 'https://sub.example.com/wp-admin/')<br/>Store returnTo and the hash of the binding cookie with the state<br/>(site transient shared by the network)
    S->>B: Redirect to the IdP<br/>(callback URL = main.example.com/oauth/callback)
    B->>I: Authenticate
    I->>M: Callback
    Note over M: OAuthAuthenticator::authenticate()
    M->>M: Run the normal authentication flow
    M->>M: CrossSiteRedirector::needsRedirect(returnTo) → true
    M->>M: Create a one-time token<br/>(HMAC signature + site transient, with the binding hash)
    M->>S: POST to sub.example.com/oauth/verify<br/>with an auto-submit form
    Note over S: OAuthAuthenticator
    S->>S: supports() → true (POST + _wppack_oauth_token)
    S->>S: Verify the token + check the binding cookie<br/>of sub.example.com → get the user
    S->>S: AuthenticationManager establishes the session<br/>with wp_set_auth_cookie()
    S->>B: Redirect to returnTo
```

- The token that hands the result over is signed with HMAC and can be used once, within 120 seconds.
- The target is HTTPS. http is used only when the return URL is http and the current site is not HTTPS either.
- Users are searched on the whole network.

## Binding to the browser

The start of a login sets a cookie (`wppack_oauth_binding`), and the callback completes the login only when the same cookie arrives. This prevents an attacker from having someone open the URL of a login the attacker started, which would log them in to the account of the attacker (login CSRF).

On a site without HTTPS, the cookie does not come with a login that returns as a POST from another origin (Apple, the handover on a multisite). Such a login is accepted without the binding, and the linking of an account fails.

## Classes

| Class | Role |
|---|---|
| `OAuthEntryPoint` | Starts a login |
| `OAuthAuthenticator` | Validates the callback and logs the user in |
| `OAuthAuthorizeController` | Route that starts a login or a link |
| `OAuthCallbackController` | Route of the callback |
| `OAuthVerifyController` | Route that takes over a login on a multisite |
| `OAuthLogoutHandler` | Logout at the IdP |
| `OAuthUserResolver` | Finds the WordPress user ([users](users.md)) |
| `OAuthStateStore` | Stores the logins that have been started |
| `OAuthTokenBadge` | Badge of the Passport with the subject ID, claims and tokens |

### OAuthEntryPoint

| Method | Behavior |
|---|---|
| `start($returnTo)` | Redirects to the IdP and exits. If Discovery fails, goes to `wp-login.php?oauth_error=1` |
| `getLoginUrl($returnTo)` | Returns the URL at the IdP. If Discovery fails, throws a `RuntimeException` |
| `getLinkUrl($user, $returnTo)` | Returns the URL that links an account. Verify a nonce before calling it |
| `onLoginInit()` | Redirects a GET of `wp-login.php` to the IdP |

They may set a cookie, so call them before any output. A `$returnTo` that is not a URL of the current site is replaced by the URL of the admin.

### Classes for tokens

They are normally used by `OAuthAuthenticator`. You can also use them directly, to call an API for example.

| Class | Role |
|---|---|
| `TokenExchanger` | Exchanges the authorization code for tokens |
| `TokenRefresher` | Gets new tokens with a refresh token. `scopes` narrows the requested scopes |
| `IdTokenValidator` | Validates the signature of the ID token, and `iss`, `aud`, `exp`, `iat`, `nonce` and `azp`. Throws a `RuntimeException` on failure |
| `OidcDiscovery` | Fetches the Discovery Document (cached for 24 hours) |
| `JwksProvider` | Fetches the public keys for the signature (cached for 1 hour) |
| `PkceGenerator` | Generates `code_verifier` and `code_challenge` of PKCE |

```php
use WPPack\Component\Security\Bridge\OAuth\Token\TokenRefresher;

$refresher = new TokenRefresher($httpClient);
$newTokenSet = $refresher->refresh(
    tokenEndpoint: $provider->getTokenEndpoint(),
    refreshToken: $savedRefreshToken,
    clientId: $configuration->getClientId(),
    clientSecret: $configuration->getClientSecret(),
);
```

### A provider of your own

For an IdP that has no class and that `GenericOidcProvider` does not cover, implement `ProviderInterface`.

```php
interface ProviderInterface
{
    public static function definition(): ProviderDefinition;
    public function getAuthorizationUrl(string $state, string $nonce, ?string $codeChallenge = null, string $codeChallengeMethod = 'S256'): string;
    public function getTokenEndpoint(): string;
    public function getUserInfoEndpoint(): ?string;
    public function getJwksUri(): ?string;
    public function getIssuer(): ?string;
    public function getEndSessionEndpoint(): ?string;

    /**
     * @param array<string, mixed> $data
     * @return array<string, mixed>
     */
    public function normalizeUserInfo(array $data): array;
    public function supportsOidc(): bool;

    /** @param array<string, mixed> $claims */
    public function validateClaims(array $claims): void;
}
```

With OIDC and an ID token in the token response, its claims are used. Otherwise the UserInfo endpoint is called, and `normalizeUserInfo()` converts the response to the standard claim names.

## Events and hooks

| Event | When | Main methods |
|---------|-------------|-----------|
| `OAuthResponseReceivedEvent` | When the IdP's response has been validated, before the user is resolved (not for an account link) | `getSubject()`, `getClaims()`, `getTokenSet()` |
| `OAuthUserProvisionedEvent` | When a JIT user was created | `getUser()`, `getSubject()`, `getClaims()` |
| `OAuthUserProvisionFailedEvent` | When creating a JIT user failed | `getSubject()`, `getError()` |
| `OAuthUserUpdatedEvent` | When a name or display name was synced | `getUser()`, `getClaims()` |

| Hook | When it fires | Parameters |
|---------|-------------|-----------|
| `wppack_oauth_authenticated` | When the IdP's response has been validated, before the user is resolved (not for an account link) | `$subject`, `$claims` |
| `wppack_oauth_authentication_failed` | On authentication failure | `$exception` |
| `wppack_oauth_authentication_error` | When the IdP returned an error in the callback | `$errorCode`, `$errorDescription` |
| `wppack_oauth_cross_site_redirect` | On a cross-site redirect | `$targetUrl` |
| `wppack_oauth_logout` | When `OAuthLogoutHandler::initiateLogout()` runs. `$userId` is the ID of the user who logged out | `$userId`, `$remote` |

For a login that is handed over to another site of a multisite, `OAuthResponseReceivedEvent` and `wppack_oauth_authenticated` are issued on neither site. To record logins, use `wp_login` or `AuthenticationSuccessEvent`.

```php
// Example: logging authentication events (inject a LoggerInterface through DI or a closure)
add_action('wppack_oauth_authenticated', function (string $subject, array $claims) use ($logger): void {
    $logger->info('OAuth login', ['subject' => $subject, 'email' => $claims['email'] ?? null]);
}, 10, 2);

add_action('wppack_oauth_authentication_error', function (string $errorCode, string $desc) use ($logger): void {
    $logger->error('OAuth error', ['code' => $errorCode, 'description' => $desc]);
}, 10, 2);
```

## Security measures

| Threat | Countermeasure | Where |
|------|------|----------|
| Authorization code interception | PKCE (S256) | `PkceGenerator` |
| CSRF | state parameter (one-time, site transient) | `OAuthStateStore` |
| Login CSRF | The state is tied to the binding cookie of the browser | `BrowserBinding` |
| Token forgery | Signature validation of the ID token (JWKS) | `IdTokenValidator` |
| Replay attacks | nonce validation + one-time use of the state | `OAuthAuthenticator` |
| Open redirect | Same-origin check + `wp_validate_redirect()` | `OAuthAuthenticator` |
| Account takeover | Subject ID binding. By default, existing users are linked only by a verified email address | `OAuthUserResolver` |
| XSS / profile tampering | Claims are sanitized (`sanitize_text_field()` / `sanitize_email()`) | `OAuthUserResolver` |
| Session fixation | On successful authentication, the existing session is cleared and a new one issued | `AuthenticationManager` |
| Information leaks (error messages) | Generic error messages in all components | `JwksProvider`, `OidcDiscovery`, `IdTokenValidator`, `TokenExchanger`, `TokenRefresher` |
| MITM / downgrade attacks | HTTPS enforced for all endpoints | `TokenExchanger`, `TokenRefresher`, `OidcDiscovery`, `JwksProvider`, `DiscoveryDocument` |
| User resolution errors from malformed email addresses | Email format validated with `filter_var()` | `OAuthUserResolver` |
| Cross-site attacks | Host allowlist + HMAC-signed token + an HTTPS site sends only to HTTPS | `CrossSiteRedirector` |
| Workspace domain spoofing | Server-side validation of the `hd` claim | `GoogleProvider` |
| Information leaks on provisioning failure | Error details of `wp_insert_user()` are kept out of the exception and reported with `OAuthUserProvisionFailedEvent` | `OAuthUserResolver` |
| User enumeration | Uniform error page on authentication failure | `onAuthenticationFailure()` |
