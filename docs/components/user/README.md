# User

English | [日本語](../../ja/components/user/README.md)

Provides a repository for WordPress users and their metadata.

## Where to start

| Goal | Page |
|---|---|
| Create a user | [Creating your first user](#creating-your-first-user) on this page |
| Search, update and delete users | [Working with users](#working-with-users) on this page |
| Work with the metadata of users | [Working with metadata](#working-with-metadata) on this page |
| Use the hooks for user registration and profiles | [User named hook attributes](../hook/user.md) |

## Installation

```bash
composer require wppack/user
```

## Creating your first user

```php
use WPPack\Component\User\Exception\UserException;
use WPPack\Component\User\UserRepository;

$repository = new UserRepository();

try {
    $userId = $repository->insert([
        'user_login' => 'newuser',
        'user_pass' => 'password',
        'user_email' => 'new@example.com',
    ]);
} catch (UserException $e) {
    $e->getMessage();          // First message of the WP_Error
    $e->getWpErrorCodes();     // Example: ['existing_user_login']
    $e->getWpErrorMessages();  // list<string>
}
```

`insert()` and `update()` throw a `UserException` on failure. `insert()` also throws it if `user_login` is empty.

With a DI container, use `UserRepositoryInterface` in type declarations.

## Working with users

```php
// Get
$users = $repository->findAll(['role' => 'editor']);  // list<WP_User>
$user = $repository->find($userId);                   // WP_User|null
$user = $repository->findByEmail('user@example.com');
$user = $repository->findByLogin('username');
$user = $repository->findBySlug('user-slug');

// Update
$repository->update(['ID' => $userId, 'display_name' => 'New Name']);

// Delete
$repository->delete($userId, reassignTo: 1);
$repository->deleteFromNetwork($userId);
```

- `findAll()` takes the arguments of `get_users()`.
- `insert()` and `update()` take the arguments of `wp_insert_user()` and `wp_update_user()`. Both return the user ID.
- On a multisite, `delete()` only removes the user from the current site. To remove the user from the network as well, use `deleteFromNetwork()`.
- On a single site, `deleteFromNetwork()` is the same as `delete()`.

## Working with metadata

```php
$repository->addMeta($userId, 'custom_key', 'value');
$value = $repository->getMeta($userId, 'custom_key', single: true);
$repository->updateMeta($userId, 'custom_key', 'new_value');
$repository->deleteMeta($userId, 'custom_key');
```

- Without a key, `getMeta()` returns all metadata.
- `addMeta()` returns the meta ID, or `null` if the metadata could not be added. If the fourth argument, `unique`, is `true`, nothing is added when the key already exists.
