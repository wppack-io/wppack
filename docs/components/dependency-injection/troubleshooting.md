# Troubleshooting

English | [日本語](../../ja/components/dependency-injection/troubleshooting.md)

## ServiceNotFoundException

Thrown when `Container::get()` does not find the service.

```text
Service "unknown.service" not found.
```

| Cause | Solution |
|---|---|
| The service is not registered | [Check the registration](#checking-service-definitions) |
| The service is private | Set `defaults()->public()` or `public()` in the configuration file (private is the default there; `ContainerBuilder::register()` makes services public by default) |
| The name of the alias is wrong | Check `alias()`, `setAlias()` and `#[AsAlias]` |

`ContainerBuilder::findDefinition()` also throws this exception if there is no definition. It does not look up aliases.

## ParameterNotFoundException

Thrown when the parameter given to `ContainerBuilder::getParameter()` is not set.

```text
Parameter "unknown.param" not found.
```

## Checking service definitions

Before compiling, check what is registered with `ContainerBuilder`.

```php
// Is it registered?
$builder->hasDefinition(MyService::class);

// Contents of the definition
$definition = $builder->findDefinition(MyService::class);
$definition->getClass();      // Class name
$definition->isAutowired();   // Whether autowiring is enabled
$definition->isPublic();      // Whether it is public
$definition->getTags();       // List of tags

// Services with a tag
$builder->findTaggedServiceIds('app.handler');
// ['handler.a' => [...], 'handler.b' => [...]]
```
