# Rest

[English](../../../components/rest/README.md) | 日本語

WordPress REST API のエンドポイントを、コントローラーのクラスとして作成するコンポーネントです。ルートは `#[RestRoute]` で指定します。リクエストのパラメータの型とデフォルト値は、メソッドの引数の定義から WordPress に登録されます。

## 目的別の案内

| 目的 | ページ |
|---|---|
| 基本的な使い方を知る | このページの[最初のエンドポイントを作成する](#最初のエンドポイントを作成する) |
| ルートと HTTP メソッドを指定する | [コントローラー](controllers.md#ルートを定義する) |
| パラメータを検証する | [コントローラー](controllers.md#パラメータを検証する) |
| アクセスを制限する | [コントローラー](controllers.md#アクセスを制限する) |
| JSON、CSV、ファイル、エラーを返す | [レスポンスとエラー](responses.md) |
| コントローラーを自動で登録する | このページの [DI コンテナに登録する](#di-コンテナに登録する) |
| エンドポイントの URL を生成する | このページの [URL を生成する](#url-を生成する) |
| REST API 関連のフックをアトリビュートで登録する | [Hook の Rest](../hook/rest.md) |
| 引数とメソッドを調べる | [リファレンス](reference.md) |

## インストール

```bash
composer require wppack/rest
```

## 最初のエンドポイントを作成する

### 1. コントローラーを定義する

クラスの `#[RestRoute]` に共通のパスと名前空間を、メソッドの `#[RestRoute]` に続きのパスと HTTP メソッドを指定します。

```php
use WPPack\Component\HttpFoundation\Exception\NotFoundException;
use WPPack\Component\HttpFoundation\JsonResponse;
use WPPack\Component\Rest\AbstractRestController;
use WPPack\Component\Rest\Attribute\Param;
use WPPack\Component\Rest\Attribute\Permission;
use WPPack\Component\Rest\Attribute\RestRoute;
use WPPack\Component\Rest\HttpMethod;
use WPPack\Component\Role\Attribute\IsGranted;

#[RestRoute('/products', namespace: 'my-plugin/v1')]
#[Permission(public: true)]
class ProductController extends AbstractRestController
{
    // GET /wp-json/my-plugin/v1/products?per_page=10&page=1
    #[RestRoute(methods: HttpMethod::GET, name: 'product_list')]
    public function list(
        #[Param(minimum: 1, maximum: 100)] int $perPage = 10,
        #[Param(minimum: 1)] int $page = 1,
    ): array {
        return ['data' => get_posts([
            'post_type' => 'product',
            'posts_per_page' => $perPage,
            'paged' => $page,
        ])];
    }

    // GET /wp-json/my-plugin/v1/products/42
    #[RestRoute('/{id}', methods: HttpMethod::GET, name: 'product_show', requirements: ['id' => '\d+'])]
    public function show(int $id): JsonResponse
    {
        $product = get_post($id);

        if ($product === null || $product->post_type !== 'product') {
            throw new NotFoundException('Product not found.');
        }

        return $this->json(['id' => $product->ID, 'title' => $product->post_title]);
    }

    // POST /wp-json/my-plugin/v1/products
    #[RestRoute(methods: HttpMethod::POST)]
    #[IsGranted('edit_posts')]
    public function create(#[Param(minLength: 3)] string $title): JsonResponse
    {
        $id = wp_insert_post(['post_title' => $title, 'post_type' => 'product']);

        return $this->created(['id' => $id]);
    }
}
```

`AbstractRestController` は `json()`、`created()` などの補助メソッドを提供します。継承は任意です。

### 2. 登録する

`rest_api_init` フックより前に登録します。

```php
use WPPack\Component\HttpFoundation\Request;
use WPPack\Component\Rest\RestRegistry;

add_action('init', static function (): void {
    $registry = new RestRegistry(Request::createFromGlobals());
    $registry->register(new ProductController());
});
```

## DI コンテナに登録する

`RestServiceProvider` は `RestRegistry` と `RestUrlGenerator` を登録します。`RegisterRestControllersPass` を追加すると、`#[RestRoute]` を付けたクラスのサービスと、`rest.controller` タグを付けたサービスが、`RestRegistry` に自動で渡されます。

```php
use WPPack\Component\Rest\DependencyInjection\RegisterRestControllersPass;
use WPPack\Component\Rest\DependencyInjection\RestServiceProvider;
use WPPack\Component\Rest\RestRegistry;

$builder->addServiceProvider(new RestServiceProvider());
$builder->addCompilerPass(new RegisterRestControllersPass());
$builder->register(ProductController::class);

$container = $builder->compile();

// RestRegistry を取得すると、コントローラーが登録される
$container->get(RestRegistry::class);
```

コンテナの `Request` サービスが使用されます。`Request` は [Kernel コンポーネント](../kernel/README.md)が登録します。

[Security コンポーネント](../security/README.md)の `Security` がコンテナに登録されている場合は、`Security` と `IsGrantedChecker` も渡されます。`RestServiceProvider` は、`Security` を登録した後に追加してください。

プラグインやテーマでは、コントローラーを `src/Rest/Controller/` に配置することを推奨します。詳細は、[プラグイン開発ガイド](../../guides/plugin-development.md)と[テーマ開発ガイド](../../guides/theme-development.md)を参照してください。

## URL を生成する

`RestUrlGenerator` は、ルート名とパラメータから URL を生成します。JavaScript に URL を渡す場合などに使用します。

```php
use WPPack\Component\Rest\RestUrlGenerator;

$restUrl = new RestUrlGenerator($registry);

$restUrl->generate('product_show', ['id' => 42]);
// https://example.com/wp-json/my-plugin/v1/products/42

// ルート名を使用しない場合
$restUrl->url('my-plugin/v1/products');
// https://example.com/wp-json/my-plugin/v1/products

$restUrl->prefix();
// wp-json
```

ルートが存在しない場合は `RouteNotFoundException`、パラメータが不足している場合は `MissingParametersException` がスローされます。
