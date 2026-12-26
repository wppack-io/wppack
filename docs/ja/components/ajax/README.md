# Ajax

[English](../../../components/ajax/README.md) | 日本語

WordPress の Admin Ajax（`admin-ajax.php`）のハンドラーを、アトリビュートを付けたメソッドとして作成するコンポーネントです。nonce の検証、権限の確認、レスポンスの送信は、アトリビュートと戻り値に従って自動で行われます。

> [!WARNING]
> Admin Ajax はレガシーな仕組みです。新規の開発では、[REST API](../rest/README.md) と [`@wordpress/api-fetch`](https://developer.wordpress.org/block-editor/reference-guides/packages/packages-api-fetch/) を推奨します。このコンポーネントは、既存の Ajax ハンドラーの保守や、`admin-ajax.php` に依存するサードパーティプラグインとの統合など、REST API では対応しにくい場合に使用してください。

## 目的別の案内

| 目的 | ページ |
|---|---|
| ハンドラーを作成し、JavaScript から呼び出す | このページの[最初のハンドラーを作成する](#最初のハンドラーを作成する) |
| ログインユーザーだけに許可する、nonce と権限を確認する | このページの[アクセスを制限する](#アクセスを制限する) |
| リクエストやログインユーザーを受け取る | このページの[引数を受け取る](#引数を受け取る) |
| 成功またはエラーのレスポンスを返す | このページの[レスポンスを返す](#レスポンスを返す) |
| DI コンテナに登録する | このページの [DI コンテナに登録する](#di-コンテナに登録する) |
| Ajax 関連のフックをアトリビュートで登録する | [Hook の Ajax](../hook/ajax.md) |
| 処理の順序、クラスとメソッドを調べる | [リファレンス](reference.md) |

## インストール

```bash
composer require wppack/ajax
```

## 最初のハンドラーを作成する

### 1. ハンドラーを定義する

public メソッドに `#[Ajax]` を付け、`JsonResponse` を返します。

```php
use WPPack\Component\Ajax\Attribute\Ajax;
use WPPack\Component\HttpFoundation\JsonResponse;
use WPPack\Component\HttpFoundation\Request;

class ProductController
{
    #[Ajax(action: 'search_products', checkReferer: 'search_products_nonce')]
    public function search(Request $request): JsonResponse
    {
        $query = sanitize_text_field($request->post->getString('query'));
        $products = get_posts(['s' => $query, 'post_type' => 'product']);

        return new JsonResponse(array_map(static fn(\WP_Post $post): array => [
            'id' => $post->ID,
            'title' => $post->post_title,
        ], $products));
    }
}
```

### 2. 登録する

```php
use WPPack\Component\Ajax\AjaxHandlerRegistry;

add_action('init', static function (): void {
    $registry = new AjaxHandlerRegistry();
    $registry->register(new ProductController());
});
```

### 3. JavaScript から呼び出す

次の例では、`wp_create_nonce('search_products_nonce')` で作成した値が `wppackAjax.nonce` に設定されているものとします。

```javascript
const formData = new FormData();
formData.append('action', 'search_products');
formData.append('_ajax_nonce', wppackAjax.nonce);
formData.append('query', 'laptop');

const response = await fetch(ajaxurl, {
    method: 'POST',
    body: formData,
});
const result = await response.json();

if (result.success) {
    console.log(result.data);
}
```

jQuery を使用する場合の例です。

```javascript
jQuery.post(ajaxurl, {
    action: 'search_products',
    _ajax_nonce: wppackAjax.nonce,
    query: 'laptop',
}, function (response) {
    if (response.success) {
        console.log(response.data);
    }
});
```

## アクセスを制限する

`#[Ajax]` と `#[IsGranted]` で、次の 3 つを確認できます。

| 確認する内容 | 指定方法 |
|---|---|
| ログインしているか | `#[Ajax]` の `access` |
| nonce が正しいか | `#[Ajax]` の `checkReferer` |
| 権限があるか | `#[IsGranted]` |

```php
use WPPack\Component\Ajax\Access;
use WPPack\Component\Ajax\Attribute\Ajax;
use WPPack\Component\HttpFoundation\JsonResponse;
use WPPack\Component\HttpFoundation\Request;
use WPPack\Component\Role\Attribute\IsGranted;

class ProductController
{
    #[Ajax(
        action: 'delete_product',
        access: Access::Authenticated,
        checkReferer: 'delete_product_nonce',
    )]
    #[IsGranted('delete_posts')]
    public function delete(Request $request): JsonResponse
    {
        wp_delete_post($request->post->getInt('product_id'));

        return new JsonResponse(['deleted' => true]);
    }
}
```

### ログインの状態

| `access` | 対象 |
|---|---|
| `Access::Public` | すべてのユーザー（デフォルト） |
| `Access::Authenticated` | ログインユーザーのみ |
| `Access::Guest` | 未ログインユーザーのみ |

### nonce

`checkReferer` には、nonce のアクション名を指定します。ハンドラーの実行前に `check_ajax_referer()` が呼び出され、リクエストの `_ajax_nonce` または `_wpnonce` パラメータが検証されます。指定しない場合は検証されません。

nonce のアクション名は、Ajax のアクション名と一致する必要はありません。複数のハンドラーで同じ名前を使用できます。

### 権限

`#[IsGranted]` は [Role コンポーネント](../role/README.md)のアトリビュートです。クラスとメソッドのどちらにも付けられます。ハンドラーの実行前に権限が確認され、権限がない場合は 403 のエラーが返されます。

### 推奨する組み合わせ

| 用途 | `access` | `#[IsGranted]` | `checkReferer` |
|---|---|---|---|
| 公開検索 | `Public` | - | - |
| ログインユーザーのデータの取得 | `Authenticated` | - | - |
| データの変更 | `Authenticated` | `edit_posts` | 推奨 |
| データの削除 | `Authenticated` | `delete_posts` | 必須 |
| 管理者専用の操作 | `Authenticated` | `manage_options` | 必須 |

## 引数を受け取る

ハンドラーのメソッドは、次の引数を受け取れます。順序は任意です。

| 引数 | 渡される値 |
|---|---|
| `Request` 型の引数 | 現在のリクエスト（[HttpFoundation](../http-foundation/README.md)） |
| `#[CurrentUser]` を付けた `\WP_User` 型の引数 | 現在のユーザー |

```php
use WPPack\Component\Ajax\Access;
use WPPack\Component\Ajax\Attribute\Ajax;
use WPPack\Component\HttpFoundation\JsonResponse;
use WPPack\Component\HttpFoundation\Request;
use WPPack\Component\Security\Attribute\CurrentUser;

class ProfileController
{
    #[Ajax(action: 'update_profile', access: Access::Authenticated, checkReferer: 'update_profile_nonce')]
    public function update(Request $request, #[CurrentUser] \WP_User $user): JsonResponse
    {
        wp_update_user([
            'ID' => $user->ID,
            'display_name' => $request->post->getString('name'),
        ]);

        return new JsonResponse(['updated' => true]);
    }
}
```

## レスポンスを返す

`JsonResponse` を返すと、ステータスコードに応じて次の関数で送信されます。`JsonResponse` の `headers` は送信されません。

| ステータスコード | 送信する関数 |
|---|---|
| 400 未満 | `wp_send_json_success()` |
| 400 以上 | `wp_send_json_error()` |

```php
return new JsonResponse(['key' => 'value']);             // 200, {"success": true, "data": {"key": "value"}}
return new JsonResponse(['error' => 'Not found'], 404);  // 404, {"success": false, "data": {"error": "Not found"}}
```

### 例外でエラーを返す

ハンドラーで [HttpFoundation の HTTP 例外](../http-foundation/responses.md#http-例外)をスローすると、`wp_send_json_error()` で送信されます。

```php
use WPPack\Component\HttpFoundation\Exception\NotFoundException;

throw new NotFoundException('Product not found.');
// 404, {"success": false, "data": "Product not found."}
```

ステータスコードが 500 以上の場合、メッセージは `An internal error occurred.` に置き換えられます。HTTP 例外と `AccessDeniedException` 以外の例外は変換されません。

## ハンドラー内で権限を確認する

`AbstractAjaxController` を継承すると、`isGranted()`、`denyAccessUnlessGranted()`、`getUser()` などのメソッドを使用できます。[Security コンポーネント](../security/README.md)の Voter を使用する認可など、`#[IsGranted]` だけでは表せない確認に使用します。

```php
use WPPack\Component\Ajax\AbstractAjaxController;
use WPPack\Component\Ajax\Access;
use WPPack\Component\Ajax\Attribute\Ajax;
use WPPack\Component\HttpFoundation\JsonResponse;
use WPPack\Component\HttpFoundation\Request;

class ProductController extends AbstractAjaxController
{
    #[Ajax(action: 'delete_product', access: Access::Authenticated, checkReferer: 'delete_product_nonce')]
    public function delete(Request $request): JsonResponse
    {
        $productId = $request->post->getInt('product_id');
        $this->denyAccessUnlessGranted('delete_post', $productId);

        wp_delete_post($productId);

        return $this->json(['deleted' => true]);
    }
}
```

`denyAccessUnlessGranted()` は、権限がない場合に `AccessDeniedException` をスローします。この例外は 403 のエラーとして送信されます。

使用するには、`AjaxHandlerRegistry` に `Security` を渡します。渡した場合は、`#[IsGranted]` の判定にも Voter が使用されます。

```php
use WPPack\Component\Ajax\AjaxHandlerRegistry;

$registry = new AjaxHandlerRegistry(security: $security);
$registry->register(new ProductController());
```

> [!WARNING]
> `Security` を渡していない場合、`getUser()`、`isGranted()`、`denyAccessUnlessGranted()` は `LogicException` をスローします。

## DI コンテナに登録する

```php
use WPPack\Component\Ajax\AjaxHandlerRegistry;
use WPPack\Component\DependencyInjection\ContainerBuilder;
use WPPack\Component\DependencyInjection\Reference;
use WPPack\Component\DependencyInjection\ServiceProviderInterface;
use WPPack\Component\HttpFoundation\Request;

final class AjaxServiceProvider implements ServiceProviderInterface
{
    public function register(ContainerBuilder $builder): void
    {
        $builder->register(AjaxHandlerRegistry::class)
            ->addArgument(new Reference(Request::class));
        $builder->register(ProductController::class);
    }
}
```

`Request` は [Kernel コンポーネント](../kernel/README.md)がコンテナに登録します。コンテナのコンパイル後に、ハンドラーを登録します。

```php
$registry = $container->get(AjaxHandlerRegistry::class);
$registry->register($container->get(ProductController::class));
```

プラグインやテーマでは、ハンドラーのクラスを `src/Ajax/Handler/` に配置することを推奨します。詳細は、[プラグイン開発ガイド](../../guides/plugin-development.md)と[テーマ開発ガイド](../../guides/theme-development.md)を参照してください。
