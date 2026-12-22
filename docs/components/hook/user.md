# User named hook attributes

English | [日本語](../../ja/components/hook/user.md)

> Recommended location for subscribers that use named hooks: `src/User/Subscriber/`

## User registration hooks

### #[UserRegisterAction]

**WordPress hook:** `user_register`

```php
use WPPack\Component\Hook\Attribute\User\Action\UserRegisterAction;

class UserRegistration
{
    #[UserRegisterAction]
    public function onUserRegister(int $user_id): void
    {
        $user = get_user_by('id', $user_id);

        update_user_meta($user_id, 'email_notifications', 'yes');
        update_user_meta($user_id, 'display_preferences', [
            'theme' => 'light',
            'language' => get_locale(),
            'timezone' => wp_timezone_string(),
        ]);

        $this->sendWelcomeEmail($user);

        if (isset($_POST['subscribe_newsletter'])) {
            $this->subscribeToNewsletter($user->user_email);
        }
    }
}
```

### #[RegistrationErrorsFilter]

**WordPress hook:** `registration_errors`

```php
use WPPack\Component\Hook\Attribute\User\Filter\RegistrationErrorsFilter;
use WP_Error;

class RegistrationValidation
{
    #[RegistrationErrorsFilter]
    public function validateRegistration(WP_Error $errors, string $sanitized_user_login, string $user_email): WP_Error
    {
        if (strlen($sanitized_user_login) < 3) {
            $errors->add('username_too_short', __('Username must be at least 3 characters long.', 'wppack'));
        }

        $blocked_usernames = ['admin', 'administrator', 'root', 'test'];
        if (in_array(strtolower($sanitized_user_login), $blocked_usernames)) {
            $errors->add('username_blocked', __('This username is not allowed.', 'wppack'));
        }

        $email_domain = substr((string) strrchr($user_email, '@'), 1);
        if ($this->isBlockedDomain($email_domain)) {
            $errors->add('email_domain_blocked', __('Registration from this email domain is not allowed.', 'wppack'));
        }

        return $errors;
    }
}
```

### #[Action('register_form')]

**WordPress hook:** `register_form`

There is no dedicated attribute, so use the generic `#[Action]`.

```php
use WPPack\Component\Hook\Attribute\Action;

class RegistrationForm
{
    #[Action('register_form')]
    public function addCustomRegistrationFields(): void
    {
        ?>
        <p>
            <label for="phone"><?php _e('Phone Number', 'wppack'); ?></label>
            <input type="tel" name="phone" id="phone" class="input"
                   value="<?php echo esc_attr($_POST['phone'] ?? ''); ?>" />
        </p>
        <?php
    }
}
```

## User profile hooks

### #[ProfileUpdateAction]

**WordPress hook:** `profile_update`

```php
use WPPack\Component\Hook\Attribute\User\Action\ProfileUpdateAction;
use WP_User;

class UserProfile
{
    #[ProfileUpdateAction]
    public function onProfileUpdate(int $user_id, WP_User $old_user_data, array $userdata): void
    {
        if ($old_user_data->user_email !== $userdata['user_email']) {
            $this->sendEmailChangeNotification($user_id, $old_user_data->user_email, $userdata['user_email']);
            $this->logProfileChange($user_id, 'email', $old_user_data->user_email, $userdata['user_email']);
        }

        clean_user_cache($user_id);
        $this->updateProfileCompleteness($user_id);
    }
}
```

### #[ShowUserProfileAction]

**WordPress hook:** `show_user_profile`

Displays custom fields on the screen where users edit their own profile.

```php
use WPPack\Component\Hook\Attribute\User\Action\ShowUserProfileAction;
use WP_User;

class UserProfileFields
{
    #[ShowUserProfileAction]
    public function addCustomProfileFields(WP_User $user): void
    {
        ?>
        <h3><?php _e('Additional Profile Information', 'wppack'); ?></h3>
        <table class="form-table">
            <tr>
                <th><label for="bio_extended"><?php _e('Extended Bio', 'wppack'); ?></label></th>
                <td>
                    <textarea name="bio_extended" id="bio_extended" rows="5" cols="30"><?php
                        echo esc_textarea(get_user_meta($user->ID, 'bio_extended', true));
                    ?></textarea>
                </td>
            </tr>
            <tr>
                <th><label for="social_links"><?php _e('Social Media', 'wppack'); ?></label></th>
                <td>
                    <?php $social = get_user_meta($user->ID, 'social_links', true) ?: []; ?>
                    <input type="url" name="social_links[twitter]" placeholder="Twitter URL"
                           value="<?php echo esc_url($social['twitter'] ?? ''); ?>" class="regular-text" /><br>
                    <input type="url" name="social_links[linkedin]" placeholder="LinkedIn URL"
                           value="<?php echo esc_url($social['linkedin'] ?? ''); ?>" class="regular-text" /><br>
                    <input type="url" name="social_links[github]" placeholder="GitHub URL"
                           value="<?php echo esc_url($social['github'] ?? ''); ?>" class="regular-text" />
                </td>
            </tr>
        </table>
        <?php
    }
}
```

### #[EditUserProfileAction]

**WordPress hook:** `edit_user_profile`

Displays custom fields on the screen for editing the profile of another user.

```php
use WPPack\Component\Hook\Attribute\User\Action\EditUserProfileAction;
use WP_User;

class AdminUserProfileFields
{
    #[EditUserProfileAction]
    public function addAdminProfileFields(WP_User $user): void
    {
        ?>
        <h3><?php _e('Admin Notes', 'wppack'); ?></h3>
        <table class="form-table">
            <tr>
                <th><label for="admin_notes"><?php _e('Notes', 'wppack'); ?></label></th>
                <td>
                    <textarea name="admin_notes" id="admin_notes" rows="5" cols="30"><?php
                        echo esc_textarea(get_user_meta($user->ID, 'admin_notes', true));
                    ?></textarea>
                </td>
            </tr>
        </table>
        <?php
    }
}
```

### #[PersonalOptionsUpdateAction]

**WordPress hook:** `personal_options_update`

Saves the custom fields of the user's own profile.

```php
use WPPack\Component\Hook\Attribute\User\Action\PersonalOptionsUpdateAction;

class SaveProfileFields
{
    #[PersonalOptionsUpdateAction]
    public function saveCustomProfileFields(int $user_id): void
    {
        if (!current_user_can('edit_user', $user_id)) {
            return;
        }

        if (isset($_POST['bio_extended'])) {
            update_user_meta($user_id, 'bio_extended', sanitize_textarea_field($_POST['bio_extended']));
        }

        if (isset($_POST['social_links']) && is_array($_POST['social_links'])) {
            $social_links = array_map('esc_url_raw', $_POST['social_links']);
            update_user_meta($user_id, 'social_links', $social_links);
        }
    }
}
```

### #[EditUserProfileUpdateAction]

**WordPress hook:** `edit_user_profile_update`

Saves the custom fields of another user's profile.

```php
use WPPack\Component\Hook\Attribute\User\Action\EditUserProfileUpdateAction;

class SaveAdminProfileFields
{
    #[EditUserProfileUpdateAction]
    public function saveAdminProfileFields(int $user_id): void
    {
        if (!current_user_can('edit_user', $user_id)) {
            return;
        }

        if (isset($_POST['admin_notes'])) {
            update_user_meta($user_id, 'admin_notes', sanitize_textarea_field($_POST['admin_notes']));
        }
    }
}
```

## User deletion hooks

### #[DeleteUserAction]

**WordPress hook:** `delete_user`

```php
use WPPack\Component\Hook\Attribute\User\Action\DeleteUserAction;

class UserDeletion
{
    #[DeleteUserAction]
    public function beforeUserDelete(int $user_id, ?int $reassign_id): void
    {
        $user = get_user_by('id', $user_id);

        $this->backupUserData($user);
        $this->cleanupUserData($user_id);

        if ($user && $user->user_email) {
            $this->sendAccountDeletionEmail($user);
        }
    }
}
```

### #[DeletedUserAction]

**WordPress hook:** `deleted_user`

```php
use WPPack\Component\Hook\Attribute\User\Action\DeletedUserAction;

class PostUserDeletion
{
    #[DeletedUserAction]
    public function afterUserDelete(int $user_id, ?int $reassign_id): void
    {
        $this->clearUserCaches($user_id);
        $this->removeFromMailingList($user_id);
        $this->removeFromCRM($user_id);
        $this->updateUserStatistics('user_deleted');
    }
}
```

## Multisite hooks

### #[RemoveUserFromBlogAction]

**WordPress hook:** `remove_user_from_blog`

```php
use WPPack\Component\Hook\Attribute\User\Action\RemoveUserFromBlogAction;

class MultiSiteUserHandler
{
    #[RemoveUserFromBlogAction]
    public function onRemoveUserFromBlog(int $user_id, int $blog_id): void
    {
        $this->cleanupBlogSpecificData($user_id, $blog_id);
        $this->notifyBlogAdmin($blog_id, $user_id);
    }
}
```

## Quick reference

```php
// Registration
#[UserRegisterAction(priority?: int = 10)]         // After a user is registered
#[RegistrationErrorsFilter(priority?: int = 10)]   // Registration validation

// Profile management
#[ProfileUpdateAction(priority?: int = 10)]        // After a profile is updated
#[ShowUserProfileAction(priority?: int = 10)]      // Display fields on the user's own profile
#[EditUserProfileAction(priority?: int = 10)]      // Display fields on another user's profile
#[PersonalOptionsUpdateAction(priority?: int = 10)] // Save fields of the user's own profile
#[EditUserProfileUpdateAction(priority?: int = 10)] // Save fields of another user's profile

// User deletion
#[DeleteUserAction(priority?: int = 10)]           // Before a user is deleted
#[DeletedUserAction(priority?: int = 10)]          // After a user is deleted
#[RemoveUserFromBlogAction(priority?: int = 10)]   // Removal from a multisite blog
```
