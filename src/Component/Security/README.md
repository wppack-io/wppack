# WPPack Security

[![codecov](https://img.shields.io/codecov/c/github/wppack-io/wppack?component=security)](https://codecov.io/github/wppack-io/wppack)

Authentication and authorization framework for WordPress. Supports request-based authentication via the Authenticator pattern, Passport / Badge value objects, and Voter-based authorization checks.

## Installation

```bash
composer require wppack/security
```

## Usage

### Authentication

Authenticate requests using the Authenticator pattern:

```php
use WPPack\Component\HttpFoundation\Request;
use WPPack\Component\Security\Authentication\AuthenticatorInterface;
use WPPack\Component\Security\Authentication\Passport\Badge\CredentialsBadge;
use WPPack\Component\Security\Authentication\Passport\Badge\UserBadge;
use WPPack\Component\Security\Authentication\Passport\Passport;
use WPPack\Component\Security\Authentication\Provider\UserProviderInterface;

final class MyAuthenticator implements AuthenticatorInterface
{
    public function __construct(
        private readonly UserProviderInterface $userProvider,
    ) {}

    public function supports(Request $request): bool
    {
        return $request->isMethod('POST')
            && $request->getPathInfo() === '/my-login';
    }

    public function authenticate(Request $request): Passport
    {
        return new Passport(
            new UserBadge(
                $request->post->getString('email'),
                $this->userProvider->loadUserByIdentifier(...),
            ),
            new CredentialsBadge($request->post->getString('password')),
        );
    }
    // createToken(), onAuthenticationSuccess(), onAuthenticationFailure()
}
```

### Authorization

Check permissions using the Voter pattern:

```php
use WPPack\Component\Security\Security;

$security->denyAccessUnlessGranted('edit_posts');

if ($security->isGranted('ROLE_ADMINISTRATOR')) {
    // Administrators only
}
```

### Named Hook Attributes

Provided by `wppack/hook`:

```php
use WPPack\Component\Hook\Attribute\Security\Action\WpLoginAction;
use WPPack\Component\Hook\Attribute\Security\Filter\AuthenticateFilter;

class SecuritySubscriber
{
    #[AuthenticateFilter(priority: 5)]
    public function onAuthenticate($user, string $username, string $password)
    {
        // Custom authentication logic
        return $user;
    }

    #[WpLoginAction]
    public function onLogin(string $userLogin, \WP_User $user): void
    {
        // Post-login processing
    }
}
```

### Multisite

Supports Super Admin checks and blog context:

```php
// Super Admin check
if ($security->isGranted('ROLE_SUPER_ADMIN')) {
    // Network administrators only
}

// Get the blog ID at the time of authentication from the token
$blogId = $authenticationManager->getToken()?->getBlogId();
```

### #[CurrentUser] Value Resolver

`CurrentUserValueResolver` resolves `#[CurrentUser]` attributed parameters to the current `\WP_User`. Used with `ArgumentResolver` from the HttpFoundation component.

```php
use WPPack\Component\HttpFoundation\ArgumentResolver;
use WPPack\Component\HttpFoundation\RequestValueResolver;
use WPPack\Component\Security\ValueResolver\CurrentUserValueResolver;

$argumentResolver = new ArgumentResolver([
    new RequestValueResolver($request),
    new CurrentUserValueResolver($security),
]);
```

Routing controllers use this `ArgumentResolver` when you pass it to `RouteRegistry`. The Ajax and Rest components support `#[CurrentUser]` in handler methods without it:

```php
use WPPack\Component\Security\Attribute\CurrentUser;

#[RestRoute('/me', methods: HttpMethod::GET)]
public function me(#[CurrentUser] \WP_User $user): JsonResponse
{
    return new JsonResponse(['name' => $user->display_name]);
}
```

## Documentation

For details, see [docs/components/security/](../../../docs/components/security/).

## Resources

- [Issues](https://github.com/wppack-io/wppack/issues)
- [Pull Requests](https://github.com/wppack-io/wppack/pulls)

Development takes place in the main repository [wppack-io/wppack](https://github.com/wppack-io/wppack).

## License

MIT
