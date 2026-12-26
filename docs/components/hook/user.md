# User named hook attributes

English | [日本語](../../ja/components/hook/user.md)

Attributes for the hooks of users (registration, profiles, deletion and multisite). The namespaces are `WPPack\Component\Hook\Attribute\User\Action` and `WPPack\Component\Hook\Attribute\User\Filter`. For usage, see [Hook](README.md).

## Actions

| Attribute | WordPress hook | Description |
|---|---|---|
| `#[UserRegisterAction]` | `user_register` | Run after a user is registered |
| `#[ProfileUpdateAction]` | `profile_update` | Run after a profile is updated |
| `#[ShowUserProfileAction]` | `show_user_profile` | Display custom fields on the screen where users edit their own profile |
| `#[EditUserProfileAction]` | `edit_user_profile` | Display custom fields on the screen for editing the profile of another user |
| `#[PersonalOptionsUpdateAction]` | `personal_options_update` | Save the custom fields of the user's own profile |
| `#[EditUserProfileUpdateAction]` | `edit_user_profile_update` | Save the custom fields of another user's profile |
| `#[DeleteUserAction]` | `delete_user` | Run before a user is deleted |
| `#[DeletedUserAction]` | `deleted_user` | Run after a user is deleted |
| `#[RemoveUserFromBlogAction]` | `remove_user_from_blog` | Run before a user is removed from a site of a multisite |

## Filters

| Attribute | WordPress hook | Description |
|---|---|---|
| `#[RegistrationErrorsFilter]` | `registration_errors` | Validate the input of a user registration |

## Notes

The `register_form` hook, which adds fields to the registration form, has no dedicated attribute, so use the generic `#[Action]`.

## Example

```php
use WPPack\Component\Hook\Attribute\Action;
use WPPack\Component\Hook\Attribute\User\Action\DeletedUserAction;
use WPPack\Component\Hook\Attribute\User\Action\DeleteUserAction;
use WPPack\Component\Hook\Attribute\User\Action\ProfileUpdateAction;
use WPPack\Component\Hook\Attribute\User\Action\RemoveUserFromBlogAction;
use WPPack\Component\Hook\Attribute\User\Action\UserRegisterAction;
use WPPack\Component\Hook\Attribute\User\Filter\RegistrationErrorsFilter;

final class UserSubscriber
{
    #[Action('register_form')]
    public function renderPhoneField(): void
    {
        printf(
            '<p><label for="phone">%s</label><input type="tel" name="phone" id="phone" class="input" value="%s"></p>',
            esc_html__('Phone Number', 'my-plugin'),
            esc_attr($_POST['phone'] ?? ''),
        );
    }

    #[RegistrationErrorsFilter]
    public function validate(\WP_Error $errors, string $userLogin, string $userEmail): \WP_Error
    {
        if (strlen($userLogin) < 3) {
            $errors->add('username_too_short', __('Username must be at least 3 characters long.', 'my-plugin'));
        }

        return $errors;
    }

    #[UserRegisterAction]
    public function setDefaults(int $userId): void
    {
        update_user_meta($userId, 'email_notifications', 'yes');
    }

    #[ProfileUpdateAction]
    public function recordEmailChange(int $userId, \WP_User $oldUser, array $userdata): void
    {
        if ($oldUser->user_email !== $userdata['user_email']) {
            update_user_meta($userId, 'previous_email', $oldUser->user_email);
        }
    }

    #[DeleteUserAction]
    public function beforeDelete(int $userId, ?int $reassignId): void
    {
        $user = get_userdata($userId);
        if ($user) {
            wp_mail($user->user_email, __('Account deleted', 'my-plugin'), __('Your account has been deleted.', 'my-plugin'));
        }
    }

    #[DeletedUserAction]
    public function afterDelete(int $userId, ?int $reassignId): void
    {
        wp_cache_delete("user_stats_{$userId}", 'my-plugin');
    }

    #[RemoveUserFromBlogAction]
    public function onRemovedFromSite(int $userId, int $blogId): void
    {
        delete_user_meta($userId, "site_{$blogId}_preferences");
    }
}
```

More examples: [User profile fields](examples.md#user-profile-fields)
