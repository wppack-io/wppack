# 引数の自動解決

[English](../../../components/http-foundation/argument-resolver.md) | 日本語

`ArgumentResolver` は、メソッドの引数の型やアトリビュートを調べ、渡す値を決定します。[Routing](../routing/controllers.md) では、`RouteRegistry` に渡すと、コントローラーが `Request` やログインユーザーを受け取れます。

## ArgumentResolver を使用する

値を決定するリゾルバーの配列を渡します。最初に対応したリゾルバーの値が使用されます。

```php
use WPPack\Component\HttpFoundation\ArgumentResolver;
use WPPack\Component\HttpFoundation\RequestValueResolver;
use WPPack\Component\Security\ValueResolver\CurrentUserValueResolver;

$argumentResolver = new ArgumentResolver([
    new RequestValueResolver($request),
    new CurrentUserValueResolver($security),
]);

$resolver = $argumentResolver->createResolver($target, '__invoke');
$arguments = $resolver !== null ? $resolver() : [];
```

`createResolver()` は、対応する引数がメソッドにある場合は `\Closure` を、ない場合は `null` を返します。`\Closure` を呼び出すと、引数の位置をキーとする値の配列が返されます。どのリゾルバーも対応していない引数は含まれません。

## リゾルバー

| クラス | パッケージ | 対応する引数 |
|---|---|---|
| `RequestValueResolver` | `wppack/http-foundation` | `Request` 型の引数 |
| `CurrentUserValueResolver` | `wppack/security` | `#[CurrentUser]` を付けた引数 |
| `ContainerValueResolver` | `wppack/dependency-injection` | DI コンテナに登録されたクラスを型とする引数 |

## 独自のリゾルバーを作成する

`ValueResolverInterface` を実装します。`supports()` は対応する引数かどうかを、`resolve()` は渡す値を返します。

```php
use WPPack\Component\HttpFoundation\ValueResolverInterface;

final class MyServiceValueResolver implements ValueResolverInterface
{
    public function __construct(
        private readonly MyService $service,
    ) {}

    public function supports(\ReflectionParameter $parameter): bool
    {
        $type = $parameter->getType();

        return $type instanceof \ReflectionNamedType
            && $type->getName() === MyService::class;
    }

    public function resolve(\ReflectionParameter $parameter): mixed
    {
        return $this->service;
    }
}
```

```php
$argumentResolver = new ArgumentResolver([
    new RequestValueResolver($request),
    new MyServiceValueResolver($myService),
]);
```
