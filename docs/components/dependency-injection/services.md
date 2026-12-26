# Registering services

English | [日本語](../../ja/components/dependency-injection/services.md)

Register services with a configuration file, a directory scan, or the methods of `ContainerBuilder`.

## Registering with a configuration file

Keep services, defaults and parameters in one `services.php` file, in the style of Symfony.

```php
// config/services.php
use WPPack\Component\DependencyInjection\Configurator\ContainerConfigurator;

return static function (ContainerConfigurator $services): void {
    // Defaults for all services
    $services->defaults()->autowire()->public();

    // Register the classes in a directory
    $services->load('MyPlugin\\', dirname(__DIR__) . '/src/');

    // Set a parameter
    $services->param('my_plugin.dir', dirname(__DIR__));
};
```

Load it with `loadConfig()`.

```php
$builder->loadConfig(__DIR__ . '/config/services.php');
```

### Available methods

```php
use WPPack\Component\DependencyInjection\Configurator\ContainerConfigurator;
use WPPack\Component\DependencyInjection\Reference;

return static function (ContainerConfigurator $services): void {
    // defaults(): defaults for all services
    $services->defaults()
        ->autowire()    // Enable autowiring
        ->public();     // Make services public

    // load(): scan a directory
    $services->load('App\\', dirname(__DIR__) . '/src/')
        ->exclude('Dto/*');

    // set(): configure a single service
    $services->set(MyService::class)
        ->arg('$apiKey', '%env(API_KEY)%')
        ->tag('app.handler')
        ->lazy()
        ->autowire()    // Override defaults()
        ->public();     // Override defaults()

    // set(): a service created by a factory
    $services->set('logger.app', LoggerInterface::class)
        ->factory([new Reference(LoggerFactory::class), 'create'])
        ->arg(0, 'app');

    // alias(): set an alias
    $services->alias(MyServiceInterface::class, MyService::class);

    // param(): set a parameter
    $services->param('app.debug', true);
};
```

- Without `defaults()`, autowiring is off and services are private. A private service can be injected into other services, but `Container::get()` cannot return it.
- Calling `set()` for a service that `load()` registered adds the settings to that definition.

## Scanning a directory

`load()` of `ContainerConfigurator` registers the classes in a directory with `ServiceDiscovery`. You can also use `ServiceDiscovery` directly.

```php
use WPPack\Component\DependencyInjection\ServiceDiscovery;

$discovery = new ServiceDiscovery($builder, autowire: true, public: true);

$discovery->discover(
    __DIR__ . '/src',
    'App\\',
    excludes: ['Dto/*', 'Entity/*'],
);
```

- Classes need no attribute to be registered.
- The class name is derived from the file path by the PSR-4 rules.
- Abstract classes, interfaces and traits are not registered.
- Files to exclude are given as `fnmatch()` patterns against the path relative to the directory.

### Excluding a class

Put `#[Exclude]` on a class that must not be registered as a service.

```php
use WPPack\Component\DependencyInjection\Attribute\Exclude;

#[Exclude]
final class PostDto
{
    public function __construct(
        public readonly int $id,
        public readonly string $title,
    ) {}
}
```

## Binding an interface to an implementation

Put `#[AsAlias]` on a class that is scanned. Repeat it to bind several interfaces.

```php
use WPPack\Component\DependencyInjection\Attribute\AsAlias;

#[AsAlias(CacheInterface::class)]
final class WordPressTransientCache implements CacheInterface
{
    public function get(string $key): mixed
    {
        return get_transient($key);
    }

    public function set(string $key, mixed $value, int $ttl = 0): bool
    {
        return set_transient($key, $value, $ttl);
    }
}
```

`#[AsAlias]` takes effect only on classes that `ServiceDiscovery` scans. For other classes, use `alias()` in the configuration file or `ContainerBuilder::setAlias()`.

```php
$builder->setAlias(CacheInterface::class, WordPressTransientCache::class);
```

## Grouping services in a service provider

Group the registration of the services that a plugin or library provides in a class that implements `ServiceProviderInterface`.

```php
use WPPack\Component\DependencyInjection\ContainerBuilder;
use WPPack\Component\DependencyInjection\ServiceProviderInterface;

final class PaymentServiceProvider implements ServiceProviderInterface
{
    public function register(ContainerBuilder $builder): void
    {
        $builder->register(PaymentGateway::class)->autowire();
        $builder->register(PaymentProcessor::class)->autowire();

        $builder->setAlias(PaymentGatewayInterface::class, PaymentGateway::class);
    }
}
```

```php
$builder->addServiceProvider(new PaymentServiceProvider());
```

Services registered with `ContainerBuilder::register()` are public by default.
