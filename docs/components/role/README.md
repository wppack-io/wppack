# Role

English | [日本語](../../ja/components/role/README.md)

Works with WordPress roles and capabilities. It provides two features.

- **Role definitions**: define your own roles as classes and synchronize them with the roles stored in WordPress.
- **Permission checks**: the `#[IsGranted]` attribute states the capability that a class or method requires. It works without the [Security](../security/README.md) component.

## Where to start

| Goal | Page |
|---|---|
| Add a role | [Defining your first role](#defining-your-first-role) on this page |
| Apply changed or removed roles | [Synchronizing roles](#synchronizing-roles) on this page |
| Require a capability for a controller or an admin page | [Checking permissions](#checking-permissions) on this page |
| Check `#[IsGranted]` in your own code | [Checking with IsGrantedChecker](#checking-with-isgrantedchecker) on this page |
| Read and write roles directly, look up classes and exceptions | [Reference](reference.md) |
| Use the hooks for capabilities and roles | [Role named hook attributes](../hook/role.md) |
| Decide with your own conditions (voters) | [Authorization in Security](../security/authorization.md) |

## Installation

```bash
composer require wppack/role
```

## Defining your first role

### 1. Define the role

```php
use WPPack\Component\Role\Attribute\AsRole;

#[AsRole(
    name: 'shop_manager',
    label: 'Shop Manager',
    capabilities: ['read', 'edit_posts', 'manage_products', 'view_orders'],
)]
final class ShopManagerRole {}
```

| Argument | Default | Description |
|---|---|---|
| `name` | (required) | Identifier of the role |
| `label` | (required) | Display name |
| `capabilities` | `[]` | List of capabilities of the role |

### 2. Save it to WordPress

Call `synchronize()` when the plugin is activated.

```php
use WPPack\Component\Role\RoleManager;

register_activation_hook(__FILE__, static function (): void {
    $manager = new RoleManager();
    $manager->add(ShopManagerRole::class);
    $manager->synchronize();
});
```

Passing a class without `#[AsRole]` to `add()` throws a `LogicException`.

## Synchronizing roles

`synchronize()` compares the registered definitions with the roles stored in WordPress (the `wp_user_roles` option) and applies only the differences.

| Difference | Behavior |
|---|---|
| New role | Added |
| Changed display name | Display name updated |
| Capability missing from the role | Added |
| Capability removed from the definition | Removed |
| Role removed from the definitions | Removed. From a built-in WordPress role, or a role that has other capabilities left, only the capabilities added by `RoleManager` are removed |

Only roles and capabilities that `RoleManager` added are removed. Capabilities a role already had, and roles and capabilities added by other plugins or administrators, are not changed. The added capabilities are recorded in the `wppack_managed_capabilities` option.

> [!IMPORTANT]
> Call `synchronize()` on plugin activation or from an admin action, not on every request. A definition that is not registered is treated as removed. Add all role definitions before calling it.

On a multisite, roles are stored per site. `synchronize()` works on the current site only.

### Defining a role without an attribute

Create a `RoleDefinition` and add it with `addDefinition()`.

```php
use WPPack\Component\Role\RoleDefinition;

$manager->addDefinition(new RoleDefinition(
    name: 'viewer',
    label: 'Viewer',
    capabilities: ['read'],
));
```

### Removing a role

`unregister()` removes the role, its registered definition and its synchronization record from the current site.

```php
$manager->unregister('shop_manager');
```

## Checking permissions

Add `#[IsGranted]` to a class or method. If there are several, all of the capabilities are required.

```php
use WPPack\Component\Role\Attribute\IsGranted;

#[IsGranted('edit_posts')]
final class PostController
{
    // Requires both edit_posts and publish_posts
    #[IsGranted('publish_posts')]
    public function publish(): void
    {
        // ...
    }
}
```

| Argument | Default | Description |
|---|---|---|
| `attribute` | (required) | Name of the capability (first argument of `current_user_can()`) |
| `subject` | `null` | Subject, such as a post ID (second argument of `current_user_can()`) |
| `message` | `'Access Denied.'` | Message when access is denied |
| `statusCode` | `403` | Status code when access is denied |

The [Admin, Setting, Ajax, Routing, Rest and DashboardWidget components](reference.md#how-each-component-checks) check the attribute automatically. For other classes, use the `IsGrantedChecker` below.

## Checking with IsGrantedChecker

```php
use WPPack\Component\Role\Authorization\IsGrantedChecker;

// Get the attributes of the class and the method
$grants = IsGrantedChecker::resolve($reflectionClass, $reflectionMethod);

$checker = new IsGrantedChecker();

// Throws an AccessDeniedException if access is denied
$checker->check($grants);

// Get a boolean instead
$allowed = $checker->isAllGranted($grants);
```

Capabilities are checked with `current_user_can()`. To check with the voters of [Security](../security/authorization.md), pass an `AuthorizationCheckerInterface`.

```php
$checker = new IsGrantedChecker($authorizationChecker);
```

To get only the capability name of the first `#[IsGranted]` on a class, use `extractCapability()`. Without an attribute, it returns `'manage_options'`.

```php
$capability = IsGrantedChecker::extractCapability($reflectionClass);
```
