# Role reference

English | [日本語](../../ja/components/role/reference.md)

How to use `RoleProvider`, and lists of classes and exceptions. For the basic usage, see [Role](README.md).

## RoleProvider

Reads and writes the roles of the current site directly. `RoleManager` uses it internally.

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

## RoleManager methods

| Method | Returns | Description |
|---|---|---|
| `add(object\|string $roleClass)` | `void` | Add a definition from a class with `#[AsRole]` |
| `addDefinition(RoleDefinition $definition)` | `void` | Add a definition |
| `all()` | `array<string, RoleDefinition>` | Get the added definitions |
| `synchronize()` | `void` | [Synchronize with the WordPress roles](README.md#synchronizing-roles) |
| `unregister(string $roleName)` | `void` | [Remove a role](README.md#removing-a-role) |

## How each component checks

How `#[IsGranted]` is checked depends on the component.

| Component | How it checks |
|---|---|
| Admin, Setting | Passes the capability from `IsGrantedChecker::extractCapability()` to the menu registration function, and WordPress checks it |
| Ajax, Routing | Checks with `IsGrantedChecker::check()` before the handler runs |
| Rest | Checks in `permission_callback` with `IsGrantedChecker::isAllGranted()` (`current_user_can()` if there is no `IsGrantedChecker`) |
| DashboardWidget | Checks with `IsGrantedChecker::isAllGranted()` in `register()`, and does not register the widget if access is denied |

## Exceptions

An `AccessDeniedException` is thrown when a permission check fails. The `AccessDeniedException` of the Security component extends this class, so catching `WPPack\Component\Role\Exception\AccessDeniedException` handles both.

## Classes

The namespace is `WPPack\Component\Role`.

| Class | Description |
|---|---|
| `Attribute\AsRole` | Attribute that defines a role |
| `Attribute\IsGranted` | Attribute that states the required capability |
| `RoleDefinition` | Definition of a role |
| `RoleManager` | Registers, synchronizes and removes roles |
| `RoleProvider` | Reads and writes the roles of the current site |
| `Authorization\AuthorizationCheckerInterface` | Interface for checking permissions |
| `Authorization\IsGrantedChecker` | Resolves and checks `#[IsGranted]` |
| `Exception\AccessDeniedException` | Exception for denied access |
| `Exception\ExceptionInterface` | Interface implemented by the exceptions of this component |
