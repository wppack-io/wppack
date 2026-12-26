# Rest リファレンス

[English](../../../components/rest/reference.md) | 日本語

アトリビュート、クラス、メソッドの一覧です。使い方は [Rest](README.md) を参照してください。

## `#[RestRoute]`

`WPPack\Component\Rest\Attribute\RestRoute`

| パラメータ | 説明 | クラス | メソッド |
|---|---|---|---|
| `route` | パス（第 1 引数） | 共通のパス | 続きのパス |
| `methods` | HTTP メソッド。`HttpMethod`、文字列、またはその配列 | `__invoke()` を使用する場合 | 必須 |
| `namespace` | REST API の名前空間 | 必須 | - |
| `name` | ルート名 | `__invoke()` を使用する場合 | 任意 |
| `requirements` | パラメータの正規表現 | 任意 | 任意 |

## `#[Param]`

`WPPack\Component\Rest\Attribute\Param`

メソッドの引数に付けます。

| パラメータ | 型 | 説明 |
|---|---|---|
| `description` | `?string` | 説明 |
| `enum` | `?array` | 許可する値 |
| `minimum`, `maximum` | `?int` | 数値の範囲 |
| `minLength`, `maxLength` | `?int` | 文字列の長さの範囲 |
| `pattern` | `?string` | 正規表現 |
| `format` | `?string` | 形式（`email`、`date-time`、`uri` など） |
| `items` | `?string` | 配列の要素の型 |
| `validate` | `?string` | 検証を行うメソッドの名前 |
| `sanitize` | `?string` | 値を変換するメソッドの名前 |

## `#[Permission]`

`WPPack\Component\Rest\Attribute\Permission`

クラスまたはメソッドに付けます。`callback` か `public: true` のどちらかが必要です。

| パラメータ | 型 | デフォルト | 説明 |
|---|---|---|---|
| `callback` | `?string` | `null` | アクセスの可否を返すメソッドの名前 |
| `public` | `bool` | `false` | すべてのユーザーに許可する |

## RestRegistry

`WPPack\Component\Rest\RestRegistry`

### コンストラクター

| パラメータ | 型 | 説明 |
|---|---|---|
| `request` | `Request` | 必須。コントローラーに渡すリクエスト |
| `security` | `?Security` | `#[CurrentUser]` と、`AbstractRestController` の権限のメソッドで使用 |
| `isGrantedChecker` | `?IsGrantedChecker` | `#[IsGranted]` の判定に使用。省略した場合は `current_user_can()` |

### メソッド

| メソッド | 戻り値 | 説明 |
|---|---|---|
| `register(object $controller)` | `void` | コントローラーを登録 |
| `has(string $name)` | `bool` | ルート名の有無 |
| `get(string $name)` | `RestEntry` | ルートを取得。存在しない場合は `RouteNotFoundException` |
| `all()` | `list<RestEntry>` | すべてのルート |

## RestUrlGenerator

`WPPack\Component\Rest\RestUrlGenerator`

| メソッド | 戻り値 | 説明 |
|---|---|---|
| `generate(string $name, array $parameters = [])` | `string` | ルート名から URL を生成 |
| `url(string $path = '')` | `string` | `rest_url()` の値 |
| `prefix()` | `string` | `rest_get_url_prefix()` の値 |

## Routing との違い

| | [Routing](../routing/README.md) | Rest |
|---|---|---|
| 登録先 | `add_rewrite_rule()` | `register_rest_route()` |
| フック | `init` | `rest_api_init` |
| レスポンス | テンプレート、JSON、リダイレクト、ファイルなど | JSON、ファイルなど |
| HTTP 例外 | エラーページを表示 | `WP_Error` に変換 |
| リクエスト | `Request` | `Request`, `\WP_REST_Request` |
| 権限 | `#[IsGranted]` | `#[Permission]`, `#[IsGranted]` |
| URL の生成 | `UrlGenerator` | `RestUrlGenerator` |
