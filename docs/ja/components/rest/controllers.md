# コントローラー

[English](../../../components/rest/controllers.md) | 日本語

ルート、パラメータ、権限の指定方法と、リクエストの受け取り方を説明します。

## ルートを定義する

ルートのパスは、クラスのパスとメソッドのパスをつなげたものになります。

`{param}` は、スラッシュを含まない 1 文字以上の文字列に一致します。形式を限定するには、`requirements` に正規表現を指定します。

```php
#[RestRoute('/{id}', methods: HttpMethod::GET, requirements: ['id' => '\d+'])]
```

`requirements` はクラスとメソッドの両方に指定できます。同じパラメータがある場合は、メソッドの指定が優先されます。

WordPress の `(?P<id>\d+)` の形式も使用できます。ただし、`RestUrlGenerator` が値を埋め込めるのは `{param}` の形式だけです。

1 つのメソッドに複数の `#[RestRoute]` を付けられます。

### 1 つのエンドポイントだけのクラス

クラスの `#[RestRoute]` に `methods` を指定すると、`__invoke()` が実行されます。

```php
use WPPack\Component\Rest\Attribute\Permission;
use WPPack\Component\Rest\Attribute\RestRoute;
use WPPack\Component\Rest\HttpMethod;

#[RestRoute('/health', namespace: 'my-plugin/v1', methods: HttpMethod::GET, name: 'health_check')]
#[Permission(public: true)]
class HealthController
{
    public function __invoke(): array
    {
        return ['status' => 'ok'];
    }
}
```

同じクラスに、ほかのルートのメソッドも定義できます。

## パラメータを検証する

メソッドの引数が、リクエストのパラメータとして登録されます。名前、型、必須かどうか、デフォルト値は、引数の定義から決まります。

| 項目 | 変換 |
|---|---|
| 名前 | スネークケースに変換（`$perPage` → `per_page`） |
| 型 | `int` → `integer`、`float` → `number`、`bool` → `boolean`、`string` → `string`、`array` → `array`、それ以外 → `string` |
| 必須 | デフォルト値がない場合 |
| デフォルト値 | 引数のデフォルト値（`null` の場合は登録されない） |

値の範囲や形式は、`#[Param]` で追加します。

```php
use WPPack\Component\Rest\Attribute\Param;
use WPPack\Component\Rest\Attribute\RestRoute;
use WPPack\Component\Rest\HttpMethod;

#[RestRoute(methods: HttpMethod::GET)]
public function list(
    #[Param(minimum: 1, maximum: 100, description: 'Items per page')] int $perPage = 10,
    #[Param(enum: ['date', 'title'])] string $orderby = 'date',
): array {
    // ...
}
```

指定できる項目は、[リファレンス](reference.md#param)を参照してください。

### 独自のメソッドで検証する

`validate` には検証を行うメソッドの名前を、`sanitize` には値を変換するメソッドの名前を指定します。どちらもコントローラーの public メソッドで、同じ引数を受け取ります。

```php
#[RestRoute('/{sku}', methods: HttpMethod::GET)]
public function show(#[Param(validate: 'isValidSku', sanitize: 'normalizeSku')] string $sku): JsonResponse
{
    // ...
}

public function isValidSku(mixed $value, \WP_REST_Request $request, string $key): bool
{
    return is_string($value) && preg_match('/^[a-z0-9-]+$/i', $value) === 1;
}

public function normalizeSku(mixed $value, \WP_REST_Request $request, string $key): string
{
    return strtoupper((string) $value);
}
```

`sanitize` を指定すると、WordPress 標準の検証と型変換は行われません。型の変換は `sanitize` のメソッドで、必要な検証は `validate` のメソッドで行ってください。

## アクセスを制限する

アクセスの可否は、次のアトリビュートで指定します。クラスとメソッドのどちらにも付けられます。

| アトリビュート | 条件 |
|---|---|
| `#[IsGranted('edit_posts')]` | 権限があるユーザー（[Role コンポーネント](../role/README.md)） |
| `#[IsGranted('edit_post', subject: 42)]` | 指定した対象への権限があるユーザー |
| `#[Permission(callback: 'canDelete')]` | コントローラーの public メソッドが `true` を返した場合 |
| `#[Permission(public: true)]` | すべてのユーザー |

```php
use WPPack\Component\HttpFoundation\Response;
use WPPack\Component\Rest\Attribute\Permission;
use WPPack\Component\Rest\Attribute\RestRoute;
use WPPack\Component\Rest\HttpMethod;

#[RestRoute('/{id}', methods: HttpMethod::DELETE, requirements: ['id' => '\d+'])]
#[Permission(callback: 'canDelete')]
public function delete(int $id): Response
{
    wp_delete_post($id, true);

    return $this->noContent();
}

public function canDelete(\WP_REST_Request $request): bool
{
    return current_user_can('delete_post', $request->get_param('id'));
}
```

メソッドの `#[Permission]` は、クラスの `#[Permission]` を置き換えます。`#[IsGranted]` は、クラスとメソッドに付けたものをすべて満たす必要があります。`#[Permission]` と `#[IsGranted]` を両方付けた場合も、両方を満たす必要があります。`#[Permission(public: true)]` と組み合わせても、`#[IsGranted]` は確認されます。

> [!WARNING]
> `#[Permission]` も `#[IsGranted]` も付けていないルートには、誰でもアクセスできます。

## リクエストを受け取る

ヘッダーやボディを取得するには、[HttpFoundation](../http-foundation/README.md) の `Request` 型の引数を追加します。

```php
use WPPack\Component\HttpFoundation\JsonResponse;
use WPPack\Component\HttpFoundation\Request;

public function show(int $id, Request $request): JsonResponse
{
    $token = $request->headers->get('Authorization');
    $body = $request->getContent();
    // ...
}
```

パスのパラメータは、`$request->attributes->get('id')` でも取得できます。WordPress の `\WP_REST_Request` 型の引数も使用できます。

## ログインユーザーを受け取る

`RestRegistry` に [Security コンポーネント](../security/README.md)の `Security` を渡すと、`#[CurrentUser]` を付けた引数でログインユーザーを受け取れます。

```php
use WPPack\Component\HttpFoundation\JsonResponse;
use WPPack\Component\Rest\Attribute\RestRoute;
use WPPack\Component\Rest\HttpMethod;
use WPPack\Component\Role\Attribute\IsGranted;
use WPPack\Component\Security\Attribute\CurrentUser;

#[RestRoute('/me', methods: HttpMethod::GET)]
#[IsGranted('read')]
public function me(#[CurrentUser] \WP_User $user): JsonResponse
{
    return $this->json(['id' => $user->ID, 'name' => $user->display_name]);
}
```

`AbstractRestController` の `getUser()`、`getUserId()`、`isGranted()`、`denyAccessUnlessGranted()` も使用できます。
