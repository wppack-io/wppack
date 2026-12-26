# Security reference

English | [日本語](../../ja/components/security/reference.md)

The order of processing, the classes and the hooks. For how to use them, see [Authentication](authentication.md) and [Authorization](authorization.md).

## Authentication flow

```mermaid
%%{init: {"flowchart": {"wrappingWidth": 700}}}%%
flowchart TB
    req(["Request arrives"]) --> filter["authenticate filter (priority 10)"]
    filter --> handle["AuthenticationManager::handleAuthentication()"]
    handle -->|"try each Authenticator in order"| supports{"authenticator->supports($request)?"}
    supports -->|"yes"| auth["authenticator->authenticate($request)<br/>→ Passport"]
    auth --> check["dispatch(CheckPassportEvent)<br/>Verify the Badges (check the password and so on)"]
    check --> ensure["passport->ensureAllBadgesResolved()"]
    ensure --> token["authenticator->createToken($passport)<br/>→ TokenInterface"]
    token --> success["dispatch(AuthenticationSuccessEvent)"]
    success --> on{"authenticator->onAuthenticationSuccess($request, $token)<br/>→ ?Response"}
    on -->|"Response"| send["AuthenticationManager sets the cookies<br/>and sends the response"]
    on -->|"null"| def["Left to the default WordPress flow"]
    def --> ret["return WP_User<br/>(handed to WordPress)"]
```

```php
use WPPack\Component\HttpFoundation\Request;
use WPPack\Component\HttpFoundation\Response;
use WPPack\Component\Security\Authentication\Passport\Passport;
use WPPack\Component\Security\Authentication\Token\TokenInterface;
use WPPack\Component\Security\Exception\AuthenticationException;

interface AuthenticatorInterface
{
    public function supports(Request $request): bool;
    public function authenticate(Request $request): Passport;
    public function createToken(Passport $passport): TokenInterface;
    public function onAuthenticationSuccess(Request $request, TokenInterface $token): ?Response;
    public function onAuthenticationFailure(Request $request, AuthenticationException $exception): ?Response;
}
```

### After the authentication

The return value of `onAuthenticationSuccess()` and `onAuthenticationFailure()` decides what happens.

| Return value | Behavior | Used by |
|--------|------|------|
| `Response` | `AuthenticationManager` sets the cookies (`wp_set_auth_cookie`) and sends the response | OAuth, SAML |
| `null` | Left to the default WordPress flow (`wp_signon()` handles cookies and redirects) | FormLogin, ApplicationPassword |

An authenticator does not touch cookies. Establishing the session is left to `AuthenticationManager`.

For a login that does not go through `wp_signon()`, such as an SSO callback, `AuthenticationManager` does the following.

1. `AuthenticationSession::checkLogin()` runs the spam check of a multisite (`wp_authenticate_spam_check`) and the `wppack_security_check_login` filter.
2. `AuthenticationSession::completeLogin()` sets the cookies and runs the `wp_login` action.

Other callbacks of the `authenticate` filter are not run: they verify a password or the login form, which does not apply to a user identified by SSO. If step 1 refuses the user, the login fails, but a user that was created, linked or synchronized before is not rolled back.

### Failures

| Exception | Handling |
|---|---|
| `AuthenticationException` | A failed login. Only a generic message is shown |
| `UserNotFoundException`, `InvalidCredentialsException` | The same. The user was not found, or the user name or password is empty |
| `LoginRefusedException` | WordPress or a plugin refused the login. Its `WP_Error` is shown as it is |
| `RuntimeException` | Turned into an `AuthenticationException`. The original is available from `getPrevious()` |
| `LogicException`, `\Error` | A programming error, thrown unchanged |

## Passport and badges

A Passport represents the result of an authentication as a set of badges. The authentication fails unless every badge is resolved.

| Badge | Content | Resolved by |
|---|---|---|
| `UserBadge` | The identifier of the user, and a closure that returns the `\WP_User` | Loading the user |
| `CredentialsBadge` | The password | `CheckCredentialsListener` |
| `RememberMeBadge` | Remember the login | Not needed |
| `AccountLinkBadge` | Marks the linking of an account, which is not a login | Not needed |

```php
use WPPack\Component\Security\Authentication\Passport\Passport;
use WPPack\Component\Security\Authentication\Passport\Badge\UserBadge;
use WPPack\Component\Security\Authentication\Passport\Badge\CredentialsBadge;
use WPPack\Component\Security\Authentication\Passport\Badge\RememberMeBadge;

// $userProvider is a UserProviderInterface (by default WordPressUserProvider)
// Example: form login authentication
$passport = new Passport(
    new UserBadge($username, $userProvider->loadUserByIdentifier(...)),
    new CredentialsBadge($password),
    [new RememberMeBadge(true)],
);
```

- The closure of `UserBadge` throws a `UserNotFoundException` when the user is not found. If it returns anything but a `\WP_User`, a `LogicException` is thrown.
- Without the closure, set the user with `setUser()` before `getUser()`.
- An empty identifier, an empty password, or a password that is longer than 4096 characters or contains a NUL byte throws an `InvalidArgumentException`.
- Verify a badge of your own (`BadgeInterface`) in a listener of `CheckPassportEvent`, so that its `isResolved()` returns `true`.

## Tokens

| Token | For |
|---|---|
| `PostAuthenticationToken` | A WordPress user |
| `ServiceToken` | A service that corresponds to no WordPress user. `getUser()` is `null` |
| `NullToken` | Checking the permissions of a visitor who is not logged in |

`AuthenticationManager::getToken()` also returns a token for a user that WordPress authenticated itself, with the auth cookie or an application password. It is `null` when nobody is logged in.

`getBlogId()` returns the ID of the site that authenticated the user; `null` means the current site. In an authenticator of your own, pass `get_current_blog_id()` as the third argument of `PostAuthenticationToken`.

## How authorization is decided

`AccessDecisionManager` calls the voters from the highest priority down.

1. If any voter returns `ACCESS_DENIED`, access is denied.
2. If any voter returns `ACCESS_GRANTED`, access is granted.
3. If all voters return `ACCESS_ABSTAIN`, access is denied.

`allowIfAllAbstain: true` changes the result of step 3 to granted. An attribute that no voter decides on is then granted even to visitors who are not logged in.

| Voter | Description | Attribute format |
|---|---|---|
| `CapabilityVoter` | Wraps `user_can()`. Abstains on attributes written like constants (only uppercase letters, digits and `_`) and leaves them to other voters. Grants a service token only the capabilities it has, and denies visitors who are not logged in | `'edit_posts'`, `'manage_options'` |
| `RoleVoter` | Role-based check | `'ROLE_ADMINISTRATOR'`, `'ROLE_EDITOR'` |

```php
use WPPack\Component\Security\Authentication\Token\TokenInterface;

interface VoterInterface
{
    public const ACCESS_GRANTED = 1;
    public const ACCESS_DENIED = -1;
    public const ACCESS_ABSTAIN = 0;

    public function vote(TokenInterface $token, string $attribute, mixed $subject = null): int;
}
```

## Events and hooks

| Event | When |
|---|---|
| `CheckPassportEvent` | After the Passport is created, before the Badges are verified |
| `AuthenticationSuccessEvent` | On success (not dispatched when a logged-in user links an account) |
| `AuthenticationFailureEvent` | On failure |

| Filter | Use |
|---|---|
| `wppack_security_check_login` | Refuse a user however they log in. Receives a `\WP_User` or a `WP_Error`; return a `WP_Error` to refuse. Runs for logins that do not go through `wp_signon()` (OAuth, SAML, passkeys and so on) |

The hooks of WordPress around the login can be registered with the [attributes of the Hook component](../hook/security.md). `GrantSuperAdminAction` and `RevokeSuperAdminAction` detect when super admin is granted or revoked.

## Registered services

`SecurityServiceProvider` registers these services. `Request` is not one of them; register it separately.

| Group | Services |
|---|---|
| Authentication | `AuthenticationManager`, `AuthenticationSession`, `WordPressUserProvider`, `CheckCredentialsListener` |
| Authorization | `AuthorizationChecker`, `AccessDecisionManager`, `CapabilityVoter`, `RoleVoter`, `IsGrantedChecker` |
| Common | `Security` |

| Compiler pass | Adds |
|---|---|
| `RegisterAuthenticatorsPass` | Classes with `#[AsAuthenticator]`, services with the `security.authenticator` tag |
| `RegisterVotersPass` | Classes with `#[AsVoter]`, services with the `security.voter` tag |
| `RegisterEventListenersPass` | Methods with `#[AsEventListener]`. Without it the password is not verified, and any authentication that uses `CredentialsBadge` fails |

Without the container, add authenticators with `AuthenticationManager::addAuthenticator()`.

## Classes for external IdPs

Shared by the OAuth and SAML packages. They can also be used for an integration of your own.

### BrowserBinding

Checks that a login or a link coming back from the IdP belongs to the browser that started it. This prevents a login started by one person from being completed in the browser of another (login CSRF).

| Method | Description |
|---|---|
| `bind(Request $request): string` | Sets a cookie with a random value in the browser (reuses an existing one) and returns the hash to store with the request |
| `bindCrossSite(Request $request): ?string` | For a request that returns with a POST from another origin. `null` on a site that is not HTTPS, where the cookie does not come back |
| `matches(Request $request, ?string $hash): bool` | Whether the request comes from the browser the stored hash was created for |
| `forget(): void` | Removes the cookie. Call it on logout |

The name of the cookie is passed to the constructor. It is an HttpOnly session cookie, with `SameSite=None; Secure` on HTTPS sites and `SameSite=Lax` elsewhere.

### ExistingUserLinking

Decides whether an SSO login links the IdP account to an existing user with the same email address.

| Case | String value | Behavior |
|---|---|---|
| `Never` | `never` | Does not link |
| `VerifiedEmail` | `verified_email` | Links only when the IdP says it has verified the email address |
| `Email` | `email` | Links whenever the email address matches |

For the defaults and what to consider, see [OAuth users](oauth/users.md#linking-to-existing-users) and [SAML users](saml/users.md#linking-to-existing-users).

## Security measures

| Threat | Countermeasure | Where |
|------|------|---------|
| Timing attacks | `hash_equals()` inside `wp_check_password()` | `CheckCredentialsListener` |
| Brute force | Attempts can be tracked with `AuthenticationFailureEvent` | `AuthenticationManager` |
| User enumeration | Uniform error message (`getSafeMessage()`). Only when WordPress or a plugin refused the login (`LoginRefusedException`) is its `WP_Error` shown | `AuthenticationException` |
| Privilege escalation | Voter chain where DENY takes precedence | `AccessDecisionManager` |
| Unverified Badges | All Badges are verified with `ensureAllBadgesResolved()` | `AuthenticationManager` |
| Cookie tampering | Left to `wp_validate_auth_cookie()` of WordPress | WordPress core |
| Account takeover (SSO) | NameID / subject ID binding. Linking to an existing user follows the `ExistingUserLinking` setting | `OAuthUserResolver`, `SamlUserResolver` ([details](oauth/users.md#linking-to-existing-users)) |
