# Plugin Development

English | [日本語](../ja/guides/plugin-development.md)

How to build a WordPress plugin with WPPack. The guide builds a plugin that sends an email when a post is published, and explains how the parts of a plugin fit together. The component pages describe each feature in detail.

## Where to start

| Goal | Page |
|---|---|
| Build a plugin from scratch | [Create a notification plugin](#create-a-notification-plugin) on this page |
| See where the classes of each feature go | [Directory structure](#directory-structure) on this page |
| Choose where a setting comes from | [Sources of configuration values](#sources-of-configuration-values) on this page |
| Handle WordPress hooks | [Registering events and hooks](#registering-events-and-hooks) on this page |
| Create tables or do other work on activation | [Activation and deactivation](#activation-and-deactivation) on this page |
| Prevent vulnerabilities | [Plugin security](security.md) |

## Components

| Component | Role |
|---|---|
| [Kernel](../components/kernel/README.md) | Registers and boots the plugin |
| [DependencyInjection](../components/dependency-injection/README.md) | Registers services and resolves their dependencies |
| [EventDispatcher](../components/event-dispatcher/README.md) | Handles events and WordPress hooks |

Add these components as needed.

| Component | Purpose |
|---|---|
| [Admin](../components/admin/README.md) | Admin pages |
| [Setting](../components/setting/README.md) | Settings pages |
| [Rest](../components/rest/README.md) | REST API endpoints |
| [Console](../components/console/README.md) | WP-CLI commands |
| [Plugin](../components/plugin/README.md) | Hooks for plugin management |
| [Hook](../components/hook/README.md) | Hook registration with attributes |

## Create a notification plugin

The plugin notifies the email address entered on its settings page when a post is published.

```
my-notification-plugin/
├── my-notification-plugin.php          # Main file
├── composer.json
├── config/
│   └── services.php                    # Service configuration
└── src/
    ├── MyNotificationPlugin.php        # Plugin class
    ├── Config/
    │   └── NotificationConfig.php
    ├── Event/
    │   └── PostPublishedEvent.php
    ├── EventListener/
    │   ├── SendPublishNotification.php
    │   └── SettingsPageListener.php
    └── Service/
        └── NotificationSender.php
```

### 1. Define the package

`composer.json`:

```json
{
    "name": "my-vendor/my-notification-plugin",
    "type": "wordpress-plugin",
    "require": {
        "php": "^8.2",
        "wppack/kernel": "^1.0",
        "wppack/event-dispatcher": "^1.0"
    },
    "autoload": {
        "psr-4": {
            "MyNotificationPlugin\\": "src/"
        }
    }
}
```

### 2. Register the plugin in the main file

The main file only loads the autoloader and registers the plugin with the Kernel.

`my-notification-plugin.php`:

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

The Kernel boots the plugin on the `init` hook with priority 0.

### 3. Define the plugin class

`src/MyNotificationPlugin.php`:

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
    public function register(ContainerBuilder $builder): void
    {
        $builder->addServiceProvider(new EventDispatcherServiceProvider());
        $builder->loadConfig(__DIR__ . '/../config/services.php');
    }

    public function getCompilerPasses(): array
    {
        return [new RegisterEventListenersPass()];
    }

    public function boot(Container $container): void
    {
        // Creating the EventDispatcher registers the listeners with WordPress
        $container->get(EventDispatcher::class);
    }

    public function onActivate(): void
    {
        add_option('my_notification_settings', [
            'email' => get_option('admin_email'),
            'enabled' => true,
        ]);
    }
}
```

| Method | Role |
|---|---|
| `register()` | Registers services and parameters with the container |
| `getCompilerPasses()` | Returns the passes to run when the container is compiled. Here, it finds and registers the listeners |
| `boot()` | Initializes the plugin after the container is compiled |
| `onActivate()` / `onDeactivate()` | Run on activation and deactivation |

See the [Kernel reference](../components/kernel/reference.md#plugininterface) for details.

### 4. Register the services

`config/services.php`:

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

`load()` registers every concrete class under `src/` as a service. The plugin class and the event classes have constructor arguments that the container cannot resolve, so `exclude()` leaves them out. Otherwise, compiling the container throws an exception.

### 5. Define a class for the settings

`src/Config/NotificationConfig.php`:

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

### 6. Define the service that sends the notification

The settings class is injected through the constructor.

`src/Service/NotificationSender.php`:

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

### 7. Define the event and its listener

`src/Event/PostPublishedEvent.php`:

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

One listener method detects the publication on the WordPress `transition_post_status` hook and dispatches `PostPublishedEvent`. The other listens to that event and sends the notification.

`src/EventListener/SendPublishNotification.php`:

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

### 8. Add the settings page

This example uses the WordPress Settings API directly. To define settings pages as classes, use the [Setting](../components/setting/README.md) component.

`src/EventListener/SettingsPageListener.php`:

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
        printf(
            '<input type="email" name="my_notification_settings[email]" value="%s" class="regular-text">',
            esc_attr($options['email'] ?? ''),
        );
    }

    public function renderEnabledField(): void
    {
        $options = get_option('my_notification_settings', []);
        // Saves 0 when the box is unchecked
        echo '<input type="hidden" name="my_notification_settings[enabled]" value="0">';
        printf(
            '<input type="checkbox" name="my_notification_settings[enabled]" value="1" %s>',
            ($options['enabled'] ?? true) ? 'checked' : '',
        );
    }
}
```

## Directory structure

Classes go into one directory per feature. Create only the directories that you need.

```
my-plugin/
├── my-plugin.php          # Main file
├── composer.json
├── config/
│   └── services.php       # Service configuration
├── src/
│   ├── MyPlugin.php       # Plugin class
│   ├── Config/            # Settings classes
│   ├── Service/           # Business logic
│   ├── Admin/
│   │   └── Page/          # Admin pages
│   ├── Ajax/
│   │   └── Handler/       # Ajax handlers
│   ├── Command/           # WP-CLI commands
│   ├── DashboardWidget/   # Dashboard widgets
│   ├── Event/             # Event classes
│   ├── EventListener/     # Event listeners
│   ├── Hook/
│   │   └── Subscriber/    # Hook subscribers (Hook component)
│   ├── Rest/
│   │   └── Controller/    # REST API controllers
│   ├── Routing/
│   │   └── Controller/    # Front-end controllers
│   ├── Setting/
│   │   └── Page/          # Settings pages
│   ├── Shortcode/         # Shortcodes
│   └── Widget/            # Widgets
└── tests/
```

These pages describe service registration in detail.

| Goal | Page |
|---|---|
| Exclude a class from automatic registration | [Excluding a class](../components/dependency-injection/services.md#excluding-a-class) |
| Bind an interface to an implementation | [Binding an interface to an implementation](../components/dependency-injection/services.md#binding-an-interface-to-an-implementation) |
| Set the plugin path or URL as a parameter | [Parameters](../components/dependency-injection/values.md#parameters) |

## Sources of configuration values

Attributes on constructor parameters read the configuration values.

| Attribute | Source | Purpose |
|---|---|---|
| `#[Env('NAME')]` | Environment variable | API keys and other secrets |
| `#[Option('key')]` | WordPress option | Settings changed in the admin area |
| `#[Constant('NAME')]` | PHP constant | Server-specific settings defined in `wp-config.php` |

```php
use WPPack\Component\DependencyInjection\Attribute\Constant;
use WPPack\Component\DependencyInjection\Attribute\Env;
use WPPack\Component\DependencyInjection\Attribute\Option;

final readonly class PluginConfig
{
    public function __construct(
        #[Env('MY_PLUGIN_API_KEY')]
        public string $apiKey = '',

        #[Option('my_plugin_settings.max_items')]
        public int $maxItems = 100,

        #[Constant('MY_PLUGIN_DEBUG')]
        public bool $debug = false,
    ) {}
}
```

See [How values are resolved](../components/dependency-injection/values.md#how-values-are-resolved) for what happens when a value does not exist.

## Registering Events and Hooks

New plugins should use EventDispatcher. Choose the method by the hook or event to handle.

| Target | Method |
|---|---|
| Hooks that fire before the boot, such as `plugins_loaded` | Call `add_action()` / `add_filter()` in the main file |
| WordPress hooks from `init` on | Pass the hook name to `#[AsEventListener]` ([WordPress hooks](../components/event-dispatcher/wordpress-hooks.md)) |
| Events of your own, notifications between components | Define an event class and pass it to `#[AsEventListener]` ([Listeners](../components/event-dispatcher/listeners.md)) |

Listeners are registered with WordPress as follows. They are not registered unless `boot()` gets the `EventDispatcher`.

```mermaid
flowchart LR
    n1["load()<br/>registers the classes in src/"]
    n2["RegisterEventListenersPass<br/>finds #[AsEventListener]"]
    n3["EventDispatcher<br/>fetched in boot()"]
    n4["WordPress hooks"]
    n1 --> n2 --> n3 --> n4
```

### Using the Hook component

Use the [Hook](../components/hook/README.md) component (`wppack/hook`) for compatibility with existing code, or to use an attribute per hook such as `#[InitAction]`.

```php
use WPPack\Component\Hook\Attribute\Action\InitAction;
use WPPack\Component\Hook\Attribute\AsHookSubscriber;

#[AsHookSubscriber]
final class PostTypeRegistrar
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
}
```

In the plugin class, add `HookServiceProvider` and `RegisterHookSubscribersPass`, and get the `HookDiscovery` in `boot()`. See [Register with the DI container](../components/hook/README.md#register-with-the-di-container) for the steps.

## Activation and deactivation

`Kernel::registerPlugin()` registers `onActivate()` and `onDeactivate()` with the WordPress activation and deactivation hooks. You do not need to call `register_activation_hook()`.

During the activation request, the plugin is loaded after `init`, so `register()` and `boot()` do not run. Write `onActivate()` without depending on the container.

This example creates a `DatabaseManager` (`wppack/database`) directly, then creates a custom table and the default options.

```php
use WPPack\Component\Database\DatabaseManager;

public function onActivate(): void
{
    $db = new DatabaseManager();

    require_once ABSPATH . 'wp-admin/includes/upgrade.php';
    dbDelta("CREATE TABLE {$db->prefix()}my_plugin_logs (
        id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
        message text NOT NULL,
        created_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
        PRIMARY KEY  (id)
    ) {$db->charsetCollate()};");

    add_option('my_plugin_settings', ['max_items' => 100]);
    update_option('my_plugin_version', '1.0.0');
}

public function onDeactivate(): void
{
    wp_clear_scheduled_hook('my_plugin_daily_event');
}
```

See [Creating tables](../components/database/schema.md) for defining tables as classes.
