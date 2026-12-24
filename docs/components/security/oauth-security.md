# OAuthSecurity

English | [日本語](../../ja/components/security/oauth-security.md)

OAuth 2.0 / OpenID Connect authentication bridge

## Overview

| Item | Value |
|------|-----|
| Package | `wppack/oauth-security` |
| Namespace | `WPPack\Component\Security\Bridge\OAuth\` |
| Layer | Abstraction (Bridge) |
| Main dependencies | `wppack/security`, `firebase/php-jwt` |

A Bridge package that integrates OAuth 2.0 / OpenID Connect SSO authentication with an external IdP into the WPPack Security component. It supports 18 dedicated providers and a generic OIDC provider, and combines ID token validation with `firebase/php-jwt` and its own implementation of the OAuth/OIDC flow.

## Installation

```bash
composer require wppack/oauth-security
```

## Configuration

### OAuthConfiguration

Defines the OAuth / OIDC settings:

```php
use WPPack\Component\Security\Bridge\OAuth\Configuration\OAuthConfiguration;

$configuration = new OAuthConfiguration(
    clientId: 'your-client-id',
    clientSecret: 'your-client-secret',
    redirectUri: 'https://example.com/oauth/callback',
    scopes: ['openid', 'email', 'profile'],
    pkceEnabled: true,                                // PKCE (recommended)
);
```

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

The default of `scopes` is `['openid', 'email', 'profile']` for every provider. For providers with different scopes, such as GitHub, Discord, Facebook, Amazon and Apple, set `scopes` explicitly or pass an empty array `[]`. With an empty array, the default scopes of the provider are used.

The endpoints and issuer of the dedicated providers are built in. A value set in `OAuthConfiguration` takes precedence over the built-in one.

## Providers

### ProviderInterface

The interface that absorbs the differences between IdPs:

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

For an OIDC provider, when the token response has an ID token, the claims of that ID token are used. Otherwise the UserInfo endpoint is called, and `normalizeUserInfo()` converts the response to standard claim names.

### GoogleProvider

Supports Google accounts (personal) and Google Workspace:

```php
use WPPack\Component\Security\Bridge\OAuth\Provider\GoogleProvider;

$provider = new GoogleProvider(
    configuration: $configuration,
    hostedDomain: 'example.com',  // Workspace domain restriction (null = all accounts allowed)
);
```

| Parameter | Type | Description |
|-----------|------|------|
| `hostedDomain` | `null\|string\|list<string>` | `null`: all accounts allowed, `string`: restricted to one domain, `list<string>`: several domains (the first one is used for the `hd` parameter) |

- OIDC: supported (`supportsOidc() = true`)
- RP-Initiated Logout: not supported (`getEndSessionEndpoint() = null`)
- Domain hint with the `hd` parameter, plus server-side validation of the `hd` claim of the ID token

### EntraIdProvider

Supports Microsoft Entra ID (formerly Azure AD):

```php
use WPPack\Component\Security\Bridge\OAuth\Provider\EntraIdProvider;

$provider = new EntraIdProvider(
    configuration: $configuration,
    tenantId: 'your-tenant-id',
);
```

- Supports OIDC and RP-Initiated Logout
- Builds the endpoints from the tenant ID. `tenantId` is a GUID, `common`, `organizations` or `consumers`; anything else throws an `InvalidArgumentException`
- With `common` / `organizations`, the issuer of an ID token is the tenant of the user who signed in. The issuer is `https://login.microsoftonline.com/{tenantid}/v2.0`, and `IdTokenValidator` puts the `tid` claim (GUID) of the token in `{tenantid}` before comparing. The issuer for `consumers` is Microsoft's tenant for personal accounts (`9188040d-6c67-4c5b-b112-36a304b66dad`)
- The keys in Microsoft's JWKS have no `alg`, so `IdTokenValidator` treats keys without `alg` as RS256
- Adds `prompt=select_account` by default

### GitHubProvider

Supports GitHub OAuth 2.0:

```php
$provider = new GitHubProvider(configuration: $configuration);
```

- OAuth 2.0 (no OIDC)
- Default scopes (with `scopes: []`): `read:user`, `user:email`
- Gets the user information from the `/user` API and normalizes it to OIDC standard claims
- Does not send the PKCE `code_challenge`

### AppleProvider

Supports Sign in with Apple:

```php
$provider = new AppleProvider(configuration: $configuration);
```

- Supports OIDC, with `response_mode=form_post`
- Default scopes (with `scopes: []`): `openid`, `email`, `name`
- Gets the user information from the ID token (there is no UserInfo endpoint)

### DiscordProvider

Supports Discord OAuth 2.0:

```php
$provider = new DiscordProvider(configuration: $configuration);
```

- OAuth 2.0 (no OIDC)
- Default scopes (with `scopes: []`): `identify`, `email`
- Builds the avatar URL

### FacebookProvider

Supports Facebook Login:

```php
$provider = new FacebookProvider(configuration: $configuration);
```

- OAuth 2.0 (no OIDC), Graph API v21.0
- Default scopes (with `scopes: []`): `email`, `public_profile`
- Does not send the PKCE `code_challenge`

### SlackProvider

Supports OpenID Connect of Slack:

```php
$provider = new SlackProvider(configuration: $configuration);
```

- Supports OIDC, standard claims

### LineProvider

Supports LINE Login v2.1:

```php
$provider = new LineProvider(configuration: $configuration);
```

- Supports OIDC
- Without an ID token, uses `/v2/profile` and normalizes `userId` → `sub` and `displayName` → `name`

### Domain-based providers

Okta, Auth0, OneLogin, Keycloak and Cognito build their endpoints from the `domain` parameter. You do not need to specify a Discovery URL:

```php
use WPPack\Component\Security\Bridge\OAuth\Provider\OktaProvider;

$provider = new OktaProvider(
    configuration: $configuration,
    domain: 'dev-123456.okta.com',
);
```

| Class | Example domain |
|-------|-----------|
| `OktaProvider` | `dev-123456.okta.com` |
| `Auth0Provider` | `your-tenant.auth0.com` |
| `OneLoginProvider` | `your-company.onelogin.com` |
| `KeycloakProvider` | `keycloak.example.com/realms/myrealm` |
| `CognitoProvider` | `your-domain.auth.us-east-1.amazoncognito.com` |

All of them support OIDC. To use the endpoints of the Discovery Document, fetch the URL from `getDiscoveryUrl()` with `OidcDiscovery` and pass the result to the `discoveryDocument` constructor argument or to `setDiscoveryDocument()`. The provider never fetches it automatically:

```php
$provider->setDiscoveryDocument($discovery->discover($provider->getDiscoveryUrl()));
```

The Google, Entra ID, Microsoft, Yahoo, Yahoo! JAPAN and d Account providers support this too (for Google, the URL is the constant `GoogleProvider::DISCOVERY_URL`).

### GenericOidcProvider

Supports any OIDC-compliant IdP:

```php
$provider = new GenericOidcProvider(
    configuration: $configuration,                       // with discoveryUrl set
    discovery: new OidcDiscovery($httpClient, $transientManager),
);
```

It can get its endpoints through OIDC Discovery (`.well-known/openid-configuration`). When you set the Discovery URL in `discoveryUrl` of `OAuthConfiguration` and pass an `OidcDiscovery`, the Discovery Document is fetched when an endpoint is first needed, for example when the authorization URL is created (cached for 24 hours). Creating the provider makes no request. If the fetch fails, the start of a login goes to `wp-login.php?oauth_error=1`, and a callback fails authentication. You can also set each endpoint in `OAuthConfiguration`.

### YahooProvider

Supports OpenID Connect of Yahoo (global):

```php
$provider = new YahooProvider(configuration: $configuration);
```

- Supports OIDC
- Discovery URL: `https://api.login.yahoo.com/.well-known/openid-configuration`

### YahooJapanProvider

Supports Yahoo! JAPAN YConnect v2:

```php
$provider = new YahooJapanProvider(configuration: $configuration);
```

- Supports OIDC
- Discovery URL: `https://auth.login.yahoo.co.jp/yconnect/v2/.well-known/openid-configuration`

### DAccountProvider

Supports NTT docomo d Account Connect:

```php
$provider = new DAccountProvider(configuration: $configuration);
```

- Supports OIDC
- Discovery URL: `https://conf.uw.docomo.ne.jp/.well-known/openid-configuration`
- The endpoints and the JWKS URI are built in. `jwksUri` in `OAuthConfiguration` or a Discovery Document takes precedence over the built-in JWKS URI

### AmazonProvider

Supports Login with Amazon (LWA):

```php
$provider = new AmazonProvider(configuration: $configuration);
```

- OAuth 2.0 (no OIDC)
- Default scopes (with `scopes: []`): `profile`
- Normalizes `user_id` → `sub`

### MicrosoftProvider

Supports Microsoft personal accounts (outlook.com, live.com and so on):

```php
$provider = new MicrosoftProvider(configuration: $configuration);
```

- Supports OIDC, with the tenant fixed to `consumers`
- The issuer of the ID token is Microsoft's tenant for personal accounts, `https://login.microsoftonline.com/9188040d-6c67-4c5b-b112-36a304b66dad/v2.0` (not `consumers`)
- Uses the same Microsoft identity platform as Entra ID (for organizational accounts, use `EntraIdProvider`)

### ProviderDefinition / ProviderRegistry

Each provider implements a `definition()` method that returns a `ProviderDefinition`:

```php
use WPPack\Component\Security\Bridge\OAuth\Provider\ProviderDefinition;
use WPPack\Component\Security\Bridge\OAuth\Provider\ProviderRegistry;

// Get the definitions of all providers
$definitions = ProviderRegistry::definitions();

// Definition of one provider
$def = ProviderRegistry::definition('google');
$def->type;           // 'google'
$def->label;          // 'Google'
$def->dropdownLabel;  // 'Google'
$def->oidc;           // true
$def->requiredFields; // []
$def->defaultScopes;  // ['openid', 'email', 'profile']

// Get the provider class
$class = ProviderRegistry::providerClass('google'); // GoogleProvider::class

// List of provider identifiers
$types = ProviderRegistry::types(); // ['amazon', 'apple', ...]
```

For an unknown identifier, `definition()` and `providerClass()` return `null`.

Properties of `ProviderDefinition`:

| Property | Type | Description |
|-----------|------|------|
| `type` | `string` | Provider identifier (`google`, `entra-id` and so on) |
| `label` | `string` | Display name (`Google`, `Entra ID` and so on) |
| `dropdownLabel` | `string` | Display name for dropdowns (`Google`, `Microsoft Entra ID` and so on) |
| `oidc` | `bool` | Whether OIDC is supported |
| `requiredFields` | `list<string>` | Additional required fields (`['domain']`, `['tenant_id']` and so on) |
| `optionalFields` | `list<string>` | Additional optional fields (`['hosted_domain']` for Google) |
| `defaultScopes` | `list<string>` | Default scopes (used by the OAuth Login plugin) |

## Authentication flow

### Single site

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

Runtime errors of the token endpoint, JWKS, ID token, UserInfo and cross-site redirect are treated as a failed authentication (`AuthenticationException`), not as a fatal error.

### Multisite (cross-site SSO)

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

## Components

### OAuthEntryPoint

The entry point of the OAuth authentication flow:

```php
use WPPack\Component\Security\Bridge\OAuth\OAuthEntryPoint;

$entryPoint = new OAuthEntryPoint(
    provider: $provider,
    configuration: $configuration,
    stateStore: $stateStore,         // OAuthStateStore
    authSession: $authSession,       // AuthenticationSession
    request: $request,
);

// Redirect to the IdP (does not return)
$entryPoint->start(returnTo: admin_url());

// Get only the login URL (no redirect). Call it before any output
$loginUrl = $entryPoint->getLoginUrl(returnTo: admin_url());
```

`start()` and `getLoginUrl()` store a state and may set the binding cookie in the browser, so call them before any page output. For a login link, point it at a route that starts the authorization request (`OAuthAuthorizeController`). When Discovery of the provider fails, `start()` redirects to `wp-login.php?oauth_error=1` and `getLoginUrl()` throws a `RuntimeException`.

### Controllers

Controllers to assign to your routes. All of them are called without arguments and return a `Response`.

| Controller | Role |
|---|---|
| `OAuthAuthorizeController` | Redirects to the authorization URL of the IdP. The `return_to` query sets where to return; `link=1` with `_wpnonce` starts an account link |
| `OAuthCallbackController` | Hands the callback to `AuthenticationManager` |
| `OAuthVerifyController` | Hands the verification of a cross-site token to `AuthenticationManager` |

The callback and verify paths must match `callbackPath` / `verifyPath` of `OAuthAuthenticator`. The comparison uses the path without the directory of the site (`SitePath`), so write `/oauth/callback` even for a site in a subdirectory such as `https://example.com/blog`.

#### SSO-only setup (onLoginInit)

Calling `onLoginInit()` from a `login_init` listener disables the WordPress form login and redirects requests for `wp-login.php` to the IdP. The entry point does not register any hook itself (in the OAuth Login plugin, `OAuthLoginForm` calls it only for SSO-only with exactly one provider):

```php
use WPPack\Component\EventDispatcher\Attribute\AsEventListener;

final class SsoOnlyLogin
{
    public function __construct(private readonly OAuthEntryPoint $entryPoint) {}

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

When `$_GET['action']` is present (`logout`, `lostpassword` and so on), it skips the redirect and keeps the standard WordPress flow. With `?oauth_error` it does not redirect either and shows the error of the failed login. It also does not redirect with `?loggedout` (so that the session at the IdP does not log the user straight back in) or `?interim-login` (the session-expired modal). A logged-in user is redirected only with `?reauth`.

It does not register the `login_url` filter. If an authorization request were issued every time a login link is rendered, rendering a page would store a state and set the binding cookie each time. Login links keep pointing at `wp-login.php`, which redirects to the IdP in `login_init` when visited.

The `returnTo` of `getLoginUrl()` accepts only a URL (or path) on the host of this site; anything else becomes `admin_url()`. On a multisite, this makes the login complete on the site where it started (the site that has the binding cookie).

### OAuthAuthenticator

The core class, which implements `AuthenticatorInterface` of the Security component:

```php
use WPPack\Component\Security\Bridge\OAuth\OAuthAuthenticator;

$authenticator = new OAuthAuthenticator(
    provider: $provider,
    configuration: $configuration,
    stateStore: $stateStore,
    tokenExchanger: $tokenExchanger,
    userResolver: $userResolver,
    dispatcher: $eventDispatcher,
    blogContext: $blogContext,               // BlogContextInterface
    userRepository: $userRepository,         // UserRepositoryInterface
    callbackPath: '/oauth/callback',        // callback path
    idTokenValidator: $idTokenValidator,     // for OIDC
    jwksProvider: $jwksProvider,             // for OIDC
    crossSiteRedirector: null,              // for multisite
    httpClient: $httpClient,                // to fetch UserInfo, e.g. for GitHub
    verifyPath: '/oauth/verify',            // cross-site verify path
);
```

- `supports()`: matches `callbackPath` with the `code` + `state` parameters (`error` + `state` on an error) of a GET (query) or POST (`response_mode=form_post`, Apple), or matches `verifyPath` with POST + `_wppack_oauth_token`
- `authenticate()`: validates the state → validates the browser binding → exchanges code for token → validates the ID token → resolves the user
- `onAuthenticationSuccess()`: returns a redirect to the returnTo stored with the state (`AuthenticationManager` establishes the session)
- `onAuthenticationFailure()`: redirects to `wp-login.php?oauth_error=1` (a failed link returns to where it started with `oauth_link_error=1`)

### BrowserBinding

Uses `WPPack\Component\Security\Authentication\BrowserBinding` of the Security component to tie an authorization request to the browser that started it (shared with the SAML bridge; the cookie name is `OAuthEntryPoint::BINDING_COOKIE_NAME`). The state alone only shows that this site issued the request. If an attacker had a victim open the callback URL of a login the attacker started, the victim would be logged in to the attacker's account (login CSRF).

When a login starts, a cookie with a random value (`wppack_oauth_binding`, HttpOnly, session cookie) is set, and its hash is stored with the state. The callback (or verify, for cross-site) completes the login only when the same cookie arrives. A browser that already has the cookie reuses its value, so logins started in several tabs all complete. On an HTTPS site it is `SameSite=None`, so that the cookie is also sent with Apple's form_post callback and with the POST from the main site to a subsite of a multisite. On a site that is not HTTPS, the cookie does not come with such a POST from another origin, so those logins are accepted without a browser binding (login CSRF is not prevented; use HTTPS in production). An account link always needs the binding, so it fails in this case.

### OAuthLogoutHandler

Supports OIDC RP-Initiated Logout:

```php
use WPPack\Component\Security\Bridge\OAuth\OAuthLogoutHandler;

$logoutHandler = new OAuthLogoutHandler(
    provider: $provider,
    authSession: $authSession,
    redirectAfterLogout: home_url(),
);

// Logs out locally and returns the logout URL of the IdP (null when the provider has none)
$url = $logoutHandler->initiateLogout(
    idToken: $savedIdToken,
    returnTo: home_url(),
);

if ($url !== null) {
    wp_redirect($url);
    exit;
}

// Local logout only
$logoutHandler->handleLocalLogout();

// Check whether RP-Initiated Logout is supported
if ($logoutHandler->supportsRemoteLogout()) {
    // Tell the user that they will also be logged out of the IdP
}
```

`initiateLogout()` does not redirect. Redirect to the returned URL in your own code.

### OAuthTokenBadge

A Badge that holds the OAuth token information. It is added to the Passport automatically:

```php
use WPPack\Component\Security\Bridge\OAuth\Badge\OAuthTokenBadge;

$badge = $passport->getBadge(OAuthTokenBadge::class);
$subject = $badge->getSubject();
$email = $badge->getClaim('email');
$tokenSet = $badge->getTokenSet();
```

### OAuthResponseReceivedEvent

An event dispatched after the token has been validated and before the user is resolved (not dispatched when a logged-in user links an account):

```php
use WPPack\Component\Security\Bridge\OAuth\Event\OAuthResponseReceivedEvent;

final class OAuthAuditListener
{
    public function __invoke(OAuthResponseReceivedEvent $event): void
    {
        $subject = $event->getSubject();
        $claims = $event->getClaims();
        $tokenSet = $event->getTokenSet();

        // Write an audit log, etc.
    }
}
```

## User resolution

### OAuthUserResolverInterface

The interface that resolves a WordPress user from the OAuth subject ID and claims:

```php
interface OAuthUserResolverInterface
{
    /**
     * @param array<string, mixed> $claims
     */
    public function resolveUser(string $subject, array $claims): \WP_User;

    /**
     * A link started by a logged-in user
     *
     * @param array<string, mixed> $claims
     */
    public function linkUser(\WP_User $user, string $subject, array $claims): \WP_User;
}
```

### OAuthUserResolver (default implementation)

```php
use WPPack\Component\Security\Authentication\ExistingUserLinking;
use WPPack\Component\Security\Bridge\OAuth\UserResolution\OAuthUserResolver;

$userResolver = new OAuthUserResolver(
    providerName: 'google',               // provider name (used in the meta key)
    userRepository: $userRepository,       // UserRepositoryInterface
    sanitizer: $sanitizer,                 // Sanitizer
    autoProvision: true,                   // JIT provisioning (default: false)
    emailClaim: 'email',                   // email address claim
    firstNameClaim: 'given_name',          // first name claim (OIDC standard)
    lastNameClaim: 'family_name',          // last name claim (OIDC standard)
    displayNameClaim: 'name',              // display name claim
    dispatcher: $eventDispatcher,          // for the provisioning events
    existingUserLinking: ExistingUserLinking::VerifiedEmail,
);
```

Passing `null` for `firstNameClaim`, `lastNameClaim` or `displayNameClaim` means that the field is neither saved nor synced.

On every login, the first name, last name and display name are updated to match the claims. The email address is set only when the user is created. All claims are saved as JSON in the user meta `_wppack_oauth_claims_{providerName}`, and the provider name in `_wppack_sso_provider`.

No WordPress role is set from the claims. A new user gets the "New User Default Role" of WordPress (`default_role`). To assign roles according to the claims, use the [Role Provisioning plugin](../../plugins/role-provisioning-plugin.md), which works with the saved claims.

### Subject ID binding

At the first login, the OAuth subject ID is saved in the user meta (`_wppack_oauth_sub_{providerName}`). The meta key differs per provider name, so several IdPs can be used side by side safely.

`existingUserLinking` (`ExistingUserLinking`) of `OAuthUserResolver` decides whether a login ties the subject ID to an existing user found by email address.

| Value | Behavior |
|---|---|
| `ExistingUserLinking::VerifiedEmail` (default) | Links only when the `email_verified` claim is `true` (including the string `"true"` of Cognito) |
| `ExistingUserLinking::Email` | Links when the email address matches. Use it only when the IdP verifies email addresses |
| `ExistingUserLinking::Never` | Does not link. Existing users link after logging in |

The default uses verified email addresses only, because otherwise someone who can put any email address in their IdP profile could log in as the WordPress user with that address (an administrator included). Providers that do not return `email_verified` (such as GitHub) do not link to existing users with the default. `email_verified` is about the `email` claim, so when `emailClaim` names another claim (such as `preferred_username`), the address is not treated as verified. For Discord, the `verified` flag of the email address is passed as `email_verified`. A user who already has a different subject ID saved is never linked.

### Linking after login

A logged-in user can link an OAuth account to their WordPress account. When the authorize route is opened with `?link=1&_wpnonce=…`, `OAuthAuthorizeController` checks that the user is logged in and that the nonce is valid (action `OAuthAuthorizeController::LINK_NONCE_ACTION`), and stores the user ID with the state. If either is missing, it returns 403. The default return destination is `profile.php`. When the callback returns to this site with a GET, it also checks that the user who started the link is still logged in. Logging out removes the browser binding cookie (`BrowserBinding::forget()`; the OAuth Login plugin calls it in `wp_logout`), so a link left open at the IdP cannot complete with the account of the next person to sign in with the same browser.

In the callback, `OAuthAuthenticator` calls `OAuthUserResolverInterface::linkUser()` for the user of the state. `OAuthUserResolver::linkUser()` fails authentication when the subject ID is linked to another user, or when the user already has a different subject ID (it must be unlinked first). A link is not a login. The Passport gets an `AccountLinkBadge`, and `AuthenticationManager` neither sets auth cookies nor fires `wp_login` (the login state of the browser does not change). On a multisite, a link started from another site is not saved on the main site; the subject ID and claims travel in the cross-site token. The verify route of the site where it started saves the link after checking that it came from the same browser. On success it redirects to the return destination with `oauth_linked=1`, and on failure with `oauth_link_error=1`. To unlink, just delete the meta `OAuthUserResolver::subjectMetaKey($providerName)`.

An existing user whose login name equals the subject ID is not linked either, because the subject ID says nothing about who owns that account.

The search by subject ID covers the whole network. On a multisite the callback runs on the main site, so users who belong only to other sites are found here as well.

### JIT provisioning

With `autoProvision: true`, a user who does not exist is created automatically on successful authentication:

1. Search the meta by subject ID
2. Search by email address with the `email` claim (after `sanitize_email()`). A user found this way is linked only when `existingUserLinking` allows it; otherwise authentication fails
3. If there is a user whose login name equals the subject ID (after `sanitize_user()`), authentication fails
4. If none is found, a new user is created with `wp_insert_user()`

## Multisite support

### CrossSiteRedirector

Use it when the subsites of a multisite have different domains:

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

It follows the same pattern as the `CrossSiteRedirector` of the SAML Bridge, but uses an HMAC-signed one-time token instead of the SAMLResponse:

- `redirect()`: creates a one-time token (`wp_hash()` + stored in a site transient, with the binding hash of the login) → auto-submit form
- `verify($token, $request)`: gets and deletes the token from the site transient (one-time, expires after 120 seconds) → verifies the HMAC → checks the binding cookie of the request → returns a `CrossSiteLogin` (the user ID and, for a link, the subject ID and claims), or `null` when invalid
- `verifyToken($token, $request)`: does the same verification as `verify()` and returns only the user ID
- `needsRedirect($url)`: whether the host of the URL differs from the current site

Only hosts in `allowedHosts` and the domains of sites registered in the multisite are allowed as redirect targets. Any other host fails authentication.

The main site issues the token and a subsite verifies it, so it is stored in a site transient shared by the network (`SiteTransientManager`).

> [!NOTE]
> The redirect target URL uses HTTPS. http is used only when the return URL is http and the current site is not HTTPS either. `.local` / `.localhost` domains are not allowed automatically.

## PKCE (Proof Key for Code Exchange)

PKCE (RFC 7636), which prevents interception of the OAuth 2.0 authorization code, is enabled by default:

```php
use WPPack\Component\Security\Bridge\OAuth\Pkce\PkceGenerator;

// Used by OAuthEntryPoint automatically
$pkce = PkceGenerator::generate();
// ['code_verifier' => '...', 'code_challenge' => '...', 'code_challenge_method' => 'S256']
```

You can disable it with `pkceEnabled: false` in `OAuthConfiguration`, but this is not recommended for security.

## Token management

### TokenExchanger

Exchanges an authorization code for tokens:

```php
use WPPack\Component\Security\Bridge\OAuth\Token\TokenExchanger;

$exchanger = new TokenExchanger($httpClient);
$tokenSet = $exchanger->exchange(
    tokenEndpoint: $provider->getTokenEndpoint(),
    code: $authorizationCode,
    redirectUri: $configuration->getRedirectUri(),
    clientId: $configuration->getClientId(),
    clientSecret: $configuration->getClientSecret(),
    codeVerifier: $codeVerifier,
);
```

### TokenRefresher

Gets a new access token with a refresh token:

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

The optional `scopes` argument narrows the requested scopes. When the response has no refresh token, `getRefreshToken()` is `null`. The Bridge does not store the tokens of a login; if you need them, save them in `OAuthResponseReceivedEvent`.

### IdTokenValidator

Validates the signature and claims of an ID token with `firebase/php-jwt`:

```php
use WPPack\Component\Security\Bridge\OAuth\Token\IdTokenValidator;

$validator = new IdTokenValidator();
$claims = $validator->validate(
    idToken: $tokenSet->getIdToken(),
    nonce: $storedNonce,
    clientId: $configuration->getClientId(),
    issuer: $provider->getIssuer(),
    jwks: $jwksProvider->getKeys($provider->getJwksUri()),
);
```

Validated: `iss`, `aud`, `exp`, `iat` (rejected when more than 5 minutes in the future), `nonce`, `azp` (when `aud` has several values). A `RuntimeException` is thrown on failure.

### OidcDiscovery / JwksProvider

Fetch and cache the OIDC Discovery Document and the JWKS key set:

```php
use WPPack\Component\Security\Bridge\OAuth\Token\OidcDiscovery;
use WPPack\Component\Security\Bridge\OAuth\Token\JwksProvider;

$discovery = new OidcDiscovery($httpClient, $transientManager);
$document = $discovery->discover('https://accounts.google.com/.well-known/openid-configuration');

$jwksProvider = new JwksProvider($httpClient, $transientManager);
$keys = $jwksProvider->getKeys($document->getJwksUri());
```

Cache TTL: Discovery = 24 hours, JWKS = 1 hour (using WordPress transients)

## IdP setup guide

### Google

```php
$configuration = new OAuthConfiguration(
    clientId: 'xxx.apps.googleusercontent.com',
    clientSecret: 'GOCSPX-xxx',
    redirectUri: 'https://example.com/oauth/callback',
    scopes: ['openid', 'email', 'profile'],
);

$provider = new GoogleProvider(
    configuration: $configuration,
    hostedDomain: 'example.com',  // to restrict it to a Workspace domain
);
```

In the Google Cloud Console:
- **Credentials** > create an OAuth 2.0 client ID
- **Authorized redirect URIs**: `https://example.com/oauth/callback`

### Azure AD (Entra ID)

```php
$configuration = new OAuthConfiguration(
    clientId: 'your-application-id',
    clientSecret: 'your-client-secret',
    redirectUri: 'https://example.com/oauth/callback',
    scopes: ['openid', 'email', 'profile'],
);

$provider = new EntraIdProvider(
    configuration: $configuration,
    tenantId: 'your-tenant-id',
);
```

In the Azure Portal:
- **App registrations** > New registration
- **Redirect URI**: `https://example.com/oauth/callback` (Web platform)
- **Certificates & secrets** > New client secret

### GitHub

```php
$configuration = new OAuthConfiguration(
    clientId: 'your-github-client-id',
    clientSecret: 'your-github-client-secret',
    redirectUri: 'https://example.com/oauth/callback',
    scopes: ['read:user', 'user:email'],
    pkceEnabled: false,  // GitHubProvider does not send code_challenge
);

$provider = new GitHubProvider(
    configuration: $configuration,
);
```

In GitHub Settings:
- **Developer settings** > OAuth Apps > New OAuth App
- **Authorization callback URL**: `https://example.com/oauth/callback`

> [!NOTE]
> GitHub does not support OIDC, so no ID token is issued. The user information is fetched from the `/user` API. You must pass the `httpClient` parameter to `OAuthAuthenticator`.

## Security considerations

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

## Security event hooks

WordPress action hooks:

| Hook | When it fires | Parameters |
|---------|-------------|-----------|
| `wppack_oauth_authenticated` | When the IdP's response has been validated, before the user is resolved (not for an account link) | `$subject`, `$claims` |
| `wppack_oauth_authentication_failed` | On authentication failure | `$exception` |
| `wppack_oauth_authentication_error` | When the IdP returned an error in the callback | `$errorCode`, `$errorDescription` |
| `wppack_oauth_cross_site_redirect` | On a cross-site redirect | `$targetUrl` |
| `wppack_oauth_logout` | When `OAuthLogoutHandler::initiateLogout()` runs. `$userId` is the ID of the user who logged out | `$userId`, `$remote` |

EventDispatcher events (`WPPack\Component\Security\Bridge\OAuth\Event\`):

| Event | When | Main methods |
|---------|-------------|-----------|
| `OAuthResponseReceivedEvent` | When the IdP's response has been validated, before the user is resolved (not for an account link) | `getSubject()`, `getClaims()`, `getTokenSet()` |
| `OAuthUserProvisionedEvent` | When a JIT user was created | `getUser()`, `getSubject()`, `getClaims()` |
| `OAuthUserProvisionFailedEvent` | When creating a JIT user failed | `getSubject()`, `getError()` |
| `OAuthUserUpdatedEvent` | When a name or display name was synced | `getUser()`, `getClaims()` |

With cross-site SSO, `OAuthResponseReceivedEvent` and `wppack_oauth_authenticated` are not fired on the main site that receives the callback. To audit logins on the site where they complete, use `wp_login` or `AuthenticationSuccessEvent`.

```php
// Example: logging authentication events (inject a LoggerInterface through DI or a closure)
add_action('wppack_oauth_authenticated', function (string $subject, array $claims) use ($logger): void {
    $logger->info('OAuth login', ['subject' => $subject, 'email' => $claims['email'] ?? null]);
}, 10, 2);

add_action('wppack_oauth_authentication_error', function (string $errorCode, string $desc) use ($logger): void {
    $logger->error('OAuth error', ['code' => $errorCode, 'description' => $desc]);
}, 10, 2);
```

## Dependencies

### Required
- **wppack/security** — Security component (`AuthenticatorInterface`, `Passport`, `Badge` and so on)
- **firebase/php-jwt** ^7.0 — JWT / JWK handling (no runtime dependencies)
- **wppack/event-dispatcher** — dispatches `OAuthResponseReceivedEvent`
- **wppack/http-foundation** — `Request` object
- **wppack/http-client** — HTTP communication with the IdP
- **wppack/sanitizer** — sanitizes the claims
- **wppack/site** — blog context, site lookup for cross-site SSO
- **wppack/transient** — state, cross-site tokens, Discovery / JWKS cache
- **wppack/user** — finds, creates and updates users

### Recommended
- **wppack/dependency-injection** — DI container integration
