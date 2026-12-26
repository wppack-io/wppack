# Logging in with OAuth / OpenID Connect

English | [日本語](../../../ja/components/security/oauth/README.md)

Lets users log in to WordPress with an account of Google, Microsoft Entra ID, GitHub and others. It supports 18 providers, and any IdP that complies with OpenID Connect (OIDC).

```mermaid
sequenceDiagram
    actor B as Browser
    participant W as WordPress
    participant I as IdP (Google and others)

    B->>W: Open the login link
    W->>B: Redirect to the authorization page of the IdP
    B->>I: Log in and allow
    I->>B: Redirect to the callback URL
    B->>W: Send the authorization code
    W->>I: Exchange the code for tokens
    W->>W: Validate the tokens and find the WordPress user
    W->>B: Logged in, back to the original page
```

## Where to start

| Goal | Page |
|---|---|
| Set it up on a settings screen, without code | [OAuth Login plugin](../../../plugins/oauth-login-plugin.md) |
| Build it into a plugin of your own | [Build in the login](#build-in-the-login) on this page |
| Look up how to configure your IdP | [Providers](providers.md) |
| Link existing users, or create users automatically | [Users](users.md) |
| Look up settings, multisite, hooks and security measures | [Reference](reference.md) |

## Installation

```bash
composer require wppack/oauth-security wppack/routing
```

## Build in the login

This example logs in with Google. It assumes that [the container of Security has been created](../README.md#1-create-the-container).

### 1. Register an application with the IdP

Create an OAuth 2.0 client ID in the Google Cloud Console, and add `https://example.com/oauth/google/callback` to the authorized redirect URIs. For other IdPs, see [Providers](providers.md#registering-with-an-idp).

> [!IMPORTANT]
> Use HTTPS in production. Without HTTPS, the protection against login CSRF and the linking of accounts are limited ([reference](reference.md#binding-to-the-browser)).

### 2. Configure the provider

```php
use WPPack\Component\Security\Bridge\OAuth\Configuration\OAuthConfiguration;
use WPPack\Component\Security\Bridge\OAuth\Provider\GoogleProvider;

$configuration = new OAuthConfiguration(
    clientId: GOOGLE_CLIENT_ID,         // constants defined in wp-config.php
    clientSecret: GOOGLE_CLIENT_SECRET,
    redirectUri: home_url('/oauth/google/callback'),
);

$provider = new GoogleProvider($configuration);
```

### 3. Assemble the authentication

```php
use Psr\EventDispatcher\EventDispatcherInterface;
use WPPack\Component\HttpClient\HttpClient;
use WPPack\Component\HttpFoundation\Request;
use WPPack\Component\Sanitizer\Sanitizer;
use WPPack\Component\Security\Authentication\AuthenticationManager;
use WPPack\Component\Security\AuthenticationSession;
use WPPack\Component\Security\Bridge\OAuth\OAuthAuthenticator;
use WPPack\Component\Security\Bridge\OAuth\OAuthEntryPoint;
use WPPack\Component\Security\Bridge\OAuth\State\OAuthStateStore;
use WPPack\Component\Security\Bridge\OAuth\Token\IdTokenValidator;
use WPPack\Component\Security\Bridge\OAuth\Token\JwksProvider;
use WPPack\Component\Security\Bridge\OAuth\Token\TokenExchanger;
use WPPack\Component\Security\Bridge\OAuth\UserResolution\OAuthUserResolver;
use WPPack\Component\Site\BlogContext;
use WPPack\Component\Transient\TransientManager;
use WPPack\Component\User\UserRepository;

$httpClient = new HttpClient();
$stateStore = new OAuthStateStore();
$users = new UserRepository();
$dispatcher = $container->get(EventDispatcherInterface::class);

// Starts a login
$entryPoint = new OAuthEntryPoint(
    provider: $provider,
    configuration: $configuration,
    stateStore: $stateStore,
    authSession: $container->get(AuthenticationSession::class),
    request: $container->get(Request::class),
);

// Handles the callback
$container->get(AuthenticationManager::class)->addAuthenticator(new OAuthAuthenticator(
    provider: $provider,
    configuration: $configuration,
    stateStore: $stateStore,
    tokenExchanger: new TokenExchanger($httpClient),
    userResolver: new OAuthUserResolver(
        providerName: 'google',
        userRepository: $users,
        sanitizer: new Sanitizer(),
        autoProvision: false,
        dispatcher: $dispatcher,
    ),
    dispatcher: $dispatcher,
    blogContext: new BlogContext(),
    userRepository: $users,
    callbackPath: '/oauth/google/callback',
    idTokenValidator: new IdTokenValidator(),
    jwksProvider: new JwksProvider($httpClient, new TransientManager()),
    httpClient: $httpClient,
));
```

`providerName` is the name the links are saved under. If it changes after launch, linked users are no longer found.

With these settings no user is created. A login succeeds when an email address that the IdP reports as verified matches an existing user. [Users](users.md) describes how to change this.

### 4. Register the routes

```php
use WPPack\Component\Routing\RouteRegistry;
use WPPack\Component\Security\Bridge\OAuth\OAuthAuthorizeController;
use WPPack\Component\Security\Bridge\OAuth\OAuthCallbackController;

$router = new RouteRegistry();
$router->addRoute(
    '/oauth/google/authorize',
    new OAuthAuthorizeController($entryPoint, $container->get(Request::class)),
    name: 'oauth_google_authorize',
    methods: ['GET'],
);
$router->addRoute(
    '/oauth/google/callback',
    new OAuthCallbackController($container->get(AuthenticationManager::class)),
    name: 'oauth_google_callback',
    methods: ['GET', 'POST'],
);
```

Rewrite rules have to be refreshed after routes are added. Run `$router->flush()` when the plugin is activated, or open "Settings > Permalinks" in the admin.

The callback path has to match the URL registered in step 1 and `callbackPath` in step 3. On a site in a subdirectory, such as `https://example.com/blog`, leave `/blog` out of `callbackPath`.

### 5. Show the login link

```php
add_filter('login_message', static function (string $message): string {
    $url = add_query_arg('return_to', rawurlencode(admin_url()), home_url('/oauth/google/authorize'));

    return $message . sprintf('<p><a class="button" href="%s">Log in with Google</a></p>', esc_url($url));
});
```

`return_to` is the URL to show after the login. A failed login goes back to `wp-login.php?oauth_error=1`.

## Replacing the login page with the IdP

To send visitors of `wp-login.php` straight to the IdP, call `onLoginInit()` in `login_init`.

```php
add_action('login_init', $entryPoint->onLoginInit(...));
```

WordPress shows its own page in these cases:

- With an `action` parameter (`logout`, `lostpassword` and so on)
- After a failed login (`?oauth_error`), and right after logging out (`?loggedout`)
- On the login shown when the session has expired (`?interim-login`)
- When already logged in (except with `?reauth`)

This alone does not disable password authentication elsewhere, such as XML-RPC. To disable it, remove `wp_authenticate_username_password` and `wp_authenticate_email_password` from the `authenticate` filter of WordPress (both have priority `20`).

## Logging out of the IdP as well

With a [provider](providers.md#supported-providers) that supports RP-Initiated Logout, users can log out of both WordPress and the IdP.

```php
use WPPack\Component\Security\Bridge\OAuth\OAuthLogoutHandler;

$logout = new OAuthLogoutHandler($provider, $container->get(AuthenticationSession::class));

// Logs out of WordPress and returns the logout URL of the IdP, or null without support
$url = $logout->initiateLogout(idToken: $savedIdToken, returnTo: home_url());

wp_redirect($url ?? home_url());
exit;
```

The tokens of a login are not saved. To pass `idToken`, save it in a listener of `OAuthResponseReceivedEvent` ([events](reference.md#events-and-hooks)).
