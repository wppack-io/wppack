# Role リファレンス

[English](../../../components/role/reference.md) | 日本語

`RoleProvider` の使い方と、クラス、例外の一覧です。基本的な使い方は [Role](README.md) を参照してください。

## RoleProvider

現在のサイトのロールを直接読み書きします。`RoleManager` も内部で使用します。

```php
use WPPack\Component\Role\RoleProvider;

$provider = new RoleProvider();

$role = $provider->find('editor');      // ['name' => 'Editor', 'capabilities' => ['edit_posts' => true, ...]] または null
$roles = $provider->all();              // ロール名 => 同じ形の配列
$names = $provider->getNames();         // ロール名 => 翻訳済みの表示名

$provider->add('viewer', 'Viewer', ['read' => true]);
$provider->updateLabel('viewer', 'Site Viewer');
$provider->addCapability('viewer', 'edit_posts');
$provider->removeCapability('viewer', 'edit_posts');
$provider->remove('viewer');
```

## RoleManager のメソッド

| メソッド | 戻り値 | 説明 |
|---|---|---|
| `add(object\|string $roleClass)` | `void` | `#[AsRole]` を付けたクラスから定義を追加する |
| `addDefinition(RoleDefinition $definition)` | `void` | 定義を追加する |
| `all()` | `array<string, RoleDefinition>` | 追加した定義を返す |
| `synchronize()` | `void` | [WordPress のロールと同期する](README.md#ロールを同期する) |
| `unregister(string $roleName)` | `void` | [ロールを削除する](README.md#ロールを削除する) |

## コンポーネントごとの確認方法

`#[IsGranted]` を確認する方法は、コンポーネントによって異なります。

| コンポーネント | 確認方法 |
|---|---|
| Admin、Setting | `IsGrantedChecker::extractCapability()` で取得した権限をメニューの登録関数に渡し、WordPress が確認する |
| Ajax、Routing | ハンドラーの実行前に `IsGrantedChecker::check()` で確認する |
| Rest | `permission_callback` で、`IsGrantedChecker::isAllGranted()` を使用して確認する（`IsGrantedChecker` がない場合は `current_user_can()`） |
| DashboardWidget | `register()` で `IsGrantedChecker::isAllGranted()` を使用して確認し、権限がない場合はウィジェットを登録しない |

## 例外

`AccessDeniedException` は、権限の確認に失敗した場合にスローされます。Security コンポーネントの `AccessDeniedException` は、このクラスを継承しています。そのため、`WPPack\Component\Role\Exception\AccessDeniedException` を catch すると、両方を処理できます。

## クラス

名前空間は `WPPack\Component\Role` です。

| クラス | 説明 |
|---|---|
| `Attribute\AsRole` | ロールを定義するアトリビュート |
| `Attribute\IsGranted` | 必要な権限を指定するアトリビュート |
| `RoleDefinition` | ロールの定義 |
| `RoleManager` | ロールの登録、同期、削除 |
| `RoleProvider` | 現在のサイトのロールの読み書き |
| `Authorization\AuthorizationCheckerInterface` | 権限を確認する処理のインターフェース |
| `Authorization\IsGrantedChecker` | `#[IsGranted]` の取得と確認 |
| `Exception\AccessDeniedException` | 権限がない場合の例外 |
| `Exception\ExceptionInterface` | このコンポーネントの例外が実装するインターフェース |
