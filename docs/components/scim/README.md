# Scim

English | [日本語](../../ja/components/scim/README.md)

Lets an IdP such as Microsoft Entra ID, Okta or OneLogin create, update and deactivate WordPress users and groups automatically. It provides a SCIM 2.0 (RFC 7643, RFC 7644) API as part of the WordPress REST API.

```mermaid
flowchart LR
    idp["IdP"] -->|"SCIM 2.0<br/>Bearer token"| api["/wp-json/scim/v2/"]
    api -->|"Users"| user["WordPress users"]
    api -->|"Groups"| role["WordPress roles"]
```

To configure it with a settings page and environment variables, use the [SCIM plugin](../../plugins/scim-plugin.md). The setup on this page is for building it into your own plugin.

## Where to start

| Goal | Page |
|---|---|
| Add the SCIM endpoints | [Setting up your first endpoints](#setting-up-your-first-endpoints) on this page |
| Allow deletion of users, change the role of created users | [Changing the behavior](#changing-the-behavior) on this page |
| Look up the user and group API, and what deactivation does | [Users and groups](resources.md) |
| Look up where attributes are saved, save your own attributes | [Attributes](attributes.md) |
| Narrow down a list with conditions | [Filters](filters.md) |
| Update some attributes or members | [PATCH](patch.md) |
| Run code on creation or deactivation | [Events](events.md) |
| Look up the authentication flow, services and security measures | [Reference](reference.md) |

## Installation

```bash
composer require wppack/scim
```

## Setting up your first endpoints

### 1. Create the container

The DI container puts the services together. `$token` is the Bearer token that you set at the IdP.

```php
use WPPack\Component\DependencyInjection\ContainerBuilder;
use WPPack\Component\EventDispatcher\DependencyInjection\EventDispatcherServiceProvider;
use WPPack\Component\EventDispatcher\DependencyInjection\RegisterEventListenersPass;
use WPPack\Component\HttpFoundation\Request;
use WPPack\Component\Rest\DependencyInjection\RegisterRestControllersPass;
use WPPack\Component\Rest\DependencyInjection\RestServiceProvider;
use WPPack\Component\Rest\RestRegistry;
use WPPack\Component\Scim\Authentication\ScimBearerAuthenticator;
use WPPack\Component\Scim\DependencyInjection\ScimServiceProvider;
use WPPack\Component\Security\Authentication\AuthenticationManager;
use WPPack\Component\Security\DependencyInjection\RegisterAuthenticatorsPass;
use WPPack\Component\Security\DependencyInjection\RegisterVotersPass;
use WPPack\Component\Security\DependencyInjection\SecurityServiceProvider;

$builder = new ContainerBuilder();
$builder->register(Request::class)
    ->setFactory([Request::class, 'createFromGlobals']);

$builder->addServiceProvider(new EventDispatcherServiceProvider());
$builder->addServiceProvider(new SecurityServiceProvider());
$builder->addServiceProvider(new RestServiceProvider());
$builder->addServiceProvider(new ScimServiceProvider());

$builder->register(ScimBearerAuthenticator::class)
    ->addArgument($token)
    ->addTag('security.authenticator');

$builder->addCompilerPass(new RegisterAuthenticatorsPass());
$builder->addCompilerPass(new RegisterVotersPass());
$builder->addCompilerPass(new RegisterEventListenersPass());
$builder->addCompilerPass(new RegisterRestControllersPass());
```

Add `RestServiceProvider` after `SecurityServiceProvider`.

### 2. Register with WordPress

```php
$container = $builder->compile();

// Register the Bearer token authentication
$container->get(AuthenticationManager::class)->register();

// Register the endpoints
$container->get(RestRegistry::class);
```

At the IdP, set `https://example.com/wp-json/scim/v2` as the SCIM base URL.

## Changing the behavior

The arguments of the controllers change the behavior.

```php
use WPPack\Component\Scim\Controller\UserController;

$builder->findDefinition(UserController::class)
    ->setArgument('$baseUrl', rtrim(rest_url(), '/'))
    ->setArgument('$defaultRole', 'author')
    ->setArgument('$allowUserDeletion', true);
```

| Argument | Default | Controllers | Description |
|---|---|---|---|
| `maxResults` | `100` | `UserController`, `GroupController` | Maximum number of results in a list |
| `baseUrl` | `''` | All | REST API URL used in `meta.location` and other values of the response (`rest_url()` without the trailing slash) |
| `defaultRole` | `'subscriber'` | `UserController` | Role of created users, and of users reactivated without a role |
| `allowUserDeletion` | `false` | `UserController` | If `true`, DELETE deletes the user. If `false`, the user is deactivated |
| `autoProvision` | `true` | `UserController` | If `false`, creating users is refused with 403 |
| `allowGroupManagement` | `true` | `GroupController` | If `false`, creating, replacing, updating and deleting groups is refused with 403 |

### Changing the authenticated path

On a site that changes the REST API prefix with the `rest_url_prefix` filter, set `pathPrefix` of `ScimBearerAuthenticator`.

```php
use WPPack\Component\Scim\Authentication\ScimBearerAuthenticator;

$authenticator = new ScimBearerAuthenticator(
    bearerToken: $token,
    pathPrefix: '/wp-json/scim/v2', // default
);
```

`pathPrefix` is compared with the path without the directory of the site, so the default also works for a site in a subdirectory such as `https://example.com/blog`. An empty token throws an `InvalidArgumentException`.

## Using it on a multisite

Pass the services of the [Site](../site/README.md) component to the repositories. Without them, role operations and user deactivation affect only the current site.

```php
use WPPack\Component\DependencyInjection\Reference;
use WPPack\Component\Scim\Repository\ScimGroupRepository;
use WPPack\Component\Scim\Repository\ScimUserRepository;
use WPPack\Component\Site\BlogSwitcher;
use WPPack\Component\Site\SiteRepository;

$builder->register(BlogSwitcher::class);
$builder->register(SiteRepository::class);

foreach ([ScimUserRepository::class, ScimGroupRepository::class] as $repository) {
    $builder->findDefinition($repository)
        ->setArgument('$blogSwitcher', new Reference(BlogSwitcher::class))
        ->setArgument('$siteRepository', new Reference(SiteRepository::class));
}
```

For the behavior on a multisite, see [Users and groups](resources.md#behavior-on-a-multisite).
