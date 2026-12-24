# Security Component

English | [日本語](../../ja/components/security/README.md)

**Package:** `wppack/security`
**Namespace:** `WPPack\Component\Security\`
**Category:** Identity & Security

A component that provides a pluggable authentication and authorization framework on WordPress. It offers request-based authentication with the Authenticator pattern, value objects for authentication requirements (Passport / Badge), and voter-based authorization checks. OAuth, SAML and passkey authentication are added with Bridge packages.

## Installation

```bash
composer require wppack/security
```

## Basic concepts

### Architecture overview

| Concept | Description |
|---|---|
| Authenticator | Request-based authentication (`supports()` → `authenticate()` → `createToken()`) |
| Passport + Badge | Value objects for authentication requirements (UserBadge, CredentialsBadge and so on) |
| Token | `PostAuthenticationToken` (wraps `\WP_User`), `ServiceToken` (authentication of a service without a WordPress user) |
| UserProvider | `WordPressUserProvider` (wraps `get_user_by()`) |
| Voter | `CapabilityVoter` (wraps `user_can()`), `RoleVoter` |
| EventDispatcher | `CheckPassportEvent`, `AuthenticationSuccessEvent` and so on |

### Before (plain WordPress)

```php
// Manual authentication and authorization checks
add_filter('authenticate', function ($user, $username, $password) {
    // Custom authentication logic...
    return $user;
}, 10, 3);

if (!current_user_can('edit_posts')) {
    wp_die('Unauthorized');
}
```

### After (WPPack Security)

```php
use WPPack\Component\Security\Security;

// Authorization check
$security->denyAccessUnlessGranted('edit_posts');

// Get the user
$user = $security->getUser();

// Role check
if ($security->isGranted('ROLE_ADMINISTRATOR')) {
    // Administrators only
}
```

## Authentication

### Authentication flow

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

### AuthenticatorInterface

Implement an Authenticator for each authentication method:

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

### Passport and Badge

A Passport is a value object that gathers the information needed for authentication (Badges):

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

The second argument of `UserBadge` is a closure that takes the identifier and returns a `\WP_User`. Without it, set the user with `setUser()` before `getUser()` is called. If the closure returns anything other than a `\WP_User`, a `LogicException` is thrown, so throw a `UserNotFoundException` when the user is not found. `UserBadge` throws an `InvalidArgumentException` for an empty identifier, and `CredentialsBadge` for an empty password (or one that is longer than 4096 characters or contains a NUL byte).

For external authentication (OAuth / SAML), use `SelfValidatingPassport`:

```php
use WPPack\Component\Security\Authentication\Passport\Badge\UserBadge;
use WPPack\Component\Security\Authentication\Passport\SelfValidatingPassport;

// User already verified by OAuth
$passport = new SelfValidatingPassport(
    new UserBadge($oauthUserId, fn(string $id) => $this->findUserByOAuthId($id)),
);
```

### Built-in Authenticators

| Authenticator | Description | Filter |
|---|---|---|
| `FormLoginAuthenticator` | `wp-login.php` form authentication | `authenticate` |
| `ApplicationPasswordAuthenticator` | REST API Application Password | `determine_current_user` |

`SecurityServiceProvider` registers neither of them. Register them yourself to use them (see "DI integration").

### Response control and the default WordPress flow

The return value of `onAuthenticationSuccess` / `onAuthenticationFailure` decides what happens after authentication:

| Return value | Behavior | Used by |
|--------|------|------|
| `Response` | `AuthenticationManager` sets the cookies (`wp_set_auth_cookie`) and sends the response | OAuth, SAML |
| `null` | Left to the default WordPress flow (`wp_signon()` handles cookies and redirects) | FormLogin, ApplicationPassword |

With the standard `wp-login.php` of WordPress (`FormLoginAuthenticator`), the Security component only verifies the authentication; WordPress sets the cookies and redirects. For authentication methods that bypass `wp_signon()`, such as OAuth and SAML, the Authenticator returns a `RedirectResponse` and `AuthenticationManager` sets the cookies (`wp_set_auth_cookie()`) in one place. An Authenticator does not touch cookies itself; it leaves establishing the session to `AuthenticationManager`.

A login that does not go through `wp_signon()` (an SSO callback that calls `AuthenticationManager` directly) still runs the checks and notifications of `wp_signon()` that apply to it:

- After the token is created, `AuthenticationSession::checkLogin()` runs the multisite spam check (`wp_authenticate_spam_check`). The other callbacks of the `authenticate` filter are not run: they check a password or the login form and do not apply to a user already identified by SSO (so a CAPTCHA plugin, for example, does not refuse the login). A plugin that wants to refuse a user however they log in returns a `WP_Error` from the `wppack_security_check_login` filter (it receives a `\WP_User` or a `WP_Error`). Even when the login is refused, the creation of the SSO user, the link to an existing user and the profile sync have already been done (the user is not logged in)
- `AuthenticationSession::completeLogin()` establishes the session and fires the `wp_login` action after setting the cookies (audit logs, two-factor plugins and so on)

For an SSO login, the second factor of the Two Factor plugin is requested in `wp_login`. For a passkey login, a passkey with user verification (PIN or biometrics) is two factors in itself, so the `wp_login` callback of Two Factor is removed. A passkey without user verification is refused for users who use Two Factor. For users with two-factor authentication to log in with a passkey, set `userVerification` to `required`.

Inside the `authenticate` filter (through `wp_signon()`), `wp_signon()` does all this itself, so it is not done twice.

A `RuntimeException` during authentication (creating the passport, loading the user, creating the token) is turned by `AuthenticationManager` into an `AuthenticationException` (the original exception is available from `getPrevious()`) and treated as a failed login. This keeps runtime failures, such as a user that cannot be saved or an IdP that cannot be reached, from becoming a fatal error on the login page. A `LogicException` or an `\Error` (such as a type error) is a bug and is thrown unchanged.

`FormLoginAuthenticator` loads the user by login name or email address (`UserProviderInterface`, by default `WordPressUserProvider`). If no user is found, authentication fails with a `UserNotFoundException`. An empty user name or password fails with an `InvalidCredentialsException`. `CheckCredentialsListener` applies the `wp_authenticate_user` filter before it checks the password (as `wp_authenticate_username_password()` does). When this filter or the `wppack_security_check_login` filter refuses the login with a `WP_Error` (a login attempt limit, for example), a `LoginRefusedException` is thrown and `AuthenticationManager` returns that `WP_Error` as it is. The login page shows the plugin's reason.

```php
// Leaving it to the default WordPress flow (FormLogin and so on)
public function onAuthenticationSuccess(Request $request, TokenInterface $token): ?Response
{
    return null; // WordPress sets the cookies and redirects
}

// Controlling the response yourself (OAuth / SAML and so on)
public function onAuthenticationSuccess(Request $request, TokenInterface $token): Response
{
    // Logic specific to the Authenticator, such as multisite handling
    return new RedirectResponse($redirectUrl);
    // AuthenticationManager sends the response after setting the cookies
}
```

### SSO-only setup (OAuth / SAML only)

You can also disable the default WordPress form login and authenticate with OAuth / SAML only.

**Key points:**
- Do not register `FormLoginAuthenticator`
- Call `EntryPoint::onLoginInit()` from a `login_init` listener to redirect `wp-login.php` to the IdP
- After the first authentication, WordPress itself logs the user in with the auth cookie on later requests (`getToken()` returns a token for that user)

```php
// 1. Register only OAuth/SAML with AuthenticationManager
$manager->addAuthenticator($oauthAuthenticator);  // or $samlAuthenticator
// Do not register FormLoginAuthenticator

// 2. Leave it to the EntryPoint in login_init
#[AsEventListener(event: 'login_init')]
public function onLoginInit(): void
{
    $this->entryPoint->onLoginInit();
}
```

`onLoginInit()` redirects GET requests for `wp-login.php` to the IdP. The entry point does not register any hook itself. It does not use the `login_url` filter either (which would issue an authorization request every time a login link is rendered).

Requests with an `action` parameter, such as `logout`, may not be redirected, to keep the standard WordPress flow. Which `action` values are let through depends on the Bridge.

For details on the entry points, see the documentation of each Bridge:
- OAuth: [OAuthEntryPoint](./oauth-security.md)
- SAML: [SamlEntryPoint](./saml-security.md)

### Custom Authenticator

```php
use WPPack\Component\HttpFoundation\RedirectResponse;
use WPPack\Component\HttpFoundation\Request;
use WPPack\Component\HttpFoundation\Response;
use WPPack\Component\Security\Attribute\AsAuthenticator;
use WPPack\Component\Security\Authentication\AuthenticatorInterface;
use WPPack\Component\Security\Authentication\Passport\Badge\CredentialsBadge;
use WPPack\Component\Security\Authentication\Passport\Badge\UserBadge;
use WPPack\Component\Security\Authentication\Passport\Passport;
use WPPack\Component\Security\Authentication\Provider\UserProviderInterface;
use WPPack\Component\Security\Authentication\SitePath;
use WPPack\Component\Security\Authentication\Token\PostAuthenticationToken;
use WPPack\Component\Security\Authentication\Token\TokenInterface;
use WPPack\Component\Security\Exception\AuthenticationException;
use WPPack\Component\Security\Exception\InvalidCredentialsException;

#[AsAuthenticator]
final class CustomLoginAuthenticator implements AuthenticatorInterface
{
    public function __construct(
        private readonly UserProviderInterface $userProvider,
    ) {}

    public function supports(Request $request): bool
    {
        return $request->isMethod('POST')
            && SitePath::of($request) === '/my-login';
    }

    public function authenticate(Request $request): Passport
    {
        $email = $request->post->getString('email');
        $password = $request->post->getString('password');

        if ($email === '' || $password === '') {
            throw new InvalidCredentialsException();
        }

        return new Passport(
            new UserBadge($email, $this->userProvider->loadUserByIdentifier(...)),
            new CredentialsBadge($password),
        );
    }

    public function createToken(Passport $passport): TokenInterface
    {
        $user = $passport->getUser();

        return new PostAuthenticationToken($user, array_values($user->roles));
    }

    public function onAuthenticationSuccess(Request $request, TokenInterface $token): ?Response
    {
        // With a Response, AuthenticationManager sets the cookies and sends it
        return new RedirectResponse(admin_url());
    }

    public function onAuthenticationFailure(Request $request, AuthenticationException $exception): ?Response
    {
        // With null, the caller of handleAuthentication() receives a WP_Error
        return null;
    }
}
```

`RegisterAuthenticatorsPass` adds to `AuthenticationManager` the services of the container whose class has `#[AsAuthenticator]` or that have the `security.authenticator` tag (see "DI integration"). You can set a `priority` (default `0`), as in `#[AsAuthenticator(priority: 10)]`; authenticators with a higher priority are tried first. Without a container, pass it to `AuthenticationManager::addAuthenticator()`.

Authenticators are tried inside the `authenticate` filter. To accept logins on a path other than `wp-login.php`, call `AuthenticationManager::handleAuthentication(null, '', '')` from the handler of that route. When `onAuthenticationSuccess()` returns a `Response`, as in the example above, `AuthenticationManager` sets the cookies.

`SitePath::of($request)` returns the path of the request without the directory of the site. Even for a site in a subdirectory such as `https://example.com/blog`, a request for `/blog/my-login` becomes `/my-login`.

### Stateless authentication (API)

An Authenticator that implements `StatelessAuthenticatorInterface` runs on every request through the `determine_current_user` filter:

```php
use WPPack\Component\HttpFoundation\Request;
use WPPack\Component\Security\Authentication\Passport\Badge\UserBadge;
use WPPack\Component\Security\Authentication\Passport\Passport;
use WPPack\Component\Security\Authentication\Passport\SelfValidatingPassport;
use WPPack\Component\Security\Authentication\StatelessAuthenticatorInterface;
use WPPack\Component\Security\Exception\UserNotFoundException;

final class JwtAuthenticator implements StatelessAuthenticatorInterface
{
    public function supports(Request $request): bool
    {
        return str_starts_with($request->headers->get('Authorization', ''), 'Bearer ');
    }

    public function authenticate(Request $request): Passport
    {
        $token = substr($request->headers->get('Authorization', ''), 7);
        $payload = $this->jwtDecoder->decode($token);

        return new SelfValidatingPassport(
            new UserBadge(
                $payload->sub,
                static fn(string $id): \WP_User => get_user_by('id', (int) $id) ?: throw new UserNotFoundException(),
            ),
        );
    }
    // ...
}
```

To authenticate a service that is not tied to a WordPress user (such as SCIM), return a `ServiceToken` from `createToken()`. Its `getUser()` is `null`, and `CapabilityVoter` grants only the capabilities passed in `capabilities`:

```php
use WPPack\Component\Security\Authentication\Token\ServiceToken;

return new ServiceToken(
    serviceIdentifier: 'scim-service',
    capabilities: ['scim_provision'],
);
```

### Events

Events are dispatched at each stage of authentication:

| Event | When |
|---|---|
| `CheckPassportEvent` | After the Passport is created, before the Badges are verified |
| `AuthenticationSuccessEvent` | On success (not dispatched when a logged-in user links an account) |
| `AuthenticationFailureEvent` | On failure |

```php
use WPPack\Component\Security\Event\CheckPassportEvent;

// Example: a 2FA verification listener
final class TwoFactorListener
{
    public function __invoke(CheckPassportEvent $event): void
    {
        $user = $event->getPassport()->getUser();

        if ($this->has2faEnabled($user)) {
            // Verify the second factor; throw an AuthenticationException if it fails
        }
    }
}
```

After the event, `AuthenticationManager` calls `Passport::ensureAllBadgesResolved()` and fails the authentication if any Badge is unresolved. If you add a Badge of your own (`BadgeInterface`), verify it in a `CheckPassportEvent` listener so that its `isResolved()` returns `true`.

### Browser binding (BrowserBinding)

`WPPack\Component\Security\Authentication\BrowserBinding` ties a login or account link that leaves for an external IdP and comes back to the browser that started it. The OAuth and SAML Bridges use it.

| Method | Description |
|---|---|
| `bind(Request $request): string` | Sets a cookie with a random value in the browser (reuses an existing one) and returns the hash to store with the request |
| `bindCrossSite(Request $request): ?string` | For a request that returns with a POST from another origin. `null` on a site that is not HTTPS, where the cookie does not come back |
| `matches(Request $request, ?string $hash): bool` | Whether the request comes from the browser the stored hash was created for |
| `forget(): void` | Removes the cookie. Call it on logout |

The cookie name is passed to the constructor. The cookie is an HttpOnly session cookie, with `SameSite=None; Secure` on an HTTPS site and `SameSite=Lax` elsewhere.

### Linking existing users (ExistingUserLinking)

`ExistingUserLinking` is an enum that decides whether an SSO login links the IdP account to an existing user with the same email address.

| Case | String value | Behavior |
|---|---|---|
| `Never` | `never` | Does not link |
| `VerifiedEmail` | `verified_email` | Links only when the IdP says it has verified the email address |
| `Email` | `email` | Links whenever the email address matches |

For the defaults and the details, see the [OAuth](./oauth-security.md) and [SAML](./saml-security.md) pages.

## Authorization

### Voter pattern

Authorization checks are decided by a chain of voters:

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

### Built-in voters

| Voter | Description | Attribute format |
|---|---|---|
| `CapabilityVoter` | Wraps `user_can()`. Abstains on attributes written like constants (only uppercase letters, digits and `_`) and leaves them to other voters. Grants a service token only the capabilities it has, and denies visitors who are not logged in | `'edit_posts'`, `'manage_options'` |
| `RoleVoter` | Role-based check | `'ROLE_ADMINISTRATOR'`, `'ROLE_EDITOR'` |

### AccessDecisionManager

**Unanimous** strategy (a single denial denies access):

- Any voter returns `ACCESS_DENIED` → denied immediately
- Any voter returns `ACCESS_GRANTED` → granted
- All voters return `ACCESS_ABSTAIN` → denied (configurable with `allowIfAllAbstain`; if `true`, a custom attribute that no voter decides on is granted even to visitors who are not logged in)

Write custom attributes like constants (such as `'VIEW_REPORTS'`: only uppercase letters, digits and `_`). `CapabilityVoter` abstains on attributes of that form, so a custom voter can grant them (it abstains even for multisite super admins, to whom `user_can()` allows everything). Any other attribute, including one with uppercase letters (such as `'NextGEN Manage gallery'`), is treated as a capability, decided with `user_can()`, and denied when the user does not have it. A denial takes precedence over a grant from another voter.

### Custom voter

```php
use WPPack\Component\Security\Attribute\AsVoter;
use WPPack\Component\Security\Authentication\Token\TokenInterface;
use WPPack\Component\Security\Authorization\Voter\VoterInterface;

#[AsVoter]
final class PostOwnerVoter implements VoterInterface
{
    public function vote(TokenInterface $token, string $attribute, mixed $subject = null): int
    {
        if ($attribute !== 'EDIT_OWN_POST' || !$subject instanceof \WP_Post) {
            return self::ACCESS_ABSTAIN;
        }

        $user = $token->getUser();

        if ($user === null) {
            return self::ACCESS_DENIED;
        }

        return (int) $subject->post_author === $user->ID
            ? self::ACCESS_GRANTED
            : self::ACCESS_DENIED;
    }
}
```

`RegisterVotersPass` adds to `AccessDecisionManager` the services of the container whose class has `#[AsVoter]` or that have the `security.voter` tag. You can set a `priority` (default `0`), as in `#[AsVoter(priority: 10)]`; voters with a higher priority are called first.

## Security facade

The `Security` class provides a single interface for authentication and authorization:

```php
final class Security
{
    // Permission check
    public function isGranted(string $attribute, mixed $subject = null): bool;

    // Get the current authenticated user (null when not authenticated)
    public function getUser(): ?\WP_User;

    // Throw an AccessDeniedException when permission is missing
    public function denyAccessUnlessGranted(
        string $attribute,
        mixed $subject = null,
        string $message = 'Access Denied.',
    ): void;
}
```

### Usage example

```php
use WPPack\Component\Security\Security;

class PostController
{
    public function __construct(private Security $security) {}

    public function editPost(\WP_Post $post): void
    {
        // Capability check
        $this->security->denyAccessUnlessGranted('edit_post', $post->ID);

        // Role check
        if ($this->security->isGranted('ROLE_ADMINISTRATOR')) {
            // Administrators only
        }

        // Get the current user
        $user = $this->security->getUser();
    }
}
```

The `WPPack\Component\Security\Exception\AccessDeniedException` thrown by `denyAccessUnlessGranted()` extends the `AccessDeniedException` of the Role component. In a Routing, Rest or Ajax controller, it becomes a 403 response.

`AbstractController` (Routing), `AbstractRestController` (Rest) and `AbstractAjaxController` (Ajax) use `SecurityAwareTrait`, so you can call `$this->getUser()`, `$this->getUserId()`, `$this->isGranted()` and `$this->denyAccessUnlessGranted()` directly. Without a `Security` instance, `getUserId()` returns the value of `get_current_user_id()`, and the other three throw a `LogicException`.

### `#[CurrentUser]`

`CurrentUserValueResolver` passes the current `\WP_User` (`null` when not authenticated) to parameters with `#[CurrentUser]`. Use it with the `ArgumentResolver` of the HttpFoundation component:

```php
use WPPack\Component\HttpFoundation\ArgumentResolver;
use WPPack\Component\HttpFoundation\RequestValueResolver;
use WPPack\Component\Security\ValueResolver\CurrentUserValueResolver;

$argumentResolver = new ArgumentResolver([
    new RequestValueResolver($request),
    new CurrentUserValueResolver($security),
]);
```

In Rest and Ajax handlers, `#[CurrentUser]` works without setting up a resolver.

## Named Hook attributes

→ See the [Hook component documentation](../hook/security.md).

## DI integration

```php
use WPPack\Component\DependencyInjection\Reference;
use WPPack\Component\EventDispatcher\DependencyInjection\EventDispatcherServiceProvider;
use WPPack\Component\EventDispatcher\DependencyInjection\RegisterEventListenersPass;
use WPPack\Component\Security\Authentication\Provider\UserProviderInterface;
use WPPack\Component\Security\DependencyInjection\RegisterAuthenticatorsPass;
use WPPack\Component\Security\DependencyInjection\RegisterVotersPass;
use WPPack\Component\Security\DependencyInjection\SecurityServiceProvider;

// Register the service providers
$builder->addServiceProvider(new EventDispatcherServiceProvider());
$builder->addServiceProvider(new SecurityServiceProvider());

// Register the Authenticator and the voter
$builder->register(CustomLoginAuthenticator::class)   // #[AsAuthenticator]
    ->addArgument(new Reference(UserProviderInterface::class));
$builder->register(PostOwnerVoter::class);   // #[AsVoter]

// Register the compiler passes
$builder->addCompilerPass(new RegisterAuthenticatorsPass());  // #[AsAuthenticator] / security.authenticator tag
$builder->addCompilerPass(new RegisterVotersPass());          // #[AsVoter] / security.voter tag
$builder->addCompilerPass(new RegisterEventListenersPass());  // #[AsEventListener]
```

`SecurityServiceProvider` registers `AuthenticationManager`, `AuthenticationSession`, `WordPressUserProvider`, `AccessDecisionManager`, `CapabilityVoter`, `RoleVoter`, `AuthorizationChecker`, `Security`, `IsGrantedChecker` and `CheckCredentialsListener`. Register the `Request` service separately.

After compiling the container, connect `AuthenticationManager` to the WordPress filters (`authenticate` and `determine_current_user`):

```php
use WPPack\Component\Security\Authentication\AuthenticationManager;

$container->get(AuthenticationManager::class)->register();
```

For Authenticators that verify a password (those that use `CredentialsBadge`, such as `FormLoginAuthenticator`), `CheckCredentialsListener` has to listen to `CheckPassportEvent`. `RegisterEventListenersPass` registers it. Without this listener, the `CredentialsBadge` is never resolved and authentication always fails.

## Multisite support

The Security component supports WordPress multisite.

### Blog context

An authentication token holds the ID of the blog where the authentication took place:

```php
$token = $authenticationManager->getToken();
$blogId = $token?->getBlogId(); // int (blog ID at authentication time) or null
```

When `getBlogId()` is `null`, it means the current blog (or a single site).

Even when the manager has not handled a login, `getToken()` returns a token for the user that WordPress itself logged in (with the auth cookie, an Application Password or anything else that core resolves earlier in `determine_current_user`). So `$security->getUser()` and `isGranted()` also work for users logged in with a cookie. This token has no blog ID. If no one is logged in, `getToken()` returns `null`.

The built-in Authenticators (`FormLoginAuthenticator`, `ApplicationPasswordAuthenticator`) set the blog ID of the token automatically with `BlogContextInterface::getCurrentBlogId()`. A custom Authenticator can do the same:

```php
public function createToken(Passport $passport): TokenInterface
{
    $user = $passport->getUser();

    return new PostAuthenticationToken($user, array_values($user->roles), get_current_blog_id());
}
```

### Super admin check

`RoleVoter` supports the `ROLE_SUPER_ADMIN` attribute and delegates it to `is_super_admin()` of WordPress:

```php
// Check whether the user is a super admin
if ($security->isGranted('ROLE_SUPER_ADMIN')) {
    // Network administrators only
}
```

- **Multisite**: `is_super_admin()` looks at the network's list of super admins
- **Single site**: `is_super_admin()` checks for the `delete_users` capability (true for administrators)

### CapabilityVoter on a multisite

`CapabilityVoter` delegates to `user_can()` of WordPress, so it works on a multisite as it is. `user_can()` evaluates capabilities in the context of the current blog.

### Cross-blog permission checks

To check permissions on another blog, combine it with the `BlogSwitcher` of the Site component:

```php
use WPPack\Component\Site\BlogSwitcher;

$blogSwitcher = new BlogSwitcher();

// Permission check on blog 2
$canEdit = $blogSwitcher->runInBlog(2, fn(): bool => $security->isGranted('edit_posts'));
```

### Named Hook integration

With the `GrantSuperAdminAction` / `RevokeSuperAdminAction` attributes of the Hook component you can watch for changes to super admins:

```php
use WPPack\Component\Hook\Attribute\Role\Action\GrantSuperAdminAction;
use WPPack\Component\Hook\Attribute\Role\Action\RevokeSuperAdminAction;

class SuperAdminMonitor
{
    #[GrantSuperAdminAction]
    public function onGrantSuperAdmin(int $userId): void
    {
        // When super admin is granted (audit log and so on)
    }

    #[RevokeSuperAdminAction]
    public function onRevokeSuperAdmin(int $userId): void
    {
        // When super admin is revoked
    }
}
```

## Bridge package extension points

OAuth, SAML and passkey authentication are added with Bridge packages. OAuth and SAML implement `AuthenticatorInterface`; passkeys work as REST API controllers:

| Bridge | Package | Documentation |
|--------|-------------|-------------|
| OAuth 2.0 / OpenID Connect | `wppack/oauth-security` | [oauth-security.md](./oauth-security.md) |
| SAML 2.0 SP | `wppack/saml-security` | [saml-security.md](./saml-security.md) |
| WebAuthn / passkeys | `wppack/passkey-security` | [passkey-security.md](./passkey-security.md) |

You can add your own Bridge in the same way. To add an authentication method, implement `AuthenticatorInterface` (or `StatelessAuthenticatorInterface`). To add a verification to existing authentication, register a `CheckPassportEvent` listener.

## Security measures

| Threat | Countermeasure | Where |
|------|------|---------|
| Timing attacks | `hash_equals()` inside `wp_check_password()` | `CheckCredentialsListener` |
| Brute force | Attempts can be tracked with `AuthenticationFailureEvent` | `AuthenticationManager` |
| User enumeration | Uniform error message (`getSafeMessage()`). Only when WordPress or a plugin refused the login (`LoginRefusedException`) is its `WP_Error` shown | `AuthenticationException` |
| Privilege escalation | Voter chain where DENY takes precedence | `AccessDecisionManager` |
| Unverified Badges | All Badges are verified with `ensureAllBadgesResolved()` | `AuthenticationManager` |
| Cookie tampering | Left to `wp_validate_auth_cookie()` of WordPress | WordPress core |
| Account takeover (SSO) | NameID / subject ID binding. Linking to an existing user follows the `ExistingUserLinking` setting | `OAuthUserResolver`, `SamlUserResolver` ([details](./oauth-security.md#subject-id-binding)) |

## Dependencies

### Required
- **wppack/role** — `#[IsGranted]` attribute, `IsGrantedChecker`, `AccessDeniedException`
- **wppack/http-foundation** — Request object
- **wppack/event-dispatcher** — event dispatching
- **wppack/site** — blog context
- **wppack/user** — loading users (`UserRepositoryInterface`)

### Recommended
- **wppack/hook** — Named Hook attributes (WpLoginAction, AuthenticateFilter and so on)
- **wppack/dependency-injection** — DI container integration
- **Nonce Component** — CSRF protection

> [!NOTE]
> The `#[IsGranted]` attribute and `IsGrantedChecker` are provided by the Role component (`WPPack\Component\Role\Attribute\IsGranted`, `WPPack\Component\Role\Authorization\IsGrantedChecker`). The `AuthorizationChecker` of the Security component implements the `AuthorizationCheckerInterface` of Role, so you can inject voter-based authorization into `IsGrantedChecker`.
