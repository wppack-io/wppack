# User Named Hook アトリビュート

[English](../../../components/hook/user.md) | 日本語

ユーザーのフック（登録、プロフィール、削除、マルチサイト）に対応するアトリビュートです。名前空間は `WPPack\Component\Hook\Attribute\User\Action` と `WPPack\Component\Hook\Attribute\User\Filter` です。使い方は [Hook](README.md) を参照してください。

## アクション

| アトリビュート | WordPress フック | 説明 |
|---|---|---|
| `#[UserRegisterAction]` | `user_register` | ユーザーの登録後に処理を実行する |
| `#[ProfileUpdateAction]` | `profile_update` | プロフィールの更新後に処理を実行する |
| `#[ShowUserProfileAction]` | `show_user_profile` | 自分のプロフィール編集画面に独自の入力欄を表示する |
| `#[EditUserProfileAction]` | `edit_user_profile` | ほかのユーザーのプロフィール編集画面に独自の入力欄を表示する |
| `#[PersonalOptionsUpdateAction]` | `personal_options_update` | 自分のプロフィールの独自の入力欄を保存する |
| `#[EditUserProfileUpdateAction]` | `edit_user_profile_update` | ほかのユーザーのプロフィールの独自の入力欄を保存する |
| `#[DeleteUserAction]` | `delete_user` | ユーザーの削除前に処理を実行する |
| `#[DeletedUserAction]` | `deleted_user` | ユーザーの削除後に処理を実行する |
| `#[RemoveUserFromBlogAction]` | `remove_user_from_blog` | マルチサイトのサイトからユーザーを削除する前に処理を実行する |

## フィルター

| アトリビュート | WordPress フック | 説明 |
|---|---|---|
| `#[RegistrationErrorsFilter]` | `registration_errors` | ユーザー登録の入力を検証する |

## 使用上の補足

登録フォームに入力欄を追加する `register_form` フックには専用のアトリビュートがないため、汎用の `#[Action]` を使用します。

## 例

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

ほかの例: [ユーザープロフィールの入力欄](examples.md#ユーザープロフィールの入力欄)
