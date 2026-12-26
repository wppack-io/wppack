# Compiling for production

English | [日本語](../../ja/components/dependency-injection/production.md)

`PhpDumper` writes the compiled container as PHP code. When production loads that file, it skips compiling on every request.

This applies when you create the container without the Kernel. The Kernel compiles the container on every `boot()`.

## Dumping the container

Run this on deployment.

```php
use WPPack\Component\DependencyInjection\ContainerBuilder;
use WPPack\Component\DependencyInjection\Dumper\PhpDumper;

$builder = new ContainerBuilder();
// ... register services ...
$builder->compile();

$dumper = new PhpDumper($builder);
$code = $dumper->dump(['class' => 'CachedContainer']);
file_put_contents(__DIR__ . '/cache/container.php', $code);
```

> [!WARNING]
> The values of `%env(VAR)%`, `#[Env]`, `#[Option]` and `#[Constant]` are resolved before the dump and written to the generated file. If they contain secrets, protect the file. After changing a value, dump the container again.

If a service has an object instance as an argument, `dump()` throws an exception. Give a `Reference` instead of the instance.

### Options of dump()

| Option | Description | Default |
|---|---|---|
| `class` | Name of the generated class | `ProjectServiceContainer` |
| `namespace` | Namespace of the generated class | None |
| `base_class` | Base class | `Container` of Symfony |

## Using the dumped container

```php
use WPPack\Component\DependencyInjection\Container;
use WPPack\Component\DependencyInjection\ContainerBuilder;

$cachePath = __DIR__ . '/cache/container.php';

if (file_exists($cachePath)) {
    require_once $cachePath;
    $container = new Container(new \CachedContainer());
} else {
    // Compile on every request in development
    $builder = new ContainerBuilder();
    // ... register services ...
    $container = $builder->compile();
}
```

The generated class is a Symfony container. Passed to `Container`, it has the same type as the return value of `compile()`.
