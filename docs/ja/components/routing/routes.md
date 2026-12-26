# ルートの定義

[English](../../../components/routing/routes.md) | 日本語

パス、パラメータ、HTTP メソッドの指定方法と、URL の生成方法を説明します。`#[Route]` の引数の一覧は[リファレンス](reference.md#route)を参照してください。

## パスのパラメータ

パスの `{param}` は、スラッシュを含まない 1 文字以上の文字列に一致します。形式を限定するには、`requirements` に正規表現を指定します。

```php
use WPPack\Component\Routing\Attribute\Route;
use WPPack\Component\Routing\Response\TemplateResponse;

#[Route(
    '/events/{event_year}/{event_month}',
    name: 'event_archive',
    requirements: ['event_year' => '\d{4}', 'event_month' => '\d{2}'],
)]
class EventArchiveController
{
    public function __invoke(string $eventYear, string $eventMonth): TemplateResponse
    {
        return new TemplateResponse(
            get_template_directory() . '/templates/event-archive.php',
            ['event_year' => (int) $eventYear, 'event_month' => (int) $eventMonth],
        );
    }
}
```

### パラメータの名前

`{param}` の名前は、WordPress のクエリ変数の名前になります。`/events/{event_year}` と `/events/{event_year}/{event_slug}` のように、異なるルートで同じ名前を使用できます。

ルートは、WordPress がリクエストの URL をそのルートのリライトルールに一致させた場合にだけ実行されます。別の URL に `?event_year=2024` のようなクエリ文字列を付けても、実行されません。

`year`、`name`、`p` など、WordPress 標準のクエリ変数の名前も使用できます。ただし、WordPress はその値をメインクエリにも使用します。たとえば `/events/{year}` では、メインクエリがその年のアーカイブになります。これを避けるには、独自の名前を使用してください。

## クエリ変数を追加する

`vars` には、ルートに固定で追加する WordPress のクエリ変数を指定します。メインクエリの投稿タイプを指定する場合などに使用します。

```php
#[Route('/events/{event_year}', name: 'event_by_year', vars: ['post_type' => 'event'])]
```

## HTTP メソッドを限定する

`methods` に、対象の HTTP メソッドを大文字で指定します。一致しないリクエストは、WordPress の通常の処理に進みます。

```php
#[Route('/contact/send', name: 'contact_send', methods: ['POST'])]
```

## 末尾のスラッシュ

`path` の末尾の `/` の有無が、正規の URL の形になります。`GET` と `HEAD` のリクエストが正規の形と異なる場合は、301 でリダイレクトされます。

| `path` | リクエスト | リダイレクト先 |
|---|---|---|
| `/products/{product_slug}` | `/products/foo/` | `/products/foo` |
| `/products/{product_slug}/` | `/products/foo` | `/products/foo/` |

## アトリビュートを使用せずに登録する

設定値を使用するなど、パスが実行時に決まる場合は、`addRoute()` で登録します。

```php
$registry->addRoute(
    path: '/login/callback',
    controller: $controller,
    action: 'callback', // デフォルトは __invoke
    name: 'login_callback',
    methods: ['GET'],
);
```

## URL を生成する

`UrlGenerator` は、ルート名とパラメータから URL を生成します。

```php
use WPPack\Component\Routing\Generator\UrlGenerator;

$generator = new UrlGenerator($registry);

$generator->generate('product_detail', ['product_slug' => 'foo']);
// /products/foo

$generator->generate('event_archive', ['event_year' => 2024, 'event_month' => '03']);
// /events/2024/03
```

戻り値は `/` で始まるパスです。パラメータの値は URL エンコードされません。スキームとホストを含む URL が必要な場合や、WordPress をサブディレクトリで運用している場合は、`home_url($generator->generate(...))` のように使用します。

ルートが存在しない場合は `RouteNotFoundException`、パラメータが不足している場合は `MissingParametersException` がスローされます。

[DI コンテナに登録](README.md#di-コンテナに登録する)すると、`UrlGeneratorInterface` として注入できます。

```php
use WPPack\Component\HttpFoundation\RedirectResponse;
use WPPack\Component\Routing\Attribute\Route;
use WPPack\Component\Routing\Generator\UrlGeneratorInterface;

#[Route('/items/{item_slug}', name: 'old_product_detail')]
class RedirectProductController
{
    public function __construct(
        private readonly UrlGeneratorInterface $urlGenerator,
    ) {}

    public function __invoke(string $itemSlug): RedirectResponse
    {
        return new RedirectResponse(
            $this->urlGenerator->generate('product_detail', ['product_slug' => $itemSlug]),
            301,
        );
    }
}
```

## リライトタグを登録する

`#[RewriteTag]` は、WordPress のリライトタグを登録します。`{param}` だけを使用する場合は不要です。WordPress のパーマリンク構造でも同じタグを使用する場合に指定します。クラスに付けたタグは、すべてのルートで登録されます。

```php
use WPPack\Component\Routing\Attribute\RewriteTag;
use WPPack\Component\Routing\Attribute\Route;
use WPPack\Component\Routing\Response\TemplateResponse;

#[RewriteTag('%event_year%', '(\d{4})')]
class EventController
{
    #[RewriteTag('%event_slug%', '([^/]+)')]
    #[Route('/events/{event_year}/{event_slug}', name: 'event_detail', requirements: ['event_year' => '\d{4}'])]
    public function show(string $eventYear, string $eventSlug): TemplateResponse
    {
        return new TemplateResponse(
            get_template_directory() . '/templates/single-event.php',
            ['event_year' => (int) $eventYear, 'event_slug' => $eventSlug],
        );
    }
}
```
