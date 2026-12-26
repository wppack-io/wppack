# Role

[English](../../../components/role/README.md) | 日本語

WordPress のロールと権限を扱うコンポーネントです。次の 2 つの機能を提供します。

- **ロールの定義**: 独自のロールをクラスで定義し、WordPress に保存されているロールと同期します。
- **権限の確認**: `#[IsGranted]` アトリビュートで、クラスやメソッドの実行に必要な権限を指定します。[Security](../security/README.md) コンポーネントがなくても使用できます。

## 目的別の案内

| 目的 | ページ |
|---|---|
| 独自のロールを追加する | このページの[最初のロールを定義する](#最初のロールを定義する) |
| ロールの変更や削除を反映する | このページの[ロールを同期する](#ロールを同期する) |
| コントローラーや管理画面に必要な権限を指定する | このページの[権限を確認する](#権限を確認する) |
| 独自のコードで `#[IsGranted]` を確認する | このページの[IsGrantedChecker で確認する](#isgrantedchecker-で確認する) |
| ロールを直接読み書きする、クラスと例外を調べる | [リファレンス](reference.md) |
| 権限とロールのフックを使用する | [Role Named Hook アトリビュート](../hook/role.md) |
| 独自の条件（Voter）で判定する | [Security の認可](../security/authorization.md) |

## インストール

```bash
composer require wppack/role
```

## 最初のロールを定義する

### 1. ロールを定義する

```php
use WPPack\Component\Role\Attribute\AsRole;

#[AsRole(
    name: 'shop_manager',
    label: 'Shop Manager',
    capabilities: ['read', 'edit_posts', 'manage_products', 'view_orders'],
)]
final class ShopManagerRole {}
```

| 引数 | デフォルト | 説明 |
|---|---|---|
| `name` | （必須） | ロールの識別子 |
| `label` | （必須） | 表示名 |
| `capabilities` | `[]` | ロールに付与する権限のリスト |

### 2. WordPress に保存する

プラグインの有効化時に `synchronize()` を呼び出します。

```php
use WPPack\Component\Role\RoleManager;

register_activation_hook(__FILE__, static function (): void {
    $manager = new RoleManager();
    $manager->add(ShopManagerRole::class);
    $manager->synchronize();
});
```

`#[AsRole]` のないクラスを `add()` に渡すと、`LogicException` がスローされます。

## ロールを同期する

`synchronize()` は、登録した定義と WordPress に保存されているロール（`wp_user_roles` オプション）を比較し、差分だけを適用します。

| 差分 | 動作 |
|---|---|
| 新しいロール | 追加する |
| 表示名の変更 | 表示名を更新する |
| ロールに不足している権限 | 追加する |
| 定義から削除された権限 | 削除する |
| 定義から削除されたロール | 削除する（WordPress の組み込みロール `administrator`、`editor`、`author`、`contributor`、`subscriber` は削除しない） |

削除の対象は、前回の同期で `RoleManager` が管理していたロールと権限だけです。ほかのプラグインや管理者が追加したロールと権限は変更しません。前回の同期の定義は、`wppack_managed_roles` オプションに保存されます。

> [!IMPORTANT]
> `synchronize()` は、リクエストのたびではなく、プラグインの有効化時や管理画面の操作で呼び出してください。登録されていない定義は、削除されたものとして扱われます。呼び出す前に、すべてのロールの定義を追加してください。

マルチサイトでは、ロールはサイトごとに保存されます。`synchronize()` の対象は、現在のサイトだけです。

### アトリビュートを使用せずに定義する

`RoleDefinition` で定義を作成し、`addDefinition()` で追加します。

```php
use WPPack\Component\Role\RoleDefinition;

$manager->addDefinition(new RoleDefinition(
    name: 'viewer',
    label: 'Viewer',
    capabilities: ['read'],
));
```

### ロールを削除する

`unregister()` は、ロール、登録済みの定義、同期の記録を、現在のサイトから削除します。

```php
$manager->unregister('shop_manager');
```

## 権限を確認する

クラスまたはメソッドに `#[IsGranted]` を付けます。複数付けた場合は、すべての権限が必要です。

```php
use WPPack\Component\Role\Attribute\IsGranted;

#[IsGranted('edit_posts')]
final class PostController
{
    // edit_posts と publish_posts の両方が必要
    #[IsGranted('publish_posts')]
    public function publish(): void
    {
        // ...
    }
}
```

| 引数 | デフォルト | 説明 |
|---|---|---|
| `attribute` | （必須） | 権限の名前（`current_user_can()` の第 1 引数） |
| `subject` | `null` | 投稿 ID などの対象（`current_user_can()` の第 2 引数） |
| `message` | `'Access Denied.'` | 拒否した場合のメッセージ |
| `statusCode` | `403` | 拒否した場合のステータスコード |

アトリビュートは、[Admin、Setting、Ajax、Routing、Rest、DashboardWidget の各コンポーネント](reference.md#コンポーネントごとの確認方法)が自動的に確認します。それ以外のクラスでは、次の `IsGrantedChecker` を使用してください。

## IsGrantedChecker で確認する

```php
use WPPack\Component\Role\Authorization\IsGrantedChecker;

// クラスとメソッドのアトリビュートを取得する
$grants = IsGrantedChecker::resolve($reflectionClass, $reflectionMethod);

$checker = new IsGrantedChecker();

// 権限がない場合は AccessDeniedException がスローされる
$checker->check($grants);

// 真偽値で受け取る場合
$allowed = $checker->isAllGranted($grants);
```

権限は `current_user_can()` で確認します。[Security](../security/authorization.md) の Voter で確認する場合は、`AuthorizationCheckerInterface` を渡します。

```php
$checker = new IsGrantedChecker($authorizationChecker);
```

クラスに付けた最初の `#[IsGranted]` の権限の名前だけを取得するには、`extractCapability()` を使用します。アトリビュートがない場合は `'manage_options'` を返します。

```php
$capability = IsGrantedChecker::extractCapability($reflectionClass);
```
