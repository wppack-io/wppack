# User

[English](../../../components/user/README.md) | 日本語

WordPress のユーザーとそのメタデータを操作するリポジトリを提供するコンポーネントです。

## 目的別の案内

| 目的 | ページ |
|---|---|
| ユーザーを作成する | このページの[最初のユーザーを作成する](#最初のユーザーを作成する) |
| ユーザーを検索、更新、削除する | このページの[ユーザーを操作する](#ユーザーを操作する) |
| ユーザーのメタデータを操作する | このページの[メタデータを操作する](#メタデータを操作する) |
| ユーザーの登録やプロフィールのフックを使用する | [User Named Hook アトリビュート](../hook/user.md) |

## インストール

```bash
composer require wppack/user
```

## 最初のユーザーを作成する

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
    $e->getMessage();          // WP_Error の最初のメッセージ
    $e->getWpErrorCodes();     // 例: ['existing_user_login']
    $e->getWpErrorMessages();  // list<string>
}
```

`insert()` と `update()` は、失敗すると `UserException` をスローします。`insert()` は、`user_login` が空の場合にもスローします。

DI コンテナを使用する場合は、`UserRepositoryInterface` を型宣言に使用します。

## ユーザーを操作する

```php
// 取得
$users = $repository->findAll(['role' => 'editor']);  // list<WP_User>
$user = $repository->find($userId);                   // WP_User|null
$user = $repository->findByEmail('user@example.com');
$user = $repository->findByLogin('username');
$user = $repository->findBySlug('user-slug');

// 更新
$repository->update(['ID' => $userId, 'display_name' => 'New Name']);

// 削除
$repository->delete($userId, reassignTo: 1);
$repository->deleteFromNetwork($userId);
```

- `findAll()` の引数は、`get_users()` と同じです。
- `insert()` と `update()` の引数は、`wp_insert_user()` と `wp_update_user()` と同じです。どちらもユーザー ID を返します。
- マルチサイトでは、`delete()` は現在のサイトからユーザーを削除するだけです。ネットワークからも削除するには、`deleteFromNetwork()` を使用します。
- シングルサイトでは、`deleteFromNetwork()` は `delete()` と同じです。

## メタデータを操作する

```php
$repository->addMeta($userId, 'custom_key', 'value');
$value = $repository->getMeta($userId, 'custom_key', single: true);
$repository->updateMeta($userId, 'custom_key', 'new_value');
$repository->deleteMeta($userId, 'custom_key');
```

- `getMeta()` のキーを省略すると、すべてのメタデータを返します。
- `addMeta()` はメタ ID を返します。追加できない場合は `null` を返します。第 4 引数の `unique` を `true` にすると、キーがすでに存在する場合は追加しません。
