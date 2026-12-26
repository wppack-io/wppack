# Authentication

English | [日本語](../../ja/components/security/authentication.md)

How to add a login method of your own to WordPress. To log in with an external service such as Google, see [OAuth](oauth/README.md); with a company IdP, see [SAML](saml/README.md); with a passkey, see [Passkeys](passkey/README.md).

The examples assume that [the container has been created](README.md#1-create-the-container).

## Kinds of authentication

Each authentication method is one class, called an authenticator.

| | Login | API authentication |
|---|---|---|
| Use | A cookie keeps the user logged in afterwards | The credentials are verified on every request |
| Interface | `AuthenticatorInterface` | `StatelessAuthenticatorInterface` |
| Called from | The `authenticate` filter | The `determine_current_user` filter |
| Examples | A login form of your own, SSO | API key, JWT |

## Adding a login form

This example logs in with the email address and password sent to `/my-login`.

### 1. Define the authenticator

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

| Method | Role |
|---|---|
| `supports()` | Returns whether it handles this request |
| `authenticate()` | Reads the credentials and returns what has to be verified as a Passport. Throws an `AuthenticationException` to refuse |
| `createToken()` | Returns a token for the logged-in user |
| `onAuthenticationSuccess()` | A returned `Response` is sent after `AuthenticationManager` has set the cookies |
| `onAuthenticationFailure()` | A returned `Response` is sent. With `null`, the caller receives a `WP_Error` |

`CheckCredentialsListener` verifies the password. It applies the `wp_authenticate_user` filter first, so plugins that limit login attempts, for example, stay in effect.

### 2. Register it in the container

```php
use WPPack\Component\DependencyInjection\Reference;
use WPPack\Component\Security\Authentication\Provider\UserProviderInterface;

$builder->register(CustomLoginAuthenticator::class)
    ->addArgument(new Reference(UserProviderInterface::class));
```

Register it before `compile()`. `RegisterAuthenticatorsPass` adds classes with `#[AsAuthenticator]` to `AuthenticationManager`. The order of several authenticators is set as in `#[AsAuthenticator(priority: 10)]`; higher values are tried first (default `0`).

### 3. Call it from the route

WordPress handles what is sent to `wp-login.php`. For any other URL, call `handleAuthentication()` from its route. This example uses the Routing component.

```php
use WPPack\Component\HttpFoundation\RedirectResponse;
use WPPack\Component\HttpFoundation\Response;
use WPPack\Component\Routing\RouteRegistry;
use WPPack\Component\Security\Authentication\AuthenticationManager;

$manager = $container->get(AuthenticationManager::class);

(new RouteRegistry())->addRoute('/my-login', static function () use ($manager): Response {
    $result = $manager->handleAuthentication(null, '', '');

    // The response of a success has been sent already; only a failure is left
    return $result instanceof \WP_User
        ? new Response('', 302)
        : new RedirectResponse(home_url('/login?error=1'));
}, name: 'my_login', methods: ['POST']);
```

`SitePath::of($request)` returns the path without the directory of the site. On a site at `https://example.com/blog`, a request for `/blog/my-login` is `/my-login`.

## Adding an API authentication

This example accepts the `X-Api-Key` header on the REST API. The hash of the key is expected in the user meta `api_key_hash`.

```php
use WPPack\Component\HttpFoundation\Request;
use WPPack\Component\HttpFoundation\Response;
use WPPack\Component\Security\Attribute\AsAuthenticator;
use WPPack\Component\Security\Authentication\Passport\Badge\UserBadge;
use WPPack\Component\Security\Authentication\Passport\Passport;
use WPPack\Component\Security\Authentication\Passport\SelfValidatingPassport;
use WPPack\Component\Security\Authentication\StatelessAuthenticatorInterface;
use WPPack\Component\Security\Authentication\Token\PostAuthenticationToken;
use WPPack\Component\Security\Authentication\Token\TokenInterface;
use WPPack\Component\Security\Exception\AuthenticationException;
use WPPack\Component\Security\Exception\UserNotFoundException;

#[AsAuthenticator]
final class ApiKeyAuthenticator implements StatelessAuthenticatorInterface
{
    public function supports(Request $request): bool
    {
        return $request->headers->has('X-Api-Key');
    }

    public function authenticate(Request $request): Passport
    {
        return new SelfValidatingPassport(new UserBadge(
            hash('sha256', $request->headers->get('X-Api-Key', '')),
            static fn(string $hash): \WP_User => get_users([
                'meta_key' => 'api_key_hash',
                'meta_value' => $hash,
                'number' => 1,
            ])[0] ?? throw new UserNotFoundException(),
        ));
    }

    public function createToken(Passport $passport): TokenInterface
    {
        $user = $passport->getUser();

        return new PostAuthenticationToken($user, array_values($user->roles));
    }

    public function onAuthenticationSuccess(Request $request, TokenInterface $token): ?Response
    {
        return null; // Continue without issuing a cookie
    }

    public function onAuthenticationFailure(Request $request, AuthenticationException $exception): ?Response
    {
        return null; // Try the next authenticator
    }
}
```

```php
$builder->register(ApiKeyAuthenticator::class);
```

Use `SelfValidatingPassport` when the credentials have been verified already, or when finding the user is the verification.

### Authenticating a service without a WordPress user

For a client that corresponds to no WordPress user, such as a SCIM client, return a `ServiceToken` from `createToken()`. Only the capabilities passed in `capabilities` are granted.

```php
use WPPack\Component\Security\Authentication\Token\ServiceToken;

return new ServiceToken(
    serviceIdentifier: 'scim-service',
    capabilities: ['scim_provision'],
);
```

## Built-in authenticators

| Authenticator | Description | Filter |
|---|---|---|
| `FormLoginAuthenticator` | `wp-login.php` form authentication | `authenticate` |
| `ApplicationPasswordAuthenticator` | REST API Application Password | `determine_current_user` |

They have the same result as WordPress itself, so they normally do not have to be registered. Register them in the container to receive the events of the authentication, for example.

## Adding a verification

A verification common to all authenticators is a listener of `CheckPassportEvent`. Throwing an `AuthenticationException` makes the login fail.

```php
use WPPack\Component\EventDispatcher\Attribute\AsEventListener;
use WPPack\Component\Security\Event\CheckPassportEvent;
use WPPack\Component\Security\Exception\AuthenticationException;

final class SuspendedUserListener
{
    #[AsEventListener(event: CheckPassportEvent::class)]
    public function onCheckPassport(CheckPassportEvent $event): void
    {
        $user = $event->getPassport()->getUser();

        if (get_user_meta($user->ID, 'suspended', true)) {
            throw new AuthenticationException('The user is suspended.');
        }
    }
}
```

Register the listener in the container as well. The event is dispatched only for authentication handled by an authenticator of this component. For the login of WordPress itself, or a decision after OAuth or SAML has resolved the user, use the [extension points in the reference](reference.md#events-and-hooks), such as the `wppack_security_check_login` filter.
