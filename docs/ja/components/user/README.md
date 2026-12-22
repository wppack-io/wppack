# User コンポーネント

[English](../../../components/user/README.md) | 日本語

**パッケージ:** `wppack/user`
**名前空間:** `WPPack\Component\User\`
**Category:** Identity & Security

WordPress ユーザーの CRUD 操作とメタデータ操作を `UserRepository` で提供するコンポーネントです。ユーザー関連フックは、[Hook コンポーネント](../hook/README.md)の Named Hook アトリビュートで型安全に利用できます。

## インストール

```bash
composer require wppack/user
```

Named Hook アトリビュートを使う場合は `wppack/hook` もインストールします。

## 基本コンセプト

### Before（従来の WordPress）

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

### After（WPPack）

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

## Hook アトリビュート

→ 詳細は [Hook コンポーネント — User](../hook/user.md) を参照してください。

## Repository

`UserRepositoryInterface` / `UserRepository` は、WordPress ユーザーの CRUD 操作とメタデータ操作を提供します。

```php
use WPPack\Component\User\UserRepository;
use WPPack\Component\User\UserRepositoryInterface;

$repository = new UserRepository();

// ユーザーの取得
$users = $repository->findAll(['role' => 'editor']);  // list<WP_User>
$user = $repository->find($userId);              // WP_User|null
$user = $repository->findByEmail('user@example.com');
$user = $repository->findByLogin('username');
$user = $repository->findBySlug('user-slug');

// ユーザーの作成・更新・削除
$newId = $repository->insert([
    'user_login' => 'newuser',
    'user_pass' => 'password',
    'user_email' => 'new@example.com',
]);
$repository->update(['ID' => $newId, 'display_name' => 'New Name']);
$repository->delete($newId, reassignTo: 1);   // マルチサイトでは現在のサイトから外すだけ
$repository->deleteFromNetwork($newId);         // マルチサイトではネットワークからも削除

// メタデータ操作
$repository->addMeta($userId, 'custom_key', 'value');
$value = $repository->getMeta($userId, 'custom_key', single: true);
$repository->updateMeta($userId, 'custom_key', 'new_value');
$repository->deleteMeta($userId, 'custom_key');
```

引数と戻り値は、対応する WordPress 関数に合わせています。

- `findAll()` は `get_users()` の引数を受け取ります。
- `insert()` / `update()` は `wp_insert_user()` / `wp_update_user()` の引数を受け取り、ユーザー ID を返します。
- `getMeta()` のキーを省略すると、すべてのメタデータを返します。
- `addMeta()` はメタ ID を返し、追加できなければ `null` を返します。第 4 引数 `unique` を `true` にすると、キーが既にある場合は追加しません。
- `deleteFromNetwork()` は、シングルサイトでは `delete()` と同じです。

### 例外

`insert()` と `update()` は、失敗すると `UserException` をスローします。`insert()` は `user_login` が空の場合にもスローします。

```php
use WPPack\Component\User\Exception\UserException;

try {
    $userId = $repository->insert($data);
} catch (UserException $e) {
    $e->getMessage();          // WP_Error の最初のメッセージ
    $e->getWpErrorCodes();     // 例: ['existing_user_login']
    $e->getWpErrorMessages();  // list<string>
}
```

## 依存関係

### 推奨
- **Hook コンポーネント** - ユーザー関連フックの Named Hook アトリビュート
- **Security コンポーネント** - 認証とバリデーション用
- **Event Dispatcher コンポーネント** - ユーザーイベント用
- **Mailer コンポーネント** - ユーザー通知用
- **Cache コンポーネント** - ユーザーデータのキャッシュ用
