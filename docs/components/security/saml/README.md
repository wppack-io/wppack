# Logging in with SAML

English | [日本語](../../../ja/components/security/saml/README.md)

Lets users log in to WordPress with an account of an IdP (Identity Provider) such as Okta, Microsoft Entra ID or Google Workspace. WordPress acts as a SAML 2.0 SP (Service Provider).

```mermaid
sequenceDiagram
    actor B as Browser
    participant W as WordPress (SP)
    participant I as IdP (Okta and others)

    B->>W: Open the login URL
    W->>B: Redirect to the IdP (AuthnRequest)
    B->>I: Log in
    I->>B: Return a signed Response
    B->>W: POST to the ACS URL
    W->>W: Validate the Response and find the WordPress user
    W->>B: Logged in, back to the original page
```

## Where to start

| Goal | Page |
|---|---|
| Set it up on a settings screen, without code | [SAML Login plugin](../../../plugins/saml-login-plugin.md) |
| Build it into a plugin of your own | [Build in the login](#build-in-the-login) on this page |
| Look up how to configure your IdP, exchange metadata | [IdP settings](identity-providers.md) |
| Link existing users, create users automatically, save attributes | [Users](users.md) |
| Look up settings, multisite, hooks and security measures | [Reference](reference.md) |

## Installation

```bash
composer require wppack/saml-security wppack/routing
```

## Build in the login

This assumes that [the container of Security has been created](../README.md#1-create-the-container).

> [!IMPORTANT]
> Use HTTPS in production. Without HTTPS, login CSRF is not prevented and [linking after login](users.md#linking-after-login) does not work.

### 1. Configure the IdP and the SP

Register an application with the IdP and set the values it gives you. See [IdP settings](identity-providers.md) for how to register.

```php
use WPPack\Component\Security\Bridge\SAML\Configuration\IdpSettings;
use WPPack\Component\Security\Bridge\SAML\Configuration\SamlConfiguration;
use WPPack\Component\Security\Bridge\SAML\Configuration\SpSettings;

$configuration = new SamlConfiguration(
    idpSettings: new IdpSettings(
        entityId: 'https://idp.example.com/metadata',
        ssoUrl: 'https://idp.example.com/sso',
        sloUrl: null,
        x509Cert: SAML_IDP_CERTIFICATE, // a constant defined in wp-config.php
    ),
    spSettings: new SpSettings(
        entityId: home_url(),
        acsUrl: home_url('/saml/acs'),
    ),
);
```

### 2. Assemble the authentication

```php
use Psr\EventDispatcher\EventDispatcherInterface;
use WPPack\Component\HttpFoundation\Request;
use WPPack\Component\Sanitizer\Sanitizer;
use WPPack\Component\Security\Authentication\AuthenticationManager;
use WPPack\Component\Security\AuthenticationSession;
use WPPack\Component\Security\Bridge\SAML\Factory\SamlAuthFactory;
use WPPack\Component\Security\Bridge\SAML\SamlAuthenticator;
use WPPack\Component\Security\Bridge\SAML\SamlEntryPoint;
use WPPack\Component\Security\Bridge\SAML\Session\SamlMessageStore;
use WPPack\Component\Security\Bridge\SAML\UserResolution\SamlUserResolver;
use WPPack\Component\Site\BlogContext;
use WPPack\Component\User\UserRepository;

$factory = new SamlAuthFactory($configuration);
$messageStore = new SamlMessageStore();
$dispatcher = $container->get(EventDispatcherInterface::class);

// Starts a login
$entryPoint = new SamlEntryPoint(
    authFactory: $factory,
    authSession: $container->get(AuthenticationSession::class),
    request: $container->get(Request::class),
    messageStore: $messageStore,
);

// Handles the Response of the IdP
$container->get(AuthenticationManager::class)->addAuthenticator(new SamlAuthenticator(
    authFactory: $factory,
    userResolver: new SamlUserResolver(
        userRepository: new UserRepository(),
        sanitizer: new Sanitizer(),
        autoProvision: false,
        dispatcher: $dispatcher,
    ),
    dispatcher: $dispatcher,
    blogContext: new BlogContext(),
    messageStore: $messageStore,
    acsPath: '/saml/acs',
    entryPoint: $entryPoint,
));
```

With these settings no user is created, and existing users are not linked by email address. Set how a first login finds its user as described in [Users](users.md).

### 3. Register the routes

```php
use WPPack\Component\Routing\RouteRegistry;
use WPPack\Component\Security\Bridge\SAML\Configuration\SpMetadataExporter;
use WPPack\Component\Security\Bridge\SAML\SamlAcsController;
use WPPack\Component\Security\Bridge\SAML\SamlMetadataController;

$router = new RouteRegistry();
$router->addRoute(
    '/saml/acs',
    new SamlAcsController($container->get(AuthenticationManager::class)),
    name: 'saml_acs',
    methods: ['POST'],
);
$router->addRoute(
    '/saml/metadata',
    new SamlMetadataController(new SpMetadataExporter($configuration)),
    name: 'saml_metadata',
    methods: ['GET'],
);
```

Rewrite rules have to be refreshed after routes are added. Run `$router->flush()` when the plugin is activated, or open "Settings > Permalinks" in the admin.

`/saml/acs` has to match `acsUrl` in step 1 and `acsPath` in step 2. On a site in a subdirectory, such as `https://example.com/blog`, leave `/blog` out of `acsPath`.

### 4. Show the login link

Call `start()` on the page the link points to. This example uses an action of `wp-login.php`.

```php
add_action('login_form_saml_login', static function () use ($entryPoint): void {
    $entryPoint->start(admin_url()); // redirects to the IdP and exits
});

add_filter('login_message', static function (string $message): string {
    $url = add_query_arg('action', 'saml_login', wp_login_url());

    return $message . sprintf('<p><a class="button" href="%s">Log in with SSO</a></p>', esc_url($url));
});
```

A failed login goes back to `wp-login.php?saml_error=true`.

## Replacing the login page with the IdP

To send visitors of `wp-login.php` straight to the IdP, call `onLoginInit()` in `login_init`.

```php
add_action('login_init', $entryPoint->onLoginInit(...));
```

| Access | Behavior |
|---|---|
| A normal GET, `?action=lostpassword`, `?action=register` and so on | Redirects to the IdP |
| `?action=logout`, `postpass`, `confirmaction` | WordPress handles it as usual |
| `?interim-login` (the login shown when the session has expired) | Shows the page of WordPress |
| Already logged in (except with `?reauth`) | Goes to the URL in `redirect_to`, or to the admin |
| `?saml_error` | Shows an error page (403) |
| `?loggedout` | Goes to the home page |

This alone does not disable password authentication elsewhere, such as XML-RPC. To disable it, remove `wp_authenticate_username_password` and `wp_authenticate_email_password` from the `authenticate` filter of WordPress (both have priority `20`).

## Logging in from the app list of the IdP

A login that starts at the IdP does not use the Response it brings. WordPress starts the login again. The user is already logged in at the IdP, so this normally completes without any action. Without `entryPoint` in `SamlAuthenticator`, the login fails.

## Enabling single logout

With single logout (SLO), logging out of WordPress also logs out of the IdP, and logging out of the IdP also logs out of WordPress.

1. Set `sloUrl` of `IdpSettings` to the URL of the IdP, and `sloUrl` of `SpSettings` to `home_url('/saml/slo')`.
2. Pass `sessionManager: new SamlSessionManager(new UserRepository())` to `SamlAuthenticator`.
3. Register the route and the hook.

```php
use WPPack\Component\EventDispatcher\WordPressEvent;
use WPPack\Component\Security\Bridge\SAML\SamlLogoutHandler;
use WPPack\Component\Security\Bridge\SAML\SamlLogoutListener;
use WPPack\Component\Security\Bridge\SAML\SamlSloController;
use WPPack\Component\Security\Bridge\SAML\Session\SamlSessionManager;

$sessionManager = new SamlSessionManager(new UserRepository());
$logoutHandler = new SamlLogoutHandler($factory, redirectAfterLogout: home_url());

$router->addRoute(
    '/saml/slo',
    new SamlSloController(
        $logoutHandler,
        $sessionManager,
        $container->get(AuthenticationSession::class),
        $container->get(Request::class),
        new BlogContext(),
    ),
    name: 'saml_slo',
);

$logoutListener = new SamlLogoutListener($logoutHandler, $sessionManager);
add_action('wp_logout', static function (int $userId) use ($logoutListener): void {
    $logoutListener->onLogout(new WordPressEvent('wp_logout', [$userId]));
}, PHP_INT_MAX);
```
