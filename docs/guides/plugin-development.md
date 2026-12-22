# Plugin Development Guide

English | [日本語](../ja/guides/plugin-development.md)

This is a practical guide to building a WordPress plugin from scratch with WPPack. It shows how to combine the Kernel, DependencyInjection and Hook components to build a plugin in modern PHP.

## Components Used

| Component | Role |
|--------------|------|
| [Kernel](../ja/components/kernel/README.md) (Japanese) | Application bootstrap and lifecycle management |
| [DependencyInjection](../ja/components/dependency-injection/README.md) (Japanese) | Service container, auto-discovery, configuration |
| [EventDispatcher](../ja/components/event-dispatcher/README.md) (Japanese) | PSR-14 event system (**recommended for new code**) |
| [Hook](../ja/components/hook/README.md) (Japanese) | Attribute-based action/filter registration |

> [!NOTE]
> Prefer **EventDispatcher** for new code. EventDispatcher uses WordPress's `$wp_filter` as its backend, so WordPress hooks (actions and filters) can also be handled in a type-safe way with `WordPressEvent` and the Extended Event classes. The Hook component is kept for compatibility with existing code.

You can also use these components as needed:

- [Admin](../ja/components/admin/README.md) (Japanese) — admin menus and notices
- [Rest](../ja/components/rest/README.md) (Japanese) — REST API endpoints
- [Console](../ja/components/console/) (Japanese) — WP-CLI commands
- [Plugin](../ja/components/plugin/) (Japanese) — hooks for the plugins screen

## Directory Structure

```
my-plugin/
├── my-plugin.php          # Entry point (WordPress plugin header)
├── composer.json
├── config/
│   └── services.php       # Service configuration (ContainerConfigurator)
├── src/
│   ├── MyPlugin.php       # PluginInterface implementation
│   ├── Config/            # Configuration classes (auto-registered as ordinary services)
│   ├── Service/           # Business logic
│   ├── Admin/
│   │   └── Page/          # Admin pages
│   ├── Ajax/
│   │   └── Handler/       # AJAX handlers
│   ├── DashboardWidget/   # Dashboard widgets
│   ├── Event/              # Custom event classes
│   ├── EventListener/      # Event listeners
│   ├── Hook/
│   │   └── Subscriber/    # Hook subscribers (legacy)
│   ├── Rest/
│   │   └── Controller/    # REST API controllers
│   ├── Routing/
│   │   └── Controller/    # Front-end page controllers
│   ├── Setting/
│   │   └── Page/          # Settings pages
│   ├── Shortcode/         # Shortcodes
│   ├── Widget/            # Widgets
│   └── Command/           # WP-CLI
└── tests/
```

Example `composer.json`:

```json
{
    "name": "my-vendor/my-plugin",
    "type": "wordpress-plugin",
    "require": {
        "php": "^8.2",
        "wppack/kernel": "^1.0",
        "wppack/event-dispatcher": "^1.0",
        "wppack/admin": "^1.0"
    },
    "autoload": {
        "psr-4": {
            "MyPlugin\\": "src/"
        }
    }
}
```

## Entry Point

`my-plugin.php` is the main plugin file that WordPress loads. It only loads the Composer autoloader and registers the plugin with the Kernel.

```php
<?php
/**
 * Plugin Name: My Plugin
 * Description: A WPPack-powered plugin.
 * Version: 1.0.0
 * Requires PHP: 8.2
 * Requires at least: 7.2
 */

declare(strict_types=1);

if (!defined('ABSPATH')) {
    exit;
}

require_once __DIR__ . '/vendor/autoload.php';

use MyPlugin\MyPlugin;
use WPPack\Component\Kernel\Kernel;

// Register with the Kernel (boots on init; activation and deactivation hooks are registered too)
Kernel::registerPlugin(new MyPlugin(__FILE__));
```

The first call to `Kernel::registerPlugin()` creates the Kernel instance and schedules `boot()` on the `init` hook (priority 0). `register_activation_hook()` and `register_deactivation_hook()` are called automatically with the plugin file path returned by `PluginInterface::getFile()`.

> Details: [Kernel component](../ja/components/kernel/README.md) (Japanese)

## Implementing PluginInterface

`PluginInterface` extends `ServiceProviderInterface` and defines the whole lifecycle of a plugin.

```php
<?php

declare(strict_types=1);

namespace MyPlugin;

use WPPack\Component\DependencyInjection\Container;
use WPPack\Component\DependencyInjection\ContainerBuilder;
use WPPack\Component\EventDispatcher\DependencyInjection\EventDispatcherServiceProvider;
use WPPack\Component\EventDispatcher\DependencyInjection\RegisterEventListenersPass;
use WPPack\Component\EventDispatcher\EventDispatcher;
use WPPack\Component\Kernel\AbstractPlugin;

final class MyPlugin extends AbstractPlugin
{
    public function __construct(string $pluginFile)
    {
        parent::__construct($pluginFile);
    }

    public function register(ContainerBuilder $builder): void
    {
        // Register the EventDispatcher services
        $builder->addServiceProvider(new EventDispatcherServiceProvider());

        // Load the service configuration file
        $builder->loadConfig(__DIR__ . '/../config/services.php');
    }

    public function getCompilerPasses(): array
    {
        return [
            new RegisterEventListenersPass(),
        ];
    }

    public function boot(Container $container): void
    {
        // Creating the EventDispatcher adds the listeners to their WordPress hooks
        $container->get(EventDispatcher::class);
    }

    public function onActivate(): void
    {
        // Runs when the plugin is activated
        // e.g. create custom tables, set default options
        update_option('my_plugin_version', '1.0.0');
    }

    public function onDeactivate(): void
    {
        // Runs when the plugin is deactivated
        // e.g. clear scheduled events
        wp_clear_scheduled_hook('my_plugin_daily_event');
    }
}
```

### What Each Method Does

| Method | Phase | Description |
|---------|---------|------|
| `register()` | Registration | Registers services and parameters in the ContainerBuilder |
| `getCompilerPasses()` | Compilation | Returns compiler passes (automatic processing such as event listener registration) |
| `boot()` | Boot | Initialization after the container is compiled. A plugin that uses listeners gets the `EventDispatcher` here |
| `onActivate()` | Activation | Registered with `register_activation_hook()` by `Kernel::registerPlugin()` |
| `onDeactivate()` | Deactivation | Registered with `register_deactivation_hook()` by `Kernel::registerPlugin()` |

> Details: [Kernel component — PluginInterface](../ja/components/kernel/README.md#plugininterface) (Japanese)

## Registering Services

### Service Configuration with services.php

A Symfony-style `services.php` configuration file declares service auto-discovery and parameters.

```php
<?php
// config/services.php

declare(strict_types=1);

use WPPack\Component\DependencyInjection\Configurator\ContainerConfigurator;

return static function (ContainerConfigurator $services): void {
    // Defaults
    $services->defaults()
        ->autowire()
        ->public();

    // Parameters
    $services->param('my_plugin.dir', dirname(__DIR__));
    $services->param('my_plugin.url', plugin_dir_url(dirname(__DIR__) . '/my-plugin.php'));

    // Discover and register the classes under src/
    $services->load('MyPlugin\\', __DIR__ . '/../src/')
        ->exclude('MyPlugin.php', 'Event/*');
};
```

`exclude()` takes patterns for paths relative to the directory passed to `load()`. Always exclude classes whose constructor arguments autowiring cannot resolve (such as `string $pluginFile`), like the plugin class and event classes. If they stay registered, compiling the container throws an exception.

Load the file by calling `$builder->loadConfig()` in `PluginInterface::register()`:

```php
public function register(ContainerBuilder $builder): void
{
    $builder->loadConfig(__DIR__ . '/../config/services.php');
}
```

### Auto-Discovery with ServiceDiscovery

`ContainerConfigurator::load()` uses `ServiceDiscovery` internally. It scans the given directory recursively and registers **every concrete class**. Abstract classes, interfaces, classes with `#[Exclude]` and files matching an `exclude()` pattern are skipped.

```
config/services.php → ContainerConfigurator::load() → ServiceDiscovery::discover() → registers every concrete class
```

Classes under `src/` are registered as services without any special attribute.

### Excluding Classes with #[Exclude]

Add `#[Exclude]` to a class you want to keep out of auto-discovery.

```php
<?php

declare(strict_types=1);

namespace MyPlugin\Service;

use WPPack\Component\DependencyInjection\Attribute\Exclude;

#[Exclude]
final class InternalHelper
{
    // Not registered in the DI container
}
```

### Dependency Injection with #[Autowire]

The `#[Autowire]` attribute injects environment variables, parameters, WordPress options and PHP constants into constructor arguments.

```php
<?php

declare(strict_types=1);

namespace MyPlugin\Service;

use WPPack\Component\DependencyInjection\Attribute\Autowire;

final class ApiClient
{
    public function __construct(
        #[Autowire(env: 'MY_PLUGIN_API_KEY')]
        private readonly string $apiKey,
        #[Autowire(param: 'my_plugin.url')]
        private readonly string $pluginUrl,
        #[Autowire(option: 'my_plugin_settings.notification_email')]
        private readonly string $notificationEmail,
        #[Autowire(service: NotificationService::class)]
        private readonly NotificationService $notifier,
        #[Autowire(constant: 'MY_PLUGIN_DEBUG')]
        private readonly bool $debug = false,
    ) {}
}
```

Options of `#[Autowire]`:

| Parameter | Description |
|-----------|------|
| `env` | Environment variable name (resolved from `$_ENV` / `getenv()`) |
| `param` | Container parameter name (a value set with `ContainerBuilder::setParameter()`) |
| `service` | Service ID (class name) |
| `option` | WordPress option name (resolved with `get_option()`, supports dot notation) |
| `constant` | PHP constant name (resolved with `constant()` / `defined()`) |

#### #[Env] / #[Option] / #[Constant] Shorthands

The `env`, `option` and `constant` options of `#[Autowire]` have their own shorthand attributes. All of them extend `Autowire`.

```php
use WPPack\Component\DependencyInjection\Attribute\Env;
use WPPack\Component\DependencyInjection\Attribute\Option;
use WPPack\Component\DependencyInjection\Attribute\Constant;

final class ApiClient
{
    public function __construct(
        #[Env('MY_PLUGIN_API_KEY')]
        private readonly string $apiKey,

        #[Option('my_plugin_settings.notification_email')]
        private readonly string $notificationEmail = 'admin@example.com',

        #[Constant('MY_PLUGIN_DEBUG')]
        private readonly bool $debug = false,
    ) {}
}
```

| Shorthand | Equivalent `#[Autowire]` |
|--------------|---------------------|
| `#[Env('NAME')]` | `#[Autowire(env: 'NAME')]` |
| `#[Option('key')]` | `#[Autowire(option: 'key')]` |
| `#[Constant('NAME')]` | `#[Autowire(constant: 'NAME')]` |

### Binding Interfaces with #[AsAlias]

Declares which class implements an interface.

```php
<?php

declare(strict_types=1);

namespace MyPlugin\Service;

use WPPack\Component\DependencyInjection\Attribute\AsAlias;

interface CacheInterface
{
    public function get(string $key): mixed;
    public function set(string $key, mixed $value): void;
}

#[AsAlias(id: CacheInterface::class)]
final class TransientCache implements CacheInterface
{
    public function get(string $key): mixed
    {
        return get_transient($key);
    }

    public function set(string $key, mixed $value): void
    {
        set_transient($key, $value, 3600);
    }
}
```

`#[AsAlias]` is `IS_REPEATABLE`, so one class can be bound to several interfaces.

> Details: [DependencyInjection component](../ja/components/dependency-injection/README.md) (Japanese)

## Registering Events and Hooks

Prefer **EventDispatcher** for new code. EventDispatcher uses WordPress's `$wp_filter` as its backend, so WordPress hooks (actions and filters) can also be handled in a type-safe way with `WordPressEvent` and the Extended Event classes.

| Case | Recommendation |
|--------|------|
| Hooks before the DI container boots (`plugins_loaded`, etc.) | Use the WordPress functions directly (`add_action()` / `add_filter()`) |
| WordPress hooks in general (from `init` on) | **EventDispatcher** (`WordPressEvent` / `#[AsEventListener]`) |
| Application-specific domain events | **EventDispatcher** (custom event + `#[AsEventListener]`) |
| Loosely coupled notification between components | **EventDispatcher** |

### Creating Event Listeners with EventDispatcher (Recommended)

#### Custom Events + `#[AsEventListener]`

For application-specific domain events, use a custom event class and `#[AsEventListener]`.

```php
<?php

declare(strict_types=1);

namespace MyPlugin\Event;

use WPPack\Component\EventDispatcher\Event;

final class PostPublishedEvent extends Event
{
    public function __construct(
        public readonly \WP_Post $post,
        public readonly string $oldStatus,
    ) {}
}
```

```php
<?php

declare(strict_types=1);

namespace MyPlugin\EventListener;

use MyPlugin\Event\PostPublishedEvent;
use MyPlugin\Service\NotificationSender;
use WPPack\Component\EventDispatcher\Attribute\AsEventListener;

#[AsEventListener(event: PostPublishedEvent::class)]
final class SendPublishNotification
{
    public function __construct(
        private readonly NotificationSender $sender,
    ) {}

    public function __invoke(PostPublishedEvent $event): void
    {
        $this->sender->send(
            sprintf('New post published: %s', $event->post->post_title),
            sprintf('A new post "%s" has been published.', $event->post->post_title),
        );
    }
}
```

#### WordPress Hooks + `#[AsEventListener]`

WordPress hooks (actions and filters) can also be handled in a type-safe way with `WordPressEvent` or the Extended Event classes.

```php
<?php

declare(strict_types=1);

namespace MyPlugin\EventListener;

use MyPlugin\Event\PostPublishedEvent;
use Psr\EventDispatcher\EventDispatcherInterface;
use WPPack\Component\EventDispatcher\Attribute\AsEventListener;
use WPPack\Component\EventDispatcher\WordPressEvent;

final class TransitionPostStatusListener
{
    public function __construct(
        private readonly EventDispatcherInterface $dispatcher,
    ) {}

    #[AsEventListener(event: 'transition_post_status')]
    public function onTransitionPostStatus(WordPressEvent $event): void
    {
        [$newStatus, $oldStatus, $post] = $event->args;

        if ($newStatus !== 'publish' || $oldStatus === 'publish') {
            return;
        }

        // Dispatch a custom event and leave the rest to its listeners
        $this->dispatcher->dispatch(new PostPublishedEvent($post, $oldStatus));
    }
}
```

```php
<?php

declare(strict_types=1);

namespace MyPlugin\EventListener;

use WPPack\Component\EventDispatcher\Attribute\AsEventListener;
use WPPack\Component\EventDispatcher\WordPressEvent;

final class AdminSetup
{
    #[AsEventListener(event: 'init')]
    public function registerPostType(WordPressEvent $event): void
    {
        register_post_type('my_plugin_item', [
            'labels' => [
                'name' => 'Items',
                'singular_name' => 'Item',
            ],
            'public' => true,
            'show_in_rest' => true,
        ]);
    }

    #[AsEventListener(event: 'admin_menu')]
    public function addSettingsPage(WordPressEvent $event): void
    {
        add_options_page(
            'My Plugin Settings',
            'My Plugin',
            'manage_options',
            'my-plugin-settings',
            [$this, 'renderSettingsPage'],
        );
    }

    #[AsEventListener(event: 'admin_notices')]
    public function showSetupNotice(WordPressEvent $event): void
    {
        if (get_option('my_plugin_api_key')) {
            return;
        }

        printf(
            '<div class="notice notice-warning"><p>%s</p></div>',
            'My Plugin: please set the API key.',
        );
    }

    public function renderSettingsPage(): void
    {
        // Render the settings page
    }
}
```

### How Auto-Discovery and Binding Work (EventDispatcher)

EventDispatcher listeners are registered as follows:

1. `ServiceDiscovery::discover()` registers every concrete class under `src/` in the container
2. `RegisterEventListenersPass` finds services with `#[AsEventListener]` and `EventSubscriberInterface` implementations
3. At compile time, it adds the calls that register those listeners to the `EventDispatcher` service definition
4. Calling `$container->get(EventDispatcher::class)` in `boot()` creates the `EventDispatcher`, which adds the listeners to WordPress's `$wp_filter`

```
ServiceDiscovery → ContainerBuilder → RegisterEventListenersPass → EventDispatcher → WordPress ($wp_filter)
```

`RegisterEventListenersPass` finds services that have the `#[AsEventListener]` attribute or implement `EventSubscriberInterface`, so you do not have to register listeners one by one. If you never get the `EventDispatcher`, however, no listener is registered.

> Details: [EventDispatcher component](../ja/components/event-dispatcher/README.md) (Japanese)

### Registering Hooks with the Hook Component (Legacy)

> [!NOTE]
> Use the EventDispatcher pattern above for new code. The Hook component is available for compatibility with existing code and for type-safe hook definitions with Named Hook attributes.

1. Add `#[AsHookSubscriber]` to the class
2. Add Named Hook attributes (`#[InitAction]`, `#[AdminMenuAction]`, etc.) to its methods
3. Pass it to `HookDiscovery` in the plugin's `boot()` to register it ([see below](#registering-hook-subscribers))

```php
<?php

declare(strict_types=1);

namespace MyPlugin\Hook;

use WPPack\Component\Hook\Attribute\AsHookSubscriber;
use WPPack\Component\Hook\Attribute\Action\InitAction;
use WPPack\Component\Hook\Attribute\Admin\Action\AdminMenuAction;
use WPPack\Component\Hook\Attribute\Admin\Action\AdminNoticesAction;

#[AsHookSubscriber]
final class AdminSetup
{
    #[InitAction]
    public function registerPostType(): void
    {
        register_post_type('my_plugin_item', [
            'labels' => [
                'name' => 'Items',
                'singular_name' => 'Item',
            ],
            'public' => true,
            'show_in_rest' => true,
        ]);
    }

    #[AdminMenuAction]
    public function addSettingsPage(): void
    {
        add_options_page(
            'My Plugin Settings',
            'My Plugin',
            'manage_options',
            'my-plugin-settings',
            [$this, 'renderSettingsPage'],
        );
    }

    #[AdminNoticesAction]
    public function showSetupNotice(): void
    {
        if (get_option('my_plugin_api_key')) {
            return;
        }

        printf(
            '<div class="notice notice-warning"><p>%s</p></div>',
            'My Plugin: please set the API key.',
        );
    }

    public function renderSettingsPage(): void
    {
        // Render the settings page
    }
}
```

### Registering Hook Subscribers

Register hook subscribers in the plugin's `boot()`:

```php
use MyPlugin\Hook\AdminSetup;
use WPPack\Component\Hook\HookDiscovery;
use WPPack\Component\Hook\HookRegistry;

public function boot(Container $container): void
{
    $registry = new HookRegistry();
    $discovery = new HookDiscovery($registry);

    $discovery->register($container->get(AdminSetup::class));

    $registry->register();
}
```

1. `ServiceDiscovery::discover()` registers every concrete class under `src/` in the container
2. `HookDiscovery::register()` collects the hook methods of the subscriber
3. `HookRegistry::register()` registers them with WordPress's `add_action()` / `add_filter()` (passing a subscriber to `HookDiscovery` after this throws a `LogicException`)

> [!NOTE]
> There are also `HookServiceProvider` and `RegisterHookSubscribersPass`, which find services with `#[AsHookSubscriber]` automatically, but they cannot be used at present: getting `HookDiscovery` throws a `LogicException`. Register subscribers in `boot()` as shown above.

### Named Hook Attributes

The Hook component holds all Named Hook attributes in one place. Lifecycle hooks (`init`, `admin_init`, etc.) are directly under `Hook\Attribute\Action\`, and domain-specific hooks are in a subdirectory per component (`Hook\Attribute\{Name}\`).

```php
// Lifecycle hooks (Hook\Attribute\Action\)
use WPPack\Component\Hook\Attribute\Action\InitAction;
use WPPack\Component\Hook\Attribute\Action\AdminInitAction;

// Admin hooks (Hook\Attribute\Admin\)
use WPPack\Component\Hook\Attribute\Admin\Action\AdminMenuAction;
use WPPack\Component\Hook\Attribute\Admin\Action\AdminEnqueueScriptsAction;
use WPPack\Component\Hook\Attribute\Admin\Action\AdminNoticesAction;

// Plugin hooks (Hook\Attribute\Plugin\)
use WPPack\Component\Hook\Attribute\Plugin\Filter\PluginActionLinksFilter;

// Generic hook attributes (when there is no Named Hook)
use WPPack\Component\Hook\Attribute\Action;
use WPPack\Component\Hook\Attribute\Filter;
```

For hooks without a Named Hook attribute, use the generic `#[Action('hook_name')]` / `#[Filter('hook_name')]`.

> Details: [Hook component](../ja/components/hook/README.md) (Japanese), [Named Hook conventions](../ja/components/hook/named-hook-conventions.md) (Japanese)

## Managing Configuration

### Defining a Configuration Class

Use the `#[Env]`, `#[Option]` and `#[Constant]` attributes of the DI component to define type-safe configuration in a readonly class. Configuration classes are registered by the directory scan like any other service, so they need no marker attribute.

```php
<?php

declare(strict_types=1);

namespace MyPlugin\Config;

use WPPack\Component\DependencyInjection\Attribute\Env;
use WPPack\Component\DependencyInjection\Attribute\Option;
use WPPack\Component\DependencyInjection\Attribute\Constant;

final readonly class PluginConfig
{
    public function __construct(
        #[Env('MY_PLUGIN_API_KEY')]
        public string $apiKey = '',

        #[Option('my_plugin_settings.notification_email')]
        public string $notificationEmail = 'admin@example.com',

        #[Constant('MY_PLUGIN_DEBUG')]
        public bool $debug = false,

        #[Option('my_plugin_settings.max_items')]
        public int $maxItems = 100,
    ) {}
}
```

### Where Values Come From

| Attribute | Source | Use |
|--------------|-------|------|
| `#[Env('NAME')]` | `$_ENV` / `getenv()` | Sensitive data such as API keys and secrets |
| `#[Option('key')]` | `get_option()` | Settings changed in the WordPress admin |
| `#[Constant('NAME')]` | PHP constant | Server-specific settings defined in `wp-config.php` |

`#[Option]` reaches nested values with dot notation. For example, `#[Option('my_plugin_settings.notification_email')]` resolves `get_option('my_plugin_settings')['notification_email']`.

With every attribute, a missing value falls back to the constructor's default value. Without a default value, `#[Option]` and `#[Constant]` throw a `RuntimeException`. `#[Env]` does not throw: a placeholder string that is not the value of the environment variable is passed instead, so always give it a default value.

### Using the Configuration Class

`ServiceDiscovery` registers the configuration class in the container, so other services can use it through constructor injection.

```php
final class ApiIntegration
{
    public function __construct(
        private readonly PluginConfig $config,
    ) {}

    #[AsEventListener(event: 'init')]
    public function connectApi(WordPressEvent $event): void
    {
        if ($this->config->apiKey === '') {
            return;
        }

        // Connect to the API
    }
}
```

> Details: [DependencyInjection component](../ja/components/dependency-injection/README.md) (Japanese)

## Activation and Deactivation

### onActivate() / onDeactivate()

`Kernel::registerPlugin()` registers `onActivate()` and `onDeactivate()` of `PluginInterface` with `register_activation_hook()` / `register_deactivation_hook()`. You do not need to register them in the entry point.

```php
final class MyPlugin extends AbstractPlugin
{
    // ...

    public function onActivate(): void
    {
        // Create a custom table (WPPack\Component\Database\DatabaseManager)
        $db = new DatabaseManager();
        $tableName = $db->prefix() . 'my_plugin_logs';
        $charsetCollate = $db->charsetCollate();

        $sql = "CREATE TABLE {$tableName} (
            id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
            message text NOT NULL,
            created_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (id)
        ) {$charsetCollate};";

        require_once ABSPATH . 'wp-admin/includes/upgrade.php';
        dbDelta($sql);

        // Set the default options
        add_option('my_plugin_settings', [
            'notification_email' => get_option('admin_email'),
            'max_items' => 100,
        ]);

        // Record the version
        update_option('my_plugin_version', '1.0.0');
    }

    public function onDeactivate(): void
    {
        // Clear scheduled events
        wp_clear_scheduled_hook('my_plugin_daily_event');
    }
}
```

### Automatic Registration by the Kernel

Calling `Kernel::registerPlugin(new MyPlugin(__FILE__))` is enough to register `onActivate()` / `onDeactivate()` with the WordPress activation and deactivation hooks, using the plugin file path returned by `PluginInterface::getFile()`. You do not need to call `register_activation_hook()` / `register_deactivation_hook()` yourself.

> [!NOTE]
> In the activation request the plugin is loaded after `init`, so its `register()` and `boot()` do not run. Write `onActivate()` without relying on the DI container. Classes that work on their own, such as `DatabaseManager`, can be created directly as in the example above (this needs `wppack/database`).

## Full Example: A Plugin with a Settings Page

This is a complete implementation of a plugin that has a settings page in the admin and works with the saved settings.

### File Structure

```
my-notification-plugin/
├── my-notification-plugin.php
├── composer.json
├── config/
│   └── services.php
├── src/
│   ├── MyNotificationPlugin.php
│   ├── Config/
│   │   └── NotificationConfig.php
│   ├── Event/
│   │   └── PostPublishedEvent.php
│   ├── EventListener/
│   │   ├── SettingsPageListener.php
│   │   └── SendPublishNotification.php
│   └── Service/
│       └── NotificationSender.php
└── tests/
```

### my-notification-plugin.php

```php
<?php
/**
 * Plugin Name: My Notification Plugin
 * Description: Custom notification system powered by WPPack.
 * Version: 1.0.0
 * Requires PHP: 8.2
 * Requires at least: 7.2
 */

declare(strict_types=1);

if (!defined('ABSPATH')) {
    exit;
}

require_once __DIR__ . '/vendor/autoload.php';

use MyNotificationPlugin\MyNotificationPlugin;
use WPPack\Component\Kernel\Kernel;

Kernel::registerPlugin(new MyNotificationPlugin(__FILE__));
```

### config/services.php

```php
<?php

declare(strict_types=1);

use WPPack\Component\DependencyInjection\Configurator\ContainerConfigurator;

return static function (ContainerConfigurator $services): void {
    $services->defaults()
        ->autowire()
        ->public();

    $services->load('MyNotificationPlugin\\', __DIR__ . '/../src/')
        ->exclude('MyNotificationPlugin.php', 'Event/*');
};
```

### src/MyNotificationPlugin.php

```php
<?php

declare(strict_types=1);

namespace MyNotificationPlugin;

use WPPack\Component\DependencyInjection\Container;
use WPPack\Component\DependencyInjection\ContainerBuilder;
use WPPack\Component\EventDispatcher\DependencyInjection\EventDispatcherServiceProvider;
use WPPack\Component\EventDispatcher\DependencyInjection\RegisterEventListenersPass;
use WPPack\Component\EventDispatcher\EventDispatcher;
use WPPack\Component\Kernel\AbstractPlugin;

final class MyNotificationPlugin extends AbstractPlugin
{
    public function __construct(string $pluginFile)
    {
        parent::__construct($pluginFile);
    }

    public function register(ContainerBuilder $builder): void
    {
        $builder->addServiceProvider(new EventDispatcherServiceProvider());

        $builder->loadConfig(__DIR__ . '/../config/services.php');
    }

    public function getCompilerPasses(): array
    {
        return [
            new RegisterEventListenersPass(),
        ];
    }

    public function boot(Container $container): void
    {
        $container->get(EventDispatcher::class);
    }

    public function onActivate(): void
    {
        add_option('my_notification_settings', [
            'email' => get_option('admin_email'),
            'enabled' => true,
        ]);
    }

    public function onDeactivate(): void {}
}
```

### src/Config/NotificationConfig.php

```php
<?php

declare(strict_types=1);

namespace MyNotificationPlugin\Config;

use WPPack\Component\DependencyInjection\Attribute\Option;

final readonly class NotificationConfig
{
    public function __construct(
        #[Option('my_notification_settings.email')]
        public string $email = '',

        #[Option('my_notification_settings.enabled')]
        public bool $enabled = true,
    ) {}
}
```

### src/Service/NotificationSender.php

```php
<?php

declare(strict_types=1);

namespace MyNotificationPlugin\Service;

use MyNotificationPlugin\Config\NotificationConfig;

final class NotificationSender
{
    public function __construct(
        private readonly NotificationConfig $config,
    ) {}

    public function send(string $subject, string $message): bool
    {
        if (!$this->config->enabled || $this->config->email === '') {
            return false;
        }

        return wp_mail($this->config->email, $subject, $message);
    }
}
```

### src/Event/PostPublishedEvent.php

```php
<?php

declare(strict_types=1);

namespace MyNotificationPlugin\Event;

use WPPack\Component\EventDispatcher\Event;

final class PostPublishedEvent extends Event
{
    public function __construct(
        public readonly \WP_Post $post,
        public readonly string $oldStatus,
    ) {}
}
```

### src/EventListener/SettingsPageListener.php

```php
<?php

declare(strict_types=1);

namespace MyNotificationPlugin\EventListener;

use WPPack\Component\EventDispatcher\Attribute\AsEventListener;
use WPPack\Component\EventDispatcher\WordPressEvent;

final class SettingsPageListener
{
    #[AsEventListener(event: 'admin_init')]
    public function registerSettings(WordPressEvent $event): void
    {
        register_setting('my_notification_settings_group', 'my_notification_settings');

        add_settings_section(
            'my_notification_main',
            'Notification Settings',
            static fn() => null,
            'my-notification-settings',
        );

        add_settings_field(
            'email',
            'Notification Email',
            [$this, 'renderEmailField'],
            'my-notification-settings',
            'my_notification_main',
        );

        add_settings_field(
            'enabled',
            'Enable Notifications',
            [$this, 'renderEnabledField'],
            'my-notification-settings',
            'my_notification_main',
        );
    }

    #[AsEventListener(event: 'admin_menu')]
    public function addMenuPage(WordPressEvent $event): void
    {
        add_options_page(
            'Notification Settings',
            'Notifications',
            'manage_options',
            'my-notification-settings',
            [$this, 'renderPage'],
        );
    }

    public function renderPage(): void
    {
        echo '<div class="wrap">';
        echo '<h1>Notification Settings</h1>';
        echo '<form method="post" action="options.php">';
        settings_fields('my_notification_settings_group');
        do_settings_sections('my-notification-settings');
        submit_button();
        echo '</form>';
        echo '</div>';
    }

    public function renderEmailField(): void
    {
        $options = get_option('my_notification_settings', []);
        $value = $options['email'] ?? '';
        printf(
            '<input type="email" name="my_notification_settings[email]" value="%s" class="regular-text">',
            esc_attr($value),
        );
    }

    public function renderEnabledField(): void
    {
        $options = get_option('my_notification_settings', []);
        $checked = ($options['enabled'] ?? true) ? 'checked' : '';
        // Store 0 when the box is unchecked
        echo '<input type="hidden" name="my_notification_settings[enabled]" value="0">';
        printf(
            '<input type="checkbox" name="my_notification_settings[enabled]" value="1" %s>',
            $checked,
        );
    }
}
```

### src/EventListener/SendPublishNotification.php

```php
<?php

declare(strict_types=1);

namespace MyNotificationPlugin\EventListener;

use MyNotificationPlugin\Event\PostPublishedEvent;
use MyNotificationPlugin\Service\NotificationSender;
use Psr\EventDispatcher\EventDispatcherInterface;
use WPPack\Component\EventDispatcher\Attribute\AsEventListener;
use WPPack\Component\EventDispatcher\WordPressEvent;

final class SendPublishNotification
{
    public function __construct(
        private readonly NotificationSender $sender,
        private readonly EventDispatcherInterface $dispatcher,
    ) {}

    #[AsEventListener(event: 'transition_post_status')]
    public function onTransitionPostStatus(WordPressEvent $event): void
    {
        [$newStatus, $oldStatus, $post] = $event->args;

        if ($newStatus !== 'publish' || $oldStatus === 'publish') {
            return;
        }

        $this->dispatcher->dispatch(new PostPublishedEvent($post, $oldStatus));
    }

    #[AsEventListener(event: PostPublishedEvent::class)]
    public function onPostPublished(PostPublishedEvent $event): void
    {
        $this->sender->send(
            sprintf('New post published: %s', $event->post->post_title),
            sprintf('A new post "%s" has been published.', $event->post->post_title),
        );
    }
}
```

This example uses the following WPPack patterns:

- **PluginInterface** — lifecycle management and service registration
- **services.php + ContainerConfigurator** — Symfony-style service configuration
- **Directory scan** — discovers and registers the classes under `src/`
- **#[Option]** — reads settings from WordPress options in a type-safe way
- **EventDispatcher + `#[AsEventListener]`** — declarative listeners for WordPress hooks and custom events
- **Custom event** — a type-safe domain event, `PostPublishedEvent`
- **WordPressEvent** — an event object that carries the arguments of a WordPress hook (`$event->args`)
- **Constructor injection** — configuration and services are injected automatically
