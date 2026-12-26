# Routing

[English](../../../components/routing/README.md) | 日本語

独自の URL にコントローラーを割り当てるコンポーネントです。`/products/{product_slug}` のようなパスを `#[Route]` で指定すると、WordPress のリライトルールが登録され、コントローラーが返したテンプレート、JSON、リダイレクトなどが送信されます。

```mermaid
flowchart LR
    url["URL"] --> rule["リライトルール"] --> controller["コントローラー"]
    controller --> template["テーマのテンプレート"]
    controller --> response["JSON、リダイレクト、ファイルなど"]
    controller -->|"null"| wp["WordPress の通常の処理"]
```

## 目的別の案内

| 目的 | ページ |
|---|---|
| 基本的な使い方を知る | このページの[最初のルートを作成する](#最初のルートを作成する) |
| パスのパラメータ、HTTP メソッド、末尾のスラッシュを指定する | [ルートの定義](routes.md) |
| ルート名から URL を生成する | [ルートの定義](routes.md#url-を生成する) |
| リクエストやログインユーザーを受け取る、権限を確認する | [コントローラー](controllers.md) |
| Twig などのテンプレートエンジンを使用する | [コントローラー](controllers.md#テンプレートエンジンを使用する) |
| テンプレート、JSON、リダイレクト、ファイルを返す | [レスポンスとエラー](responses.md) |
| 404 や 403 のエラーページを表示する | [レスポンスとエラー](responses.md#エラー) |
| REST API のエンドポイントを作成する | [Rest](../rest/README.md) |
| ルーティング関連のフックをアトリビュートで登録する | [Hook の Routing](../hook/routing.md) |
| 引数とメソッドを調べる | [リファレンス](reference.md) |

## インストール

```bash
composer require wppack/routing
```

## 最初のルートを作成する

`/products/foo` にアクセスしたときに、テーマのテンプレートを表示する例です。

### 1. コントローラーを定義する

```php
use WPPack\Component\Routing\Attribute\Route;
use WPPack\Component\Routing\Response\TemplateResponse;

#[Route('/products/{product_slug}', name: 'product_detail')]
class ShowProductController
{
    public function __invoke(string $productSlug): TemplateResponse
    {
        return new TemplateResponse(
            get_template_directory() . '/templates/single-product.php',
            ['product_slug' => $productSlug],
        );
    }
}
```

`{product_slug}` の値は、名前が一致する引数 `$productSlug` に渡されます。

### 2. テンプレートを作成する

コントローラーが渡した値は、`get_query_var()` で取得します。

```php
<?php
// templates/single-product.php
$slug = get_query_var('product_slug');
get_header();
?>
<h1><?= esc_html($slug) ?></h1>
<?php get_footer(); ?>
```

### 3. ルートを登録する

プラグインのメインファイルで登録します。

```php
use WPPack\Component\HttpFoundation\Request;
use WPPack\Component\Routing\RouteRegistry;

$registry = new RouteRegistry(Request::createFromGlobals());
$registry->register(new ShowProductController());

// プラグインの有効化時に、リライトルールを再生成する
register_activation_hook(__FILE__, static fn() => $registry->flush());
```

`RouteRegistry` には `Request` を渡してください。パラメータの受け渡し、HTTP メソッドの制限、末尾のスラッシュのリダイレクトに使用されます。

WordPress はリライトルールを保存しているため、ルートを追加または変更した後は再生成が必要です。`flush()` は `flush_rewrite_rules()` を呼び出します。リクエストのたびには呼び出さないでください。

## 1 つのクラスに複数のルートを定義する

`#[Route]` をメソッドに付けます。

```php
use WPPack\Component\HttpFoundation\Exception\NotFoundException;
use WPPack\Component\Routing\Attribute\Route;
use WPPack\Component\Routing\Response\TemplateResponse;

class ProductController
{
    public function __construct(
        private readonly ProductRepository $repository,
    ) {}

    #[Route('/products', name: 'product_list')]
    public function list(): TemplateResponse
    {
        return new TemplateResponse(
            get_template_directory() . '/templates/product-list.php',
            ['products' => $this->repository->findAll()],
        );
    }

    #[Route('/products/{product_slug}', name: 'product_detail')]
    public function show(string $productSlug): TemplateResponse
    {
        $product = $this->repository->findBySlug($productSlug);

        if ($product === null) {
            throw new NotFoundException('Product not found.'); // 404 ページを表示
        }

        return new TemplateResponse(
            get_template_directory() . '/templates/single-product.php',
            ['product' => $product],
        );
    }
}
```

## DI コンテナに登録する

```php
use WPPack\Component\DependencyInjection\ContainerBuilder;
use WPPack\Component\DependencyInjection\Reference;
use WPPack\Component\DependencyInjection\ServiceProviderInterface;
use WPPack\Component\HttpFoundation\Request;
use WPPack\Component\Routing\Generator\UrlGenerator;
use WPPack\Component\Routing\Generator\UrlGeneratorInterface;
use WPPack\Component\Routing\RouteRegistry;

final class RoutingServiceProvider implements ServiceProviderInterface
{
    public function register(ContainerBuilder $builder): void
    {
        $builder->register(RouteRegistry::class)
            ->addArgument(new Reference(Request::class));
        $builder->register(UrlGenerator::class)
            ->addArgument(new Reference(RouteRegistry::class));
        $builder->setAlias(UrlGeneratorInterface::class, UrlGenerator::class);

        $builder->register(ProductController::class)->autowire();
    }
}
```

`Request` は [Kernel コンポーネント](../kernel/README.md)がコンテナに登録します。コンテナのコンパイル後に、コントローラーを登録します。

```php
$registry = $container->get(RouteRegistry::class);
$registry->register($container->get(ProductController::class));
```

プラグインやテーマでは、コントローラーを `src/Routing/Controller/` に配置し、REST API のコントローラー（`src/Rest/Controller/`）と分けることを推奨します。詳細は、[プラグイン開発ガイド](../../guides/plugin-development.md)と[テーマ開発ガイド](../../guides/theme-development.md)を参照してください。
