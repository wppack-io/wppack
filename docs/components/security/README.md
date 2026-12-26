# Security

English | [日本語](../../ja/components/security/README.md)

Handles logging in (authentication) and checking permissions (authorization). Typical uses are allowing an operation only to users who can edit a post, accepting an API key on the REST API, or letting users log in with Google or the IdP of a company.

- **Authorization**: capabilities, roles and conditions of your own are checked with the same method.
- **Authentication**: a login method of your own is a class, added to the login process of WordPress.
- **SSO and passkeys**: OAuth 2.0 / OpenID Connect, SAML 2.0 and passkeys are supported through additional packages.

## Where to start

| Goal | Page |
|---|---|
| Check the permissions of a user | [Add your first permission check](#add-your-first-permission-check) on this page |
| Grant or deny by a condition of your own, or check on a multisite | [Authorization](authorization.md) |
| Add a login form or an API authentication of your own | [Authentication](authentication.md) |
| Log in with Google, Microsoft Entra ID, GitHub and others | [OAuth / OpenID Connect](oauth/README.md) |
| Log in with an IdP that supports SAML, such as Okta | [SAML](saml/README.md) |
| Log in with a passkey (fingerprint, face, security key) | [Passkeys](passkey/README.md) |
| Look up the order of processing, classes, hooks and security measures | [Reference](reference.md) |

## Installation

```bash
composer require wppack/security wppack/dependency-injection
```

## Add your first permission check

### 1. Create the container

The services are assembled by the DI container. Run this code when your plugin is loaded.

```php
use WPPack\Component\DependencyInjection\ContainerBuilder;
use WPPack\Component\EventDispatcher\DependencyInjection\EventDispatcherServiceProvider;
use WPPack\Component\EventDispatcher\DependencyInjection\RegisterEventListenersPass;
use WPPack\Component\HttpFoundation\Request;
use WPPack\Component\Security\Authentication\AuthenticationManager;
use WPPack\Component\Security\DependencyInjection\RegisterAuthenticatorsPass;
use WPPack\Component\Security\DependencyInjection\RegisterVotersPass;
use WPPack\Component\Security\DependencyInjection\SecurityServiceProvider;
use WPPack\Component\Security\Security;

$builder = new ContainerBuilder();
$builder->register(Request::class)
    ->setFactory([Request::class, 'createFromGlobals']);

$builder->addServiceProvider(new EventDispatcherServiceProvider());
$builder->addServiceProvider(new SecurityServiceProvider());

$builder->addCompilerPass(new RegisterAuthenticatorsPass());
$builder->addCompilerPass(new RegisterVotersPass());
$builder->addCompilerPass(new RegisterEventListenersPass());

$container = $builder->compile();
$container->get(AuthenticationManager::class)->register();

$security = $container->get(Security::class);
```

`AuthenticationManager::register()` adds the authentication to the `authenticate` and `determine_current_user` filters of WordPress.

### 2. Check the permission

```php
add_action('admin_post_publish_report', static function () use ($security): void {
    // Throws an AccessDeniedException without the permission
    $security->denyAccessUnlessGranted('publish_posts');

    // As a boolean
    if ($security->isGranted('ROLE_ADMINISTRATOR')) {
        // Administrators only
    }

    $user = $security->getUser(); // \WP_User, or null when nobody is logged in
});
```

This also covers users logged in by WordPress itself; the login method does not have to change. In a controller of Routing, Rest or Ajax, the exception becomes a 403 response.

## Choosing a login method

| | OAuth / OpenID Connect | SAML | Passkeys |
|---|---|---|---|
| Use | Logging in with the account of an external service, or an IdP that supports OIDC | Logging in with a company IdP operated with SAML | Logging in without a password |
| External IdP | Required | Required | Not required |
| Package | `wppack/oauth-security` | `wppack/saml-security` | `wppack/passkey-security` |
| Plugin with a settings screen | [OAuth Login](../../plugins/oauth-login-plugin.md) | [SAML Login](../../plugins/saml-login-plugin.md) | [Passkey Login](../../plugins/passkey-login-plugin.md) |

To add a login method to an existing site, the plugins are recommended. Use the packages directly to build the login into a plugin of your own. If the IdP supports both OIDC and SAML and there is no special requirement, OIDC is recommended because it needs fewer settings.

## Requirements

- PHP 8.2 or later, WordPress 7.2 or later
- `wppack/event-dispatcher`, `wppack/http-foundation`, `wppack/role`, `wppack/site`, `wppack/user` (installed automatically)
- `wppack/dependency-injection` (to assemble the services with the container)
