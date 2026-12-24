# DependencyInjection component

English | [日本語](../../ja/components/dependency-injection/README.md)

**Package:** `wppack/dependency-injection`
**Namespace:** `WPPack\Component\DependencyInjection\`
**Category:** Substrate (Runtime)

A PSR-11 service container. It provides automatic service registration by directory scan, autowiring, a Symfony-style `ContainerConfigurator`, interface binding, tagged services, compiler passes, factory services, service decoration, lazy services, and WordPress globals as injectable services.

## Installation

```bash
composer require wppack/dependency-injection
```

## Basic concepts

### Before (plain WordPress)

```php
global $wpdb;

class UserRepository {
    private static $instance = null;

    public static function getInstance() {
        if (self::$instance === null) {
            self::$instance = new self();
        }
        return self::$instance;
    }

    public function find($id) {
        global $wpdb;
        return $wpdb->get_row($wpdb->prepare(
            "SELECT * FROM {$wpdb->users} WHERE ID = %d", $id
        ));
    }
}
```

### After (WPPack)

```php
final class UserRepository
{
    public function __construct(
        private readonly \wpdb $wpdb,
        private readonly CacheInterface $cache,
    ) {}

    public function find(int $id): ?User
    {
        return $this->cache->get("user_{$id}", fn() =>
            $this->wpdb->get_row($this->wpdb->prepare(
                "SELECT * FROM {$this->wpdb->users} WHERE ID = %d", $id
            ))
        );
    }
}
```

## Service container

```php
use WPPack\Component\DependencyInjection\Container;
use WPPack\Component\DependencyInjection\ContainerBuilder;

$builder = new ContainerBuilder();

// Register the services
$builder->register(PostRepository::class);
$builder->register(PostService::class)->autowire();

// Compile the container
$container = $builder->compile();

// Get a service
$postService = $container->get(PostService::class);
```

## The WordPress lifecycle and the container

The whole WordPress application uses **one container**. Its lifecycle has three phases:

| Phase | Object | Operations | Timing |
|---------|------------|------|----------|
| Register | ContainerBuilder | register, discover, addCompilerPass | until after_setup_theme |
| Compile | ContainerBuilder → Container | compile() | init |
| Run | Container (read-only) | get, has | from init on |

### Relation to the WordPress hook order

```mermaid
flowchart TB
    core["WordPress core loads<br/>($wpdb etc. are available)"]
    subgraph register["Register phase: Kernel initialization & plugin/theme registration"]
        mu["MU plugins load"] --> plugins["Each plugin file runs"] --> loaded["plugins_loaded"] --> theme["Theme functions.php runs"] --> after["after_setup_theme"]
    end
    init["init<br/>compile() → Container is final"]
    run["wp_loaded and later<br/>Run phase (boot has run)"]
    core --> register --> init --> run
```

### Managed by the Kernel

The Kernel manages the container lifecycle. Register each plugin as a `PluginInterface` and each theme as a `ThemeInterface` with the Kernel:

```php
Kernel::registerPlugin(new MyPlugin(__FILE__));
Kernel::registerTheme(new MyTheme(__FILE__));
```

### PluginInterface

Extends `ServiceProviderInterface` and adds compiler passes, boot logic, and activation/deactivation hooks:

```php
use WPPack\Component\DependencyInjection\ContainerBuilder;
use WPPack\Component\DependencyInjection\Container;
use WPPack\Component\Kernel\AbstractPlugin;

final class MyPlugin extends AbstractPlugin
{
    public function __construct(string $pluginFile)
    {
        parent::__construct($pluginFile);
    }

    public function register(ContainerBuilder $builder): void
    {
        $builder->loadConfig(__DIR__ . '/config/services.php');
    }

    public function getCompilerPasses(): array
    {
        return [new RegisterHandlersPass()];
    }

    public function boot(Container $container): void
    {
        // Initialization after the container is finalized
    }

    public function onActivate(): void
    {
        // On plugin activation
    }

    public function onDeactivate(): void
    {
        // On plugin deactivation
    }
}
```

### ThemeInterface

Extends `ServiceProviderInterface` and adds compiler passes and boot logic:

```php
use WPPack\Component\DependencyInjection\ContainerBuilder;
use WPPack\Component\DependencyInjection\Container;
use WPPack\Component\Kernel\AbstractTheme;

final class MyTheme extends AbstractTheme
{
    public function __construct(string $themeFile)
    {
        parent::__construct($themeFile);
    }

    public function register(ContainerBuilder $builder): void
    {
        $builder->loadConfig(__DIR__ . '/config/services.php');
    }

    public function getCompilerPasses(): array
    {
        return [];
    }

    public function boot(Container $container): void
    {
        // Initialization after the container is finalized
    }
}
```

### Notes

- After `compile()`, the container is read-only. You cannot register or change services
- Complete all registrations before `init`
- If you build the container without the Kernel, you can cache it with PhpDumper in production and skip the compile step. The Kernel compiles the container on every `boot()` (see [Compiling the container for production](#compiling-the-container-for-production))
- See the Kernel component for details of `PluginInterface` / `ThemeInterface`

## Autowiring

Dependencies are resolved automatically from the constructor type hints:

```php
final class PostService
{
    public function __construct(
        private readonly PostRepository $postRepository,
        private readonly CacheInterface $cache,
        private readonly LoggerInterface $logger,
    ) {}
}

// PostRepository, CacheInterface, and LoggerInterface are
// injected automatically if they are registered in the container
$builder->register(PostService::class)->autowire();
```

## Service configuration with attributes

### Automatic registration

As in Symfony, every class in the scanned directory is registered as a service by default. No special marker is needed:

```php
final class PostRepository
{
    public function __construct(
        private readonly \wpdb $database,
    ) {}

    public function find(int $id): ?Post
    {
        // ...
    }
}
```

### `#[Exclude]`

Use this on classes that you do not want to register as services:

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

### `#[Autowire]`

Injects a specific value into a parameter:

```php
use WPPack\Component\DependencyInjection\Attribute\Autowire;

final class S3Client
{
    public function __construct(
        #[Autowire(env: 'AWS_REGION')]
        private readonly string $region,

        #[Autowire(env: 'S3_BUCKET')]
        private readonly string $bucket,

        #[Autowire(param: 'app.debug')]
        private readonly bool $debug,

        #[Autowire(option: 'my_plugin_settings.region')]
        private readonly string $settingsRegion,

        #[Autowire(constant: 'MY_PLUGIN_VERSION')]
        private readonly string $version,

        #[Autowire(service: 'logger.s3')]
        private readonly LoggerInterface $logger,
    ) {}
}
```

> [!NOTE]
> `#[Autowire]` and the shorthand attributes below are processed by `ServiceDiscovery` (including `load()` of `ContainerConfigurator`). The attributes of a class that is registered only with `$builder->register()` or `$services->set()` are not read. In that case, pass the values with `setArgument()` / `arg()`.

### Shorthand attributes

For common patterns, you can use shorthand attributes instead of `#[Autowire]`. They extend `#[Autowire]`:

```php
use WPPack\Component\DependencyInjection\Attribute\Env;
use WPPack\Component\DependencyInjection\Attribute\Option;
use WPPack\Component\DependencyInjection\Attribute\Constant;

final readonly class PluginConfig
{
    public function __construct(
        #[Env('MY_PLUGIN_API_KEY')]
        public string $apiKey = '',

        #[Option('my_plugin_settings.email')]
        public string $email = '',

        #[Constant('MY_PLUGIN_DEBUG')]
        public bool $debug = false,
    ) {}
}
```

| Attribute | Equivalent `#[Autowire]` | Description |
|--------------|---------------------|------|
| `#[Env('NAME')]` | `#[Autowire(env: 'NAME')]` | Injects an environment variable |
| `#[Option('NAME')]` | `#[Autowire(option: 'NAME')]` | Injects a WordPress option |
| `#[Constant('NAME')]` | `#[Autowire(constant: 'NAME')]` | Injects a PHP constant |

The values of environment variables, options, and constants are resolved as follows when the directory is scanned:

- **Environment variables** — looked up in `$_ENV`, then with `getenv()`
- **Options** — read with `get_option()`. With dots, as in `my_plugin_settings.email`, the lookup follows the keys inside the option array
- **Type conversion** — if the parameter type is `string` / `int` / `float` / `bool` / `array`, the value is converted to that type. For `bool`, the strings `''`, `'0'`, `'false'`, `'no'`, and `'off'` (case-insensitive) become `false`
- **Missing values** — the default value of the parameter is used if there is one. Otherwise, a `RuntimeException` is thrown: when the service is created for environment variables, and during the scan for options and constants
- **Values containing `%`** — a `%` in the value is passed as is and is not read as a parameter reference

### `#[AsAlias]`

Binds an interface to a concrete implementation:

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

`#[AsAlias]` is repeatable. Like `#[Autowire]`, it takes effect only on classes scanned by `ServiceDiscovery`.

## Service discovery

Registers every class in a directory as a service. Classes with `#[Exclude]` are left out:

```php
use WPPack\Component\DependencyInjection\ServiceDiscovery;

$discovery = new ServiceDiscovery($builder, autowire: true, public: true);

// Scan a directory (all classes are registered)
$discovery->discover(
    __DIR__ . '/src',
    'App\\',
);

// Exclude specific files (fnmatch() patterns against the path relative to the directory)
$discovery->discover(
    __DIR__ . '/src',
    'App\\',
    excludes: ['Dto/*', 'Entity/*'],
);
```

Classes with the `#[Exclude]` attribute are excluded automatically as well. Abstract classes, interfaces, and traits are not registered. The class name is derived from the file path by the PSR-4 rules.

## ContainerConfigurator

Configure services in a Symfony-style `services.php` file. With `ContainerConfigurator`, you can keep service registration, defaults, and parameters in one file:

```php
// config/services.php
use WPPack\Component\DependencyInjection\Configurator\ContainerConfigurator;
use WPPack\Component\Hook\HookRegistry;

return static function (ContainerConfigurator $services): void {
    // Defaults (applied to all services)
    $services->defaults()->autowire()->public();

    // Register everything in a directory
    $services->load('MyPlugin\\', dirname(__DIR__) . '/src/');

    // Additional settings for a single service
    $services->set(HookRegistry::class);

    // Set a parameter
    $services->param('my_plugin.dir', dirname(__DIR__));
};
```

### Loading from ContainerBuilder

Load the configuration file with the `loadConfig()` method:

```php
use WPPack\Component\DependencyInjection\ContainerBuilder;
use WPPack\Component\Kernel\AbstractPlugin;

final class MyPlugin extends AbstractPlugin
{
    public function __construct(string $pluginFile)
    {
        parent::__construct($pluginFile);
    }

    public function register(ContainerBuilder $builder): void
    {
        $builder->loadConfig(__DIR__ . '/config/services.php');
    }

    // ...
}
```

### Configurator API

`ContainerConfigurator` provides the following chainable methods:

```php
return static function (ContainerConfigurator $services): void {
    // defaults() - default settings for all services
    $services->defaults()
        ->autowire()    // Enable autowiring
        ->public();     // Make services public

    // load() - scan a directory
    $services->load('App\\', dirname(__DIR__) . '/src/')
        ->exclude('Dto/*');

    // set() - configure a single service
    $services->set(MyService::class)
        ->arg('$apiKey', '%env(API_KEY)%')
        ->tag('app.handler')
        ->lazy()
        ->autowire()    // Override defaults()
        ->public();     // Override defaults()

    // set() - a service created by a factory
    $services->set('logger.app', LoggerInterface::class)
        ->factory([new Reference(LoggerFactory::class), 'create'])
        ->arg(0, 'app');

    // alias() - set an alias
    $services->alias(MyServiceInterface::class, MyService::class);

    // param() - set a parameter
    $services->param('app.debug', true);
};
```

Without `defaults()`, autowiring is off and services are private. Calling `set()` for a service that `load()` already registered adds the settings to that definition.

## Tagged services and compiler passes

### Tagged services

Group related services to process them together. Add tags with `ContainerConfigurator` or in a compiler pass:

```php
// config/services.php
return static function (ContainerConfigurator $services): void {
    $services->defaults()->autowire()->public();
    $services->load('MyPlugin\\', dirname(__DIR__) . '/src/');

    $services->set(EmailNotification::class)->tag('notification.channel');
    $services->set(SlackNotification::class)->tag('notification.channel');
};
```

```php
final class EmailNotification implements NotificationChannel
{
    public function send(string $to, string $message): bool
    {
        return wp_mail($to, 'Notification', $message);
    }
}

final class SlackNotification implements NotificationChannel
{
    public function send(string $to, string $message): bool
    {
        // Send to Slack
    }
}
```

### Compiler passes

Modify the container at compile time:

```php
use WPPack\Component\DependencyInjection\Compiler\CompilerPassInterface;
use WPPack\Component\DependencyInjection\ContainerBuilder;
use WPPack\Component\DependencyInjection\Reference;

final class RegisterNotificationChannelsPass implements CompilerPassInterface
{
    public function process(ContainerBuilder $builder): void
    {
        $taggedServices = $builder->findTaggedServiceIds('notification.channel');

        $manager = $builder->findDefinition(NotificationManager::class);
        foreach ($taggedServices as $id => $tags) {
            $manager->addMethodCall('addChannel', [new Reference($id)]);
        }
    }
}

$builder->addCompilerPass(new RegisterNotificationChannelsPass());
```

### Changing the arguments of an existing service

A compiler pass can change the configuration of an existing service:

```php
final class OverrideLogLevelPass implements CompilerPassInterface
{
    public function process(ContainerBuilder $builder): void
    {
        if ($builder->hasDefinition(ErrorLogHandler::class)) {
            $builder->findDefinition(ErrorLogHandler::class)
                ->setArgument('$level', 'debug');
        }
    }
}
```

## Factory services

Use a factory for complex service creation:

```php
final class LoggerFactory
{
    public function __construct(
        private readonly ConfigInterface $config,
    ) {}

    public function createLogger(string $channel): LoggerInterface
    {
        $handler = $this->config->get('app.debug')
            ? new FileHandler(WP_CONTENT_DIR . '/logs/debug.log')
            : new ErrorLogHandler();

        return new Logger($channel, [$handler]);
    }
}
```

Set the factory service and method with `setFactory()`:

```php
$builder->register(LoggerFactory::class)->autowire();

$builder->register('logger.app', LoggerInterface::class)
    ->setFactory([new Reference(LoggerFactory::class), 'createLogger'])
    ->addArgument('app');
```

For a static method, pass the class name instead of a `Reference`.

## Service decoration

Extend an existing service without changing it:

```php
final class CacheLogger implements CacheInterface
{
    public function __construct(
        private readonly CacheInterface $inner,
        private readonly LoggerInterface $logger,
    ) {}

    public function get(string $key): mixed
    {
        $this->logger->debug("Cache get: {$key}");
        return $this->inner->get($key);
    }

    public function set(string $key, mixed $value, int $ttl = 0): bool
    {
        $this->logger->debug("Cache set: {$key}");
        return $this->inner->set($key, $value, $ttl);
    }
}
```

Set the ID of the service to replace with `setDecoratedService()`. With autowiring, the original service is passed to `$inner`:

```php
$builder->register(CacheLogger::class)
    ->autowire()
    ->setDecoratedService(CacheInterface::class);
```

## Parameters

Register scalar values in the container and refer to them in service definitions.

### Basic parameters

```php
$builder->setParameter('app.debug', true);
$builder->setParameter('app.name', 'My Plugin');

// Get a parameter
$debug = $builder->getParameter('app.debug');
$exists = $builder->hasParameter('app.name');
```

### `%param%` syntax

Embed parameters in the arguments of a service definition with the `%param_name%` syntax. They are resolved to the actual values at compile time:

```php
$builder->setParameter('app.name', 'My Plugin');

$builder->register(AppService::class)
    ->setArgument(0, '%app.name%');
```

### `%env(VAR)%` syntax

Refer to environment variables with the `%env(VAR)%` syntax. The values are resolved in `compile()`. If the environment variable is not set, Symfony's `EnvNotFoundException` is thrown at compile time:

```php
$builder->register(S3Client::class)
    ->setArgument('$region', '%env(AWS_REGION)%')
    ->setArgument('$bucket', '%env(S3_BUCKET)%');
```

Symfony's environment variable processors work too, as in `%env(int:SMTP_PORT)%`.

For classes scanned by `ServiceDiscovery`, you can use the `#[Autowire]` attribute instead:

```php
final class S3Client
{
    public function __construct(
        #[Autowire(env: 'AWS_REGION')]
        private readonly string $region,

        #[Autowire(param: 'app.debug')]
        private readonly bool $debug,
    ) {}
}
```

## ServiceProviderInterface

An interface to encapsulate service registration. A plugin or library can register its group of services in one place.

```php
use WPPack\Component\DependencyInjection\ContainerBuilder;
use WPPack\Component\DependencyInjection\ServiceProviderInterface;

final class PaymentServiceProvider implements ServiceProviderInterface
{
    public function register(ContainerBuilder $builder): void
    {
        $builder->register(PaymentGateway::class)
            ->autowire()
            ->setPublic(true);

        $builder->register(PaymentProcessor::class)
            ->autowire();

        $builder->register(PaymentLogger::class)
            ->autowire()
            ->addTag('monolog.logger');

        $builder->setAlias(PaymentGatewayInterface::class, PaymentGateway::class);
    }
}

// Usage
$builder->addServiceProvider(new PaymentServiceProvider());
```

### Use in libraries

Register several providers when a library or plugin bootstraps:

```php
$builder->addServiceProvider(new WordPressServiceProvider());
$builder->addServiceProvider(new PaymentServiceProvider());
$builder->addServiceProvider(new NotificationServiceProvider());
```

## WordPress integration

Registers WordPress globals and objects as injectable services:

```php
use WPPack\Component\DependencyInjection\WordPress\WordPressServiceProvider;

$builder->addServiceProvider(new WordPressServiceProvider());

$wpdb = $builder->compile()->get('wpdb');
```

The following services become available. Services that have a class name alias can also be injected by a constructor type hint:

| Service ID | Class | Available by class name |
|-----------|-------|----------------|
| `wpdb` | `wpdb` | Yes (the ID is the class name) |
| `wp_filesystem` | `WP_Filesystem_Base` | Yes |
| `wp` | `WP` | Yes |
| `wp_rewrite` | `WP_Rewrite` | Yes |
| `wp_the_query` | `WP_Query` | No (use a `Reference`) |
| `wp_query` | `WP_Query` | No (use a `Reference`) |
| `wp_roles` | `WP_Roles` | Yes |
| `wp_locale` | `WP_Locale` | Yes |
| `wp_locale_switcher` | `WP_Locale_Switcher` | Yes |
| `wp_object_cache` | `WP_Object_Cache` | Yes |
| `wp_embed` | `WP_Embed` | Yes |
| `wp_widget_factory` | `WP_Widget_Factory` | Yes |
| `wp_textdomain_registry` | `WP_Textdomain_Registry` | Yes |
| `wp_scripts` | `WP_Scripts` | Yes |
| `wp_styles` | `WP_Styles` | Yes |
| `wp_admin_bar` | `WP_Admin_Bar` | Yes |
| `wp_customize` | `WP_Customize_Manager` | Yes |

If the matching global variable is not initialized when you get the service, a `RuntimeException` is thrown. Call `WP_Filesystem()` before you get `wp_filesystem`.

`WordPressServiceProvider` uses factory methods to provide the WordPress global variables safely as services. You no longer need `global $wpdb` in your code, and you can replace the services with mocks in tests.

### Custom WordPress factory

```php
final class WordPressFactory
{
    public function getWpdb(): \wpdb
    {
        global $wpdb;
        return $wpdb;
    }

    public function getCurrentUser(): \WP_User
    {
        return wp_get_current_user();
    }
}
```

## Lazy services

Services that are instantiated only on first use. Set `lazy()` in `ContainerConfigurator`:

```php
// config/services.php
return static function (ContainerConfigurator $services): void {
    $services->defaults()->autowire()->public();
    $services->load('MyPlugin\\', dirname(__DIR__) . '/src/');

    $services->set(HeavyService::class)->lazy();
};
```

```php
class HeavyService
{
    public function __construct(
        private readonly LargeDatasetLoader $loader,
    ) {}

    public function process(): void
    {
        // The constructor runs on the first use of $this->loader
        $this->loader->load();
    }
}
```

The container returns a lazy object that extends `HeavyService`. The class of a lazy service therefore cannot be `final` (an exception is thrown when you get the service).

## Compiling the container for production

### What PhpDumper is for

`PhpDumper` dumps the compiled container as PHP code. With the dumped container in production, you skip the compile step on every request.

### Usage

```php
use WPPack\Component\DependencyInjection\ContainerBuilder;
use WPPack\Component\DependencyInjection\Dumper\PhpDumper;

// Build step (run on deployment)
$builder = new ContainerBuilder();
// ... register services ...
$builder->compile();

$dumper = new PhpDumper($builder);
$code = $dumper->dump(['class' => 'CachedContainer']);
file_put_contents(__DIR__ . '/cache/container.php', $code);
```

### Use in production

```php
use WPPack\Component\DependencyInjection\Container;
use WPPack\Component\DependencyInjection\ContainerBuilder;

// Use the cached container in production
$cachePath = __DIR__ . '/cache/container.php';

if (file_exists($cachePath)) {
    require_once $cachePath;
    $container = new Container(new \CachedContainer());
} else {
    // Build on demand in development
    $builder = new ContainerBuilder();
    // ... register services ...
    $container = $builder->compile();
}
```

The dumped class is a Symfony container. Wrap it in `Container` as above to get the same type that `compile()` returns.

> [!WARNING]
> The values of `%env(VAR)%`, `#[Env]`, `#[Option]`, and `#[Constant]` are resolved before the dump and written to the generated file. If they contain secrets, protect the file. After changing a value, dump the container again.

If a service has an object instance as an argument, the dump throws an exception. Pass a `Reference` instead of the instance.

### dump() options

```php
$dumper->dump([
    'class' => 'CachedContainer',      // Name of the generated class (default: ProjectServiceContainer)
    'namespace' => 'App\\Container',    // Namespace
    'base_class' => 'BaseContainer',    // Base class
]);
```

## Working with other components: Mailer

The Mailer component provides the `RegisterTransportFactoriesPass` compiler pass, which injects services tagged `mailer.transport_factory` into `Transport`.

```php
use WPPack\Component\DependencyInjection\ContainerBuilder;
use WPPack\Component\DependencyInjection\Reference;
use WPPack\Component\Mailer\Bridge\Amazon\Transport\SesTransportFactory;
use WPPack\Component\Mailer\DependencyInjection\RegisterTransportFactoriesPass;
use WPPack\Component\Mailer\Transport\NativeTransportFactory;
use WPPack\Component\Mailer\Transport\Transport;
use WPPack\Component\Mailer\Transport\TransportInterface;
use WPPack\Component\Mailer\Mailer;

$builder = new ContainerBuilder();

// Add the compiler pass
$builder->addCompilerPass(new RegisterTransportFactoriesPass());

// Register the transport factories (tagged)
$builder->register(NativeTransportFactory::class)->addTag('mailer.transport_factory');
$builder->register(SesTransportFactory::class)->addTag('mailer.transport_factory');

// Transport service
$builder->register(Transport::class);

// Resolve TransportInterface through the factory
$builder->register(TransportInterface::class)
    ->setFactory([new Reference(Transport::class), 'fromString'])
    ->addArgument(MAILER_DSN);

// Mailer service
$builder->register(Mailer::class)
    ->addArgument(new Reference(TransportInterface::class));
```

See the [Mailer component](../mailer/) for details.

## Working with other components: Logger

The Logger component provides the `RegisterLoggerPass` compiler pass and the `#[LoggerChannel]` attribute to inject channel-based loggers automatically.

```php
use WPPack\Component\DependencyInjection\ContainerBuilder;
use WPPack\Component\DependencyInjection\Reference;
use WPPack\Component\Logger\LoggerFactory;
use WPPack\Component\Logger\Handler\ErrorLogHandler;
use WPPack\Component\Logger\DependencyInjection\RegisterLoggerPass;
use Psr\Log\LoggerInterface;

$builder = new ContainerBuilder();

// Register LoggerFactory with a default handler
$builder->register(LoggerFactory::class)
    ->addArgument([new ErrorLogHandler()]);

// Default logger (channel: 'app')
$builder->register(LoggerInterface::class)
    ->setFactory([new Reference(LoggerFactory::class), 'create'])
    ->setArgument(0, 'app');

// Resolve the #[LoggerChannel] attributes
$builder->addCompilerPass(new RegisterLoggerPass());
```

When a service class uses `#[LoggerChannel]`, the logger for that channel is injected automatically:

```php
use Psr\Log\LoggerInterface;
use WPPack\Component\Logger\Attribute\LoggerChannel;

final class PaymentService
{
    public function __construct(
        #[LoggerChannel('payment')]
        private readonly LoggerInterface $logger,
    ) {}
}
```

See the [Logger component](../logger/) for details.

## Working with other components: HttpFoundation

`ContainerValueResolver` looks up the type of a method parameter as a service ID in the container and passes the service it finds. Use it with `ArgumentResolver` of the HttpFoundation component (`wppack/http-foundation` is required).

```php
use WPPack\Component\DependencyInjection\ValueResolver\ContainerValueResolver;
use WPPack\Component\HttpFoundation\ArgumentResolver;
use WPPack\Component\HttpFoundation\RequestValueResolver;

$argumentResolver = new ArgumentResolver([
    new RequestValueResolver($request),
    new ContainerValueResolver($container),
]);
```

See the [HttpFoundation component](../http-foundation/) for details.

## Testing

### Unit tests (with mocks)

Test without the DI container by mocking the dependencies:

```php
use PHPUnit\Framework\TestCase;

final class PostServiceTest extends TestCase
{
    public function testCreatesPost(): void
    {
        $repository = $this->createMock(PostRepository::class);
        $repository->expects(self::once())
            ->method('save')
            ->willReturn(true);

        $service = new PostService($repository);
        $result = $service->create(['title' => 'Test']);

        self::assertTrue($result);
    }
}
```

### Integration tests (with the container)

Build a real container to test how the services work together:

```php
use PHPUnit\Framework\TestCase;
use WPPack\Component\DependencyInjection\ContainerBuilder;

final class AppIntegrationTest extends TestCase
{
    public function testServiceWiring(): void
    {
        $builder = new ContainerBuilder();
        $builder->register(PostRepository::class)->autowire()->setPublic(true);
        $builder->register(PostService::class)->autowire()->setPublic(true);

        $container = $builder->compile();

        $service = $container->get(PostService::class);
        self::assertInstanceOf(PostService::class, $service);
    }
}
```

### Testing compiler passes

```php
final class RegisterHandlersPassTest extends TestCase
{
    public function testCollectsTaggedHandlers(): void
    {
        $builder = new ContainerBuilder();
        $builder->register('handler.a', HandlerA::class)
            ->addTag('app.handler');
        $builder->register('handler.b', HandlerB::class)
            ->addTag('app.handler');
        $builder->register(HandlerManager::class);

        $builder->addCompilerPass(new RegisterHandlersPass());
        $container = $builder->compile();

        $manager = $container->get(HandlerManager::class);
        self::assertCount(2, $manager->getHandlers());
    }
}
```

## Debugging

### ServiceNotFoundException

Thrown when a service is not found:

```php
use WPPack\Component\DependencyInjection\Exception\ServiceNotFoundException;

try {
    $container->get('unknown.service');
} catch (ServiceNotFoundException $e) {
    // "Service "unknown.service" not found."
}
```

**Common causes:**

- The service is not registered
- The service is not `public` (`register()` makes services public by default. `ContainerConfigurator` makes them private by default, so you need `defaults()->public()` or `public()`)
- A typo in an alias

You can also check that a service exists before compiling with `ContainerBuilder::findDefinition()`. It does not look up aliases:

```php
try {
    $builder->findDefinition('my.service');
} catch (ServiceNotFoundException $e) {
    // The service is not registered
}
```

### ParameterNotFoundException

Thrown when a parameter is not found:

```php
use WPPack\Component\DependencyInjection\Exception\ParameterNotFoundException;

try {
    $builder->getParameter('unknown.param');
} catch (ParameterNotFoundException $e) {
    // "Parameter "unknown.param" not found."
}
```

### Debugging steps

1. **Check that the service is registered**
   ```php
   $builder->hasDefinition(MyService::class); // bool
   ```

2. **Check the definition**
   ```php
   $def = $builder->findDefinition(MyService::class);
   $def->getClass();      // Class name
   $def->isAutowired();   // Whether autowiring is enabled
   $def->isPublic();      // Whether it is public
   $def->getTags();       // List of tags
   ```

3. **List the tagged services**
   ```php
   $tagged = $builder->findTaggedServiceIds('app.handler');
   // ['handler.a' => [...], 'handler.b' => [...]]
   ```

## Complete example

A complete plugin workflow with `PluginInterface`:

```php
// my-plugin.php (main plugin file)
use WPPack\Component\Kernel\Kernel;

Kernel::registerPlugin(new MyPlugin(__FILE__));
```

```php
// config/services.php
use WPPack\Component\DependencyInjection\Configurator\ContainerConfigurator;

return static function (ContainerConfigurator $services): void {
    $services->defaults()->autowire()->public();
    $services->load('MyPlugin\\', dirname(__DIR__) . '/src/');

    $services->param('plugin.dir', dirname(__DIR__));
    $services->param('plugin.url', plugin_dir_url(dirname(__DIR__) . '/my-plugin.php'));
};
```

```php
// MyPlugin.php
use WPPack\Component\DependencyInjection\ContainerBuilder;
use WPPack\Component\DependencyInjection\Container;
use WPPack\Component\DependencyInjection\WordPress\WordPressServiceProvider;
use WPPack\Component\Hook\DependencyInjection\HookServiceProvider;
use WPPack\Component\Hook\DependencyInjection\RegisterHookSubscribersPass;
use WPPack\Component\Hook\HookDiscovery;
use WPPack\Component\Kernel\AbstractPlugin;

final class MyPlugin extends AbstractPlugin
{
    public function __construct(string $pluginFile)
    {
        parent::__construct($pluginFile);
    }

    public function register(ContainerBuilder $builder): void
    {
        // Register the WordPress services
        $builder->addServiceProvider(new WordPressServiceProvider());

        // Services for hook registration (Hook component)
        $builder->addServiceProvider(new HookServiceProvider());

        // Load the service configuration
        $builder->loadConfig(__DIR__ . '/config/services.php');
    }

    public function getCompilerPasses(): array
    {
        return [
            new RegisterHookSubscribersPass(),
        ];
    }

    public function boot(Container $container): void
    {
        // Initialization after the container is finalized
        // Creating HookDiscovery registers the hooks of the #[AsHookSubscriber] classes
        $container->get(HookDiscovery::class);
    }

    public function onActivate(): void
    {
        // On plugin activation (create tables, and so on)
    }

    public function onDeactivate(): void
    {
        // On plugin deactivation
    }
}
```

## API reference

### ContainerBuilder

| Method | Returns | Description |
|---------|--------|------|
| `register(string $id, ?string $class = null)` | `Definition` | Register a service |
| `findDefinition(string $id)` | `Definition` | Get a definition (`ServiceNotFoundException` if not registered; aliases are not looked up) |
| `hasDefinition(string $id)` | `bool` | Whether the definition exists |
| `all()` | `array<string, Definition>` | Get all definitions |
| `findTaggedServiceIds(string $tag)` | `array` | List the IDs of the tagged services |
| `addCompilerPass(CompilerPassInterface $pass)` | `self` | Add a compiler pass |
| `getCompilerPasses()` | `CompilerPassInterface[]` | List the compiler passes |
| `compile()` | `Container` | Compile the container |
| `loadConfig(string $path)` | `self` | Load a services.php configuration file |
| `setParameter(string $name, mixed $value)` | `self` | Set a parameter |
| `getParameter(string $name)` | `mixed` | Get a parameter (`ParameterNotFoundException` if not set) |
| `hasParameter(string $name)` | `bool` | Whether the parameter exists |
| `setAlias(string $alias, string $id)` | `self` | Set an alias |
| `addServiceProvider(ServiceProviderInterface $provider)` | `self` | Add a service provider |

### Definition

| Method | Returns | Description |
|---------|--------|------|
| `getId()` | `string` | Get the service ID |
| `getSymfonyDefinition()` | `Symfony\Component\DependencyInjection\Definition` | Get the underlying Symfony definition |
| `setClass(?string $class)` | `self` | Set the class |
| `getClass()` | `?string` | Get the class |
| `setArgument(int\|string $key, mixed $value)` | `self` | Set an argument |
| `addArgument(mixed $argument)` | `self` | Add an argument |
| `getArguments()` | `array` | List the arguments |
| `setFactory(array $factory)` | `self` | Set the factory |
| `getFactory()` | `?array` | Get the factory |
| `addMethodCall(string $method, array $arguments = [])` | `self` | Add a method call |
| `getMethodCalls()` | `array` | List the method calls |
| `addTag(string $tag, array $attributes = [])` | `self` | Add a tag |
| `getTags()` | `list<string>` | List the tag names |
| `hasTag(string $tag)` | `bool` | Check whether the tag exists |
| `autowire()` | `self` | Enable autowiring |
| `setAutowired(bool $autowired)` | `self` | Set autowiring |
| `isAutowired()` | `bool` | Whether autowiring is enabled |
| `setPublic(bool $public)` | `self` | Set whether it is public |
| `isPublic()` | `bool` | Whether it is public |
| `setLazy(bool $lazy)` | `self` | Set whether it is lazy |
| `isLazy()` | `bool` | Whether it is lazy |
| `setAbstract(bool $abstract)` | `self` | Set whether it is abstract |
| `setDecoratedService(?string $id, ?string $renamedId = null, int $priority = 0)` | `self` | Set the decorated service |

### ServiceConfigurator

The return value of `ContainerConfigurator::set()`.

| Method | Returns | Description |
|---------|--------|------|
| `autowire(bool $autowire = true)` | `self` | Set autowiring |
| `public(bool $public = true)` | `self` | Set whether it is public |
| `lazy(bool $lazy = true)` | `self` | Set whether it is lazy |
| `tag(string $tag, array $attributes = [])` | `self` | Add a tag |
| `arg(string\|int $key, mixed $value)` | `self` | Set an argument |
| `factory(array $factory)` | `self` | Set the factory |

### Container

| Method | Returns | Description |
|---------|--------|------|
| `get(string $id)` | `mixed` | Get a service (`ServiceNotFoundException` if not registered) |
| `has(string $id)` | `bool` | Whether the service exists |

## Main classes

| Class | Description |
|-------|------|
| `Container` | Compiled service container (PSR-11) |
| `ContainerBuilder` | Container builder |
| `Definition` | Service definition (fluent API) |
| `Reference` | Value object that refers to a service |
| `ServiceDiscovery` | Service discovery |
| `ServiceProviderInterface` | Interface to encapsulate service registration |
| `Dumper\PhpDumper` | Generates PHP code for the compiled container |
| `Configurator\ContainerConfigurator` | Symfony-style service configuration |
| `Configurator\DefaultsConfigurator` | Configures the defaults |
| `Configurator\ServiceConfigurator` | Configures a single service |
| `Configurator\PrototypeConfigurator` | Configures a directory scan |
| `Attribute\Exclude` | Marker that excludes a class from registration |
| `Attribute\Autowire` | Parameter injection |
| `Attribute\Env` | Environment variable injection (extends `Autowire`) |
| `Attribute\Option` | WordPress option injection (extends `Autowire`) |
| `Attribute\Constant` | PHP constant injection (extends `Autowire`) |
| `Attribute\AsAlias` | Interface alias |
| `Compiler\CompilerPassInterface` | Compiler pass interface |
| `WordPress\WordPressServiceProvider` | Registers the WordPress services |
| `ValueResolver\ContainerValueResolver` | Injects services into method parameters |
| `Exception\ExceptionInterface` | Common interface of this component's exceptions |
| `Exception\ServiceNotFoundException` | Service not found exception |
| `Exception\ParameterNotFoundException` | Parameter not found exception |
