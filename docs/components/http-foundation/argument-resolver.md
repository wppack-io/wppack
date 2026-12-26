# Resolving arguments

English | [日本語](../../ja/components/http-foundation/argument-resolver.md)

`ArgumentResolver` looks at the types and attributes of the parameters of a method and decides the values to pass. In [Routing](../routing/controllers.md), pass it to `RouteRegistry` to let controllers receive the `Request` or the logged-in user.

## Using ArgumentResolver

Pass an array of resolvers that provide the values. The value of the first resolver that supports the parameter is used.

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

`createResolver()` returns a `\Closure` if the method has parameters that are supported, and `null` otherwise. Calling the `\Closure` returns an array of values keyed by parameter position. Parameters that no resolver supports are not included.

## Resolvers

| Class | Package | Supported parameters |
|---|---|---|
| `RequestValueResolver` | `wppack/http-foundation` | Parameters of the type `Request` |
| `CurrentUserValueResolver` | `wppack/security` | Parameters with `#[CurrentUser]` |
| `ContainerValueResolver` | `wppack/dependency-injection` | Parameters whose type is a class registered in the DI container |

## Creating your own resolver

Implement `ValueResolverInterface`. `supports()` returns whether the parameter is supported, and `resolve()` returns the value to pass.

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
