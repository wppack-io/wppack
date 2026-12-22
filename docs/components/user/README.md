# User Component

English | [日本語](../../ja/components/user/README.md)

**Package:** `wppack/user`
**Namespace:** `WPPack\Component\User\`
**Category:** Identity & Security

A component that provides CRUD and metadata operations for WordPress users through `UserRepository`. For user-related hooks, use the type-safe Named Hook attributes of the [Hook component](../hook/README.md).

## Installation

```bash
composer require wppack/user
```

To use the Named Hook attributes, install `wppack/hook` as well.

## Basic concepts

### Before (plain WordPress)

```php
add_action('user_register', 'handle_user_register');
function handle_user_register(int $user_id): void {
    update_user_meta($user_id, 'email_notifications', 'yes');
}

add_filter('registration_errors', 'validate_registration', 10, 3);
function validate_registration(WP_Error $errors, string $login, string $email): WP_Error {
    if (strlen($login) < 3) {
        $errors->add('username_too_short', 'Username must be at least 3 characters.');
    }
    return $errors;
}

add_action('show_user_profile', 'add_custom_fields');
function add_custom_fields(WP_User $user): void {
    // Display custom profile fields
}
```

### After (WPPack)

```php
use WPPack\Component\Hook\Attribute\User\Action\ShowUserProfileAction;
use WPPack\Component\Hook\Attribute\User\Action\UserRegisterAction;
use WPPack\Component\Hook\Attribute\User\Filter\RegistrationErrorsFilter;

class UserHandler
{
    #[UserRegisterAction]
    public function onUserRegister(int $user_id): void
    {
        update_user_meta($user_id, 'email_notifications', 'yes');
    }

    #[RegistrationErrorsFilter]
    public function validateRegistration(\WP_Error $errors, string $login, string $email): \WP_Error
    {
        if (strlen($login) < 3) {
            $errors->add('username_too_short', 'Username must be at least 3 characters.');
        }
        return $errors;
    }

    #[ShowUserProfileAction]
    public function addCustomFields(\WP_User $user): void
    {
        // Display custom profile fields
    }
}
```

## Hook attributes

→ For details, see [Hook component — User](../hook/user.md).

## Repository

`UserRepositoryInterface` / `UserRepository` provide CRUD and metadata operations for WordPress users.

```php
use WPPack\Component\User\UserRepository;
use WPPack\Component\User\UserRepositoryInterface;

$repository = new UserRepository();

// Get users
$users = $repository->findAll(['role' => 'editor']);  // list<WP_User>
$user = $repository->find($userId);              // WP_User|null
$user = $repository->findByEmail('user@example.com');
$user = $repository->findByLogin('username');
$user = $repository->findBySlug('user-slug');

// Create, update and delete users
$newId = $repository->insert([
    'user_login' => 'newuser',
    'user_pass' => 'password',
    'user_email' => 'new@example.com',
]);
$repository->update(['ID' => $newId, 'display_name' => 'New Name']);
$repository->delete($newId, reassignTo: 1);   // on a multisite, only removes the user from the current site
$repository->deleteFromNetwork($newId);         // on a multisite, also deletes the user from the network

// Metadata operations
$repository->addMeta($userId, 'custom_key', 'value');
$value = $repository->getMeta($userId, 'custom_key', single: true);
$repository->updateMeta($userId, 'custom_key', 'new_value');
$repository->deleteMeta($userId, 'custom_key');
```

Arguments and return values follow the corresponding WordPress functions.

- `findAll()` takes the arguments of `get_users()`.
- `insert()` / `update()` take the arguments of `wp_insert_user()` / `wp_update_user()` and return the user ID.
- `getMeta()` without a key returns all metadata.
- `addMeta()` returns the meta ID, or `null` when nothing was added. With the fourth argument `unique` set to `true`, nothing is added when the key already exists.
- `deleteFromNetwork()` is the same as `delete()` on a single site.

### Exceptions

`insert()` and `update()` throw a `UserException` when they fail. `insert()` also throws one when `user_login` is empty.

```php
use WPPack\Component\User\Exception\UserException;

try {
    $userId = $repository->insert($data);
} catch (UserException $e) {
    $e->getMessage();          // First message of the WP_Error
    $e->getWpErrorCodes();     // e.g. ['existing_user_login']
    $e->getWpErrorMessages();  // list<string>
}
```

## Dependencies

### Recommended
- **Hook component** - Named Hook attributes for user-related hooks
- **Security component** - for authentication and validation
- **Event Dispatcher component** - for user events
- **Mailer component** - for user notifications
- **Cache component** - for caching user data
