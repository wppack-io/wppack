# Controllers

English | [日本語](../../ja/components/routing/controllers.md)

The parameters of controllers, the helper methods, permission checks and template engines.

Controllers need no base class. They are ordinary classes whose constructor can receive services.

## Receiving arguments

Path parameters are matched by name. A camelCase parameter name is converted to snake_case (`$productSlug` → `product_slug`). The values are strings.

To receive the `Request` or the logged-in user, pass an [`ArgumentResolver`](../http-foundation/argument-resolver.md) to `RouteRegistry`.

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

Path parameters are also available with `$request->attributes->get('dashboard_page')`.

## Checking permissions

With `#[IsGranted]` ([Role component](../role/README.md)) on a class or method, the permission is checked before the controller runs. If it is on both the class and the method, all of them must pass.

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

If you pass `Security` to `RouteRegistry`, the [Security component](../security/README.md), including its voters, decides. Otherwise `current_user_can()` decides.

Without the permission, the request is handled as a 403 [error](responses.md#errors).

## AbstractController

A class that extends `AbstractController` can use helper methods for creating responses and checking permissions. Extending it is optional.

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

`getUser()`, `isGranted()` and `denyAccessUnlessGranted()` need `Security` in `RouteRegistry`. Without the permission, `denyAccessUnlessGranted()` throws an `AccessDeniedException`, which is handled as a 403 error.

For all methods, see the [reference](reference.md#abstractcontroller).

## Using a template engine

With a `TemplateRendererInterface` of the [Templating component](../templating/README.md) in `RouteRegistry`, `render()` and `renderView()` of `AbstractController` can use templates such as Twig.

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

`render()` returns a `Response` with the HTML, and `renderView()` returns the HTML string.
