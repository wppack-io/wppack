# Role Component

English | [日本語](../../ja/components/role/README.md)

**Package:** `wppack/role`
**Namespace:** `WPPack\Component\Role\`
**Category:** Identity & Security

A component that wraps the WordPress role and capability functions (`add_role()` / `add_cap()` / `current_user_can()`) with attributes. It provides type-safe role definitions and permission checks.

This component also provides the `#[IsGranted]` attribute and `IsGrantedChecker`, so that lightweight components such as Admin / Setting / DashboardWidget / Ajax / Routing / Rest can check authorization without depending on the Security component.

## Installation

```bash
composer require wppack/role
```

## Basic concepts

### Before (plain WordPress)

```php
// Plain WordPress - procedural role management
add_action('init', function () {
    add_role('shop_manager', 'Shop Manager', [
        'read' => true,
        'edit_posts' => true,
        'manage_products' => true,
    ]);
});

if (current_user_can('manage_products')) {
    // Allow product management
}
```

### After (WPPack)

```php
use WPPack\Component\Role\Attribute\AsRole;
use WPPack\Component\Role\Attribute\IsGranted;
use WPPack\Component\Role\RoleManager;

// Role definition
#[AsRole(
    name: 'shop_manager',
    label: 'Shop Manager',
    capabilities: ['read', 'edit_posts', 'manage_products'],
)]
final class ShopManagerRole {}

// Role synchronization
$manager = new RoleManager();
$manager->add(ShopManagerRole::class);
$manager->synchronize();

// Permission check in a controller or service
#[IsGranted('manage_products')]
final class ProductController
{
    // Requires the manage_products capability
}
```

## Defining roles

### `#[AsRole]` attribute

```php
use WPPack\Component\Role\Attribute\AsRole;

#[AsRole(
    name: 'shop_manager',
    label: 'Shop Manager',
    capabilities: ['read', 'edit_posts', 'manage_products', 'view_orders'],
)]
final class ShopManagerRole {}
```

Parameters:
- `name` — WordPress role identifier (first argument of `add_role()`)
- `label` — display name
- `capabilities` — array of capabilities granted to this role (default: `[]`)

### `RoleDefinition` value object

To create a role definition in code:

```php
use WPPack\Component\Role\RoleDefinition;

$definition = new RoleDefinition(
    name: 'shop_manager',
    label: 'Shop Manager',
    capabilities: ['read', 'edit_posts', 'manage_products'],
);
```

## RoleManager

`RoleManager` manages role definitions and synchronizes them with the WordPress role system.

```php
use WPPack\Component\Role\RoleManager;

$manager = new RoleManager();

// Add a role from an #[AsRole] class
$manager->add(ShopManagerRole::class);

// Add from a RoleDefinition
$manager->addDefinition(new RoleDefinition('viewer', 'Viewer', ['read']));

// Get the registered role definitions
$definitions = $manager->all(); // array<string, RoleDefinition>

// Synchronize with the WordPress database (applies the differences)
$manager->synchronize();

// Remove a role
$manager->unregister('shop_manager');
```

### What `synchronize()` does

`synchronize()` compares the PHP definitions with the roles stored in WordPress (the `wp_user_roles` option) and applies only the differences:

- New role → added with `add_role()`
- Existing role with a different display name → display name updated
- Existing role that lacks a capability → added with `add_cap()`
- Capability removed from the definition → removed with `remove_cap()`
- Role removed from the definitions → removed with `remove_role()` (the built-in WordPress roles `administrator` / `editor` / `author` / `contributor` / `subscriber` are never removed)

The definitions of the last synchronization are stored in the `wppack_managed_roles` option. Only roles and capabilities that `RoleManager` managed at the last synchronization are removed. Roles and capabilities added by other plugins or by administrators are left alone.

> [!IMPORTANT]
> `synchronize()` is meant to be called on plugin activation or from an admin action, not on every request. A definition that is not registered is treated as removed, so add all role definitions before calling it.

On a multisite, roles are stored per site. `synchronize()` works on the current site only.

`unregister()` removes the role, its registered definition and its managed state from the current site. Passing a class without `#[AsRole]` to `add()` throws a `LogicException`.

## RoleProvider

`RoleProvider` reads and writes the roles of the current site (a wrapper around `wp_roles()` / `add_role()` / `remove_role()`). `RoleManager` uses it internally.

```php
use WPPack\Component\Role\RoleProvider;

$provider = new RoleProvider();

$role = $provider->find('editor');      // ['name' => 'Editor', 'capabilities' => ['edit_posts' => true, ...]] or null
$roles = $provider->all();              // role name => array of the same shape
$names = $provider->getNames();         // role name => translated display name

$provider->add('viewer', 'Viewer', ['read' => true]);
$provider->updateLabel('viewer', 'Site Viewer');
$provider->addCapability('viewer', 'edit_posts');
$provider->removeCapability('viewer', 'edit_posts');
$provider->remove('viewer');
```

## Permission checks (IsGranted)

### `#[IsGranted]` attribute

Put it on a class or method to check permissions declaratively. Several attributes combine with AND (all must pass). The attribute is read and checked by the components in the table below, or by an `IsGrantedChecker` that you call yourself.

```php
use WPPack\Component\Role\Attribute\IsGranted;

#[IsGranted('edit_posts')]
final class PostController
{
    #[IsGranted('publish_posts')]
    public function publish(): void
    {
        // Requires edit_posts AND publish_posts
    }
}
```

Parameters:
- `attribute` — capability string (passed to `current_user_can()`)
- `subject` — the subject, such as a post ID (optional, second argument of `current_user_can()`)
- `message` — message when access is denied (default: `'Access Denied.'`)
- `statusCode` — status code when access is denied (default: `403`)

### `IsGrantedChecker`

A service that resolves and checks `#[IsGranted]` attributes.

```php
use WPPack\Component\Role\Authorization\IsGrantedChecker;

// Resolve the attributes
$grants = IsGrantedChecker::resolve($reflectionClass, $reflectionMethod);

// Check (throws AccessDeniedException)
$checker = new IsGrantedChecker();
$checker->check($grants);

// Get a bool instead of an exception
$allowed = $checker->isAllGranted($grants);

// Get the capability of the first #[IsGranted] on the class (default: 'manage_options')
$capability = IsGrantedChecker::extractCapability($reflectionClass);
```

When used with the Security component, you can inject an `AuthorizationCheckerInterface` to use voter-based authorization:

```php
use WPPack\Component\Role\Authorization\AuthorizationCheckerInterface;

$checker = new IsGrantedChecker($authorizationChecker);
```

Without an `AuthorizationCheckerInterface`, it checks with `current_user_can()`.

### How each component checks

| Component | How it checks |
|--------------|------------|
| Admin / Setting | Extracts the string with `IsGrantedChecker::extractCapability()` and passes it to `add_menu_page()` (WordPress does the check) |
| Ajax / Routing | Runtime check with `IsGrantedChecker::check()` before the handler runs |
| Rest | Checks in `permission_callback` with `IsGrantedChecker::isAllGranted()` (`current_user_can()` when there is no `IsGrantedChecker`) |
| DashboardWidget | Uses `IsGrantedChecker::isAllGranted()` in `register()`, and does not register the widget unless access is granted |

## Exceptions

| Class | Description |
|-------|------|
| `Exception\ExceptionInterface` | Base interface of the component's exceptions |
| `Exception\AccessDeniedException` | Thrown when a permission check fails |

The `AccessDeniedException` of the Security component extends the `AccessDeniedException` of Role, so `catch (Role\Exception\AccessDeniedException)` catches both.

## Main classes

| Class | Description |
|-------|------|
| `Attribute\AsRole` | Role definition attribute |
| `Attribute\IsGranted` | Authorization check attribute |
| `RoleDefinition` | Value object for a role definition |
| `RoleManager` | Registers, synchronizes and removes roles |
| `RoleProvider` | Reads and writes the roles of the current site |
| `Authorization\AuthorizationCheckerInterface` | Authorization checker interface |
| `Authorization\IsGrantedChecker` | Resolves and checks `IsGranted` attributes |
| `Exception\AccessDeniedException` | Access denied exception |

## When to use

**Good fit:**
- Plugins that need custom roles and capabilities
- Declarative permission checks with `#[IsGranted]`
- Managing role-based access control in a structured way
- Lightweight authorization checks without the Security component

**Consider an alternative when:**
- The standard WordPress roles are enough
- You need advanced authorization with the voter pattern (→ Security component)
