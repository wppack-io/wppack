# コントローラー

[English](../../../components/routing/controllers.md) | 日本語

コントローラーの引数、補助メソッド、権限の確認、テンプレートエンジンの使用方法を説明します。

コントローラーに必要な基底クラスはありません。通常のクラスとして作成し、コンストラクターでサービスを受け取れます。

## 引数を受け取る

パスのパラメータは、名前で対応付けられます。引数名のキャメルケースは、スネークケースに変換されます（`$productSlug` → `product_slug`）。値は文字列です。

`Request` やログインユーザーを受け取るには、`RouteRegistry` に [`ArgumentResolver`](../http-foundation/argument-resolver.md) を渡します。

```php
use WPPack\Component\HttpFoundation\ArgumentResolver;
use WPPack\Component\HttpFoundation\Request;
use WPPack\Component\HttpFoundation\RequestValueResolver;
use WPPack\Component\Routing\RouteRegistry;
use WPPack\Component\Security\Security;
use WPPack\Component\Security\ValueResolver\CurrentUserValueResolver;

$request = Request::createFromGlobals();
$security = $container->get(Security::class);

$registry = new RouteRegistry(
    $request,
    $security,
    argumentResolver: new ArgumentResolver([
        new RequestValueResolver($request),
        new CurrentUserValueResolver($security),
    ]),
);
```

```php
use WPPack\Component\HttpFoundation\Request;
use WPPack\Component\Role\Attribute\IsGranted;
use WPPack\Component\Routing\Attribute\Route;
use WPPack\Component\Routing\Response\TemplateResponse;
use WPPack\Component\Security\Attribute\CurrentUser;

class DashboardController
{
    #[Route('/dashboard/{dashboard_page}', name: 'dashboard')]
    #[IsGranted('read')]
    public function index(
        Request $request,
        #[CurrentUser] \WP_User $user,
        string $dashboardPage,
    ): TemplateResponse {
        return new TemplateResponse(
            get_template_directory() . '/templates/dashboard.php',
            [
                'user' => $user,
                'page' => $dashboardPage,
                'tab' => $request->query->getString('tab'),
            ],
        );
    }
}
```

パスのパラメータは、`$request->attributes->get('dashboard_page')` でも取得できます。

## 権限を確認する

`#[IsGranted]`（[Role コンポーネント](../role/README.md)）をクラスまたはメソッドに付けると、コントローラーの実行前に権限が確認されます。クラスとメソッドの両方に付けた場合は、すべてを満たす必要があります。

```php
use WPPack\Component\Role\Attribute\IsGranted;
use WPPack\Component\Routing\Attribute\Route;
use WPPack\Component\Routing\Response\TemplateResponse;

#[Route('/reports/{report_id}', name: 'report_detail')]
#[IsGranted('edit_posts')]
class ShowReportController
{
    public function __invoke(string $reportId): TemplateResponse
    {
        return new TemplateResponse(
            get_template_directory() . '/templates/report.php',
            ['report_id' => (int) $reportId],
        );
    }
}
```

`RouteRegistry` に `Security` を渡した場合は、[Security コンポーネント](../security/README.md)（Voter を含む）で判定されます。渡さない場合は、`current_user_can()` で判定されます。

権限がない場合は、403 の[エラー](responses.md#エラー)として処理されます。

## AbstractController

`AbstractController` を継承すると、レスポンスの作成や権限の確認に使用する補助メソッドを使用できます。継承は任意です。

```php
use WPPack\Component\HttpFoundation\BinaryFileResponse;
use WPPack\Component\HttpFoundation\JsonResponse;
use WPPack\Component\Routing\AbstractController;
use WPPack\Component\Routing\Attribute\Route;
use WPPack\Component\Routing\Response\TemplateResponse;

class EventController extends AbstractController
{
    public function __construct(
        private readonly EventRepository $repository,
    ) {}

    #[Route('/events', name: 'event_list')]
    public function list(): TemplateResponse
    {
        return $this->renderTemplate(
            get_template_directory() . '/templates/event-list.php',
            ['events' => $this->repository->findAll()],
            headers: ['Cache-Control' => 'public, max-age=3600'],
        );
    }

    #[Route('/api/events', name: 'event_api')]
    public function api(): JsonResponse
    {
        return $this->json(['events' => $this->repository->findAll()]);
    }

    #[Route('/events/export', name: 'event_export')]
    public function export(): BinaryFileResponse
    {
        $this->denyAccessUnlessGranted('export');

        return $this->file($this->repository->createCsv(), 'events.csv');
    }
}
```

`getUser()`、`isGranted()`、`denyAccessUnlessGranted()` を使用するには、`RouteRegistry` に `Security` を渡します。`denyAccessUnlessGranted()` は、権限がない場合に `AccessDeniedException` をスローし、403 のエラーとして処理されます。

すべてのメソッドは、[リファレンス](reference.md#abstractcontroller)を参照してください。

## テンプレートエンジンを使用する

`RouteRegistry` に [Templating コンポーネント](../templating/README.md)の `TemplateRendererInterface` を渡すと、`AbstractController` の `render()` と `renderView()` で、Twig などのテンプレートを使用できます。

```php
use WPPack\Component\HttpFoundation\Response;
use WPPack\Component\Routing\AbstractController;
use WPPack\Component\Routing\Attribute\Route;

class ProductController extends AbstractController
{
    public function __construct(
        private readonly ProductRepository $repository,
    ) {}

    #[Route('/products/{product_slug}', name: 'product_detail')]
    public function show(string $productSlug): Response
    {
        return $this->render('product/show.html.twig', [
            'product' => $this->repository->findBySlug($productSlug),
        ]);
    }
}
```

```php
use WPPack\Component\HttpFoundation\Request;
use WPPack\Component\Routing\RouteRegistry;
use WPPack\Component\Templating\TemplateRendererInterface;

$registry = new RouteRegistry(
    Request::createFromGlobals(),
    renderer: $container->get(TemplateRendererInterface::class),
);
$registry->register($container->get(ProductController::class));
```

`render()` は HTML を含む `Response` を、`renderView()` は HTML の文字列を返します。
