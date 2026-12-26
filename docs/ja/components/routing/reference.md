# Routing リファレンス

[English](../../../components/routing/reference.md) | 日本語

アトリビュート、クラス、メソッドの一覧です。使い方は [Routing](README.md) を参照してください。

## `#[Route]`

`WPPack\Component\Routing\Attribute\Route`

`__invoke()` を持つクラス、または public メソッドに付けます。

| パラメータ | 型 | デフォルト | 説明 |
|---|---|---|---|
| `path` | `string` | （必須） | URL のパス（例: `/products/{product_slug}`） |
| `name` | `string` | `''` | ルート名。URL の生成とルートの取得に使用 |
| `requirements` | `array<string, string>` | `[]` | パラメータの正規表現 |
| `vars` | `array<string, string>` | `[]` | 固定のクエリ変数 |
| `position` | `RoutePosition` | `RoutePosition::Top` | リライトルールの位置。`Top` は既存のルールより優先、`Bottom` は後 |
| `methods` | `list<string>` | `[]` | 対象の HTTP メソッド（大文字）。空の場合はすべて |

## `#[RewriteTag]`

`WPPack\Component\Routing\Attribute\RewriteTag`

クラスまたはメソッドに付けます。複数付けられます。

| パラメータ | 型 | 説明 |
|---|---|---|
| `tag` | `string` | タグ（例: `%event_year%`） |
| `regex` | `string` | 正規表現（例: `(\d{4})`） |

## リライトルールへの変換

`#[Route]` は、次のリライトルールに変換されます。

```
path: '/products/{product_slug}'
→ regex: ^products/(?P<product_slug>[^/]+)/?$
→ query: index.php?product_slug=$matches[1]

path: '/events/{event_year}/{event_month}'
requirements: ['event_year' => '\d{4}', 'event_month' => '\d{2}']
→ regex: ^events/(?P<event_year>\d{4})/(?P<event_month>\d{2})/?$
→ query: index.php?event_year=$matches[1]&event_month=$matches[2]

path: '/events/{event_year}'
vars: ['post_type' => 'event']
→ regex: ^events/(?P<event_year>[^/]+)/?$
→ query: index.php?post_type=event&event_year=$matches[1]

path: '/products'
name: 'product_list'
→ regex: ^products/?$
→ query: index.php?_route_product_list=1
```

## RouteRegistry

`WPPack\Component\Routing\RouteRegistry`

### コンストラクター

引数はすべて省略できます。

| パラメータ | 型 | 用途 |
|---|---|---|
| `request` | `?Request` | パスのパラメータの受け渡し、`methods` の判定、末尾のスラッシュのリダイレクト。省略した場合、パスのパラメータは `null` になる |
| `security` | `?Security` | `AbstractController` の権限のメソッド、`#[IsGranted]` の判定 |
| `renderer` | `?TemplateRendererInterface` | `render()` と `renderView()` |
| `isGrantedChecker` | `?IsGrantedChecker` | `#[IsGranted]` の判定方法の変更 |
| `argumentResolver` | `?ArgumentResolver` | `Request`、`#[CurrentUser]` などの引数 |
| `optionManager` | `?OptionManager` | `invalidate()`（`wppack/option`） |

### メソッド

| メソッド | 戻り値 | 説明 |
|---|---|---|
| `register(object $controller)` | `void` | `#[Route]` を付けたコントローラーを登録 |
| `addRoute(string $path, object $controller, ...)` | `void` | [アトリビュートを使用せずに登録](routes.md#アトリビュートを使用せずに登録する) |
| `has(string $name)` | `bool` | ルートの有無 |
| `get(string $name)` | `RouteEntry` | ルートを取得。存在しない場合は `RouteNotFoundException` |
| `all()` | `array<string, RouteEntry>` | すべてのルート |
| `flush()` | `void` | `flush_rewrite_rules()` でリライトルールを再生成 |
| `invalidate()` | `void` | 保存されたリライトルールを削除。次に必要になったときに WordPress が再生成する。`optionManager` がない場合は `LogicException` |
| `RouteRegistry::invalidateNetwork()` | `void` | ネットワークのすべてのサイト（シングルサイトではそのサイト）の、保存されたリライトルールを削除する静的メソッド |

## AbstractController

`WPPack\Component\Routing\AbstractController`

| メソッド | 戻り値 | 説明 |
|---|---|---|
| `renderTemplate($template, $context, $statusCode, $headers)` | `TemplateResponse` | PHP テンプレート |
| `renderBlockTemplate($slug, $context, $statusCode, $headers)` | `BlockTemplateResponse` | ブロックテンプレート |
| `render($view, $parameters, $statusCode, $headers)` | `Response` | テンプレートエンジンで作成した HTML |
| `renderView($view, $parameters)` | `string` | テンプレートエンジンで作成した HTML の文字列 |
| `json($data, $statusCode, $headers)` | `JsonResponse` | JSON |
| `redirect($url, $statusCode, $safe, $headers)` | `RedirectResponse` | リダイレクト |
| `file($path, $filename, $disposition, $headers)` | `BinaryFileResponse` | ファイル |
| `getUser()` | `?\WP_User` | 現在のユーザーを取得 |
| `getUserId()` | `int` | 現在のユーザーの ID を取得。未ログインの場合は `0` |
| `isGranted($attribute, $subject)` | `bool` | 権限を確認 |
| `denyAccessUnlessGranted($attribute, $subject, $message)` | `void` | 権限がない場合に `AccessDeniedException` をスロー |
