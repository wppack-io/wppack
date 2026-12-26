# DependencyInjection reference

English | [日本語](../../ja/components/dependency-injection/reference.md)

Lists of methods and classes. For how to use them, see [DependencyInjection](README.md).

## ContainerBuilder

| Method | Returns | Description |
|---|---|---|
| `register(string $id, ?string $class = null)` | `Definition` | Register a service |
| `findDefinition(string $id)` | `Definition` | Get a definition (`ServiceNotFoundException` if not registered; aliases are not looked up) |
| `hasDefinition(string $id)` | `bool` | Whether the definition exists |
| `all()` | `array<string, Definition>` | Get all definitions |
| `findTaggedServiceIds(string $tag)` | `array` | Get the IDs of the tagged services and the attributes of the tag |
| `addCompilerPass(CompilerPassInterface $pass)` | `self` | Add a compiler pass |
| `getCompilerPasses()` | `CompilerPassInterface[]` | List the compiler passes |
| `compile()` | `Container` | Compile the container |
| `loadConfig(string $path)` | `self` | Load a configuration file |
| `setParameter(string $name, mixed $value)` | `self` | Set a parameter |
| `getParameter(string $name)` | `mixed` | Get a parameter (`ParameterNotFoundException` if not set) |
| `hasParameter(string $name)` | `bool` | Whether the parameter exists |
| `setAlias(string $alias, string $id)` | `self` | Set an alias |
| `addServiceProvider(ServiceProviderInterface $provider)` | `self` | Add a service provider |

## Definition

| Method | Returns | Description |
|---|---|---|
| `getId()` | `string` | Get the service ID |
| `getSymfonyDefinition()` | `Symfony\Component\DependencyInjection\Definition` | Get the underlying Symfony definition |
| `setClass(?string $class)` | `self` | Set the class |
| `getClass()` | `?string` | Get the class |
| `setArgument(int\|string $key, mixed $value)` | `self` | Set an argument by name or position |
| `addArgument(mixed $argument)` | `self` | Add an argument |
| `getArguments()` | `array` | List the arguments |
| `setFactory(array $factory)` | `self` | Set the factory |
| `getFactory()` | `?array` | Get the factory |
| `addMethodCall(string $method, array $arguments = [])` | `self` | Add a method to call after the service is created |
| `getMethodCalls()` | `array` | List the methods to call after the service is created |
| `addTag(string $tag, array $attributes = [])` | `self` | Add a tag |
| `getTags()` | `list<string>` | List the tag names |
| `hasTag(string $tag)` | `bool` | Whether the tag exists |
| `autowire()` | `self` | Enable autowiring |
| `setAutowired(bool $autowired)` | `self` | Enable or disable autowiring |
| `isAutowired()` | `bool` | Whether autowiring is enabled |
| `setPublic(bool $public)` | `self` | Make the service public or private |
| `isPublic()` | `bool` | Whether the service is public |
| `setLazy(bool $lazy)` | `self` | Set whether the service is lazy |
| `isLazy()` | `bool` | Whether the service is lazy |
| `setAbstract(bool $abstract)` | `self` | Set whether the definition is abstract |
| `setDecoratedService(?string $id, ?string $renamedId = null, int $priority = 0)` | `self` | Set the service to decorate |

## ServiceConfigurator

The return value of `ContainerConfigurator::set()`.

| Method | Returns | Description |
|---|---|---|
| `autowire(bool $autowire = true)` | `self` | Enable or disable autowiring |
| `public(bool $public = true)` | `self` | Make the service public or private |
| `lazy(bool $lazy = true)` | `self` | Set whether the service is lazy |
| `tag(string $tag, array $attributes = [])` | `self` | Add a tag |
| `arg(string\|int $key, mixed $value)` | `self` | Set an argument by name or position |
| `factory(array $factory)` | `self` | Set the factory |

## Container

| Method | Returns | Description |
|---|---|---|
| `get(string $id)` | `mixed` | Get a service (`ServiceNotFoundException` if not found) |
| `has(string $id)` | `bool` | Whether the service exists |

## ContainerValueResolver

Gets the service whose ID is the type of a method parameter from the container. Use it with `ArgumentResolver` of [HttpFoundation](../http-foundation/README.md) (`wppack/http-foundation` is required).

```php
use WPPack\Component\DependencyInjection\ValueResolver\ContainerValueResolver;
use WPPack\Component\HttpFoundation\ArgumentResolver;
use WPPack\Component\HttpFoundation\RequestValueResolver;

$argumentResolver = new ArgumentResolver([
    new RequestValueResolver($request),
    new ContainerValueResolver($container),
]);
```

## Classes

| Class | Description |
|---|---|
| `Container` | Compiled container (PSR-11) |
| `ContainerBuilder` | Registers services and compiles the container |
| `Definition` | Service definition |
| `Reference` | Reference to another service |
| `ServiceDiscovery` | Registers services by scanning a directory |
| `ServiceProviderInterface` | Interface that groups the registration of services |
| `Dumper\PhpDumper` | Writes the compiled container as PHP code |
| `Configurator\ContainerConfigurator` | Registers services in a configuration file |
| `Configurator\DefaultsConfigurator` | Return value of `defaults()` |
| `Configurator\ServiceConfigurator` | Return value of `set()` |
| `Configurator\PrototypeConfigurator` | Return value of `load()` |
| `Attribute\Exclude` | Excludes a class from registration |
| `Attribute\Autowire` | Sets the value to inject into a parameter |
| `Attribute\Env` | Injects an environment variable (extends `Autowire`) |
| `Attribute\Option` | Injects a WordPress option (extends `Autowire`) |
| `Attribute\Constant` | Injects a PHP constant (extends `Autowire`) |
| `Attribute\AsAlias` | Binds an interface to an implementation |
| `Compiler\CompilerPassInterface` | Interface of compiler passes |
| `WordPress\WordPressServiceProvider` | Registers the WordPress global variables as services |
| `ValueResolver\ContainerValueResolver` | Injects services into method parameters |
| `Exception\ExceptionInterface` | Common interface of the exceptions of this component |
| `Exception\ServiceNotFoundException` | Service not found |
| `Exception\ParameterNotFoundException` | Parameter not found |
