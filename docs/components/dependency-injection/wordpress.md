# Using it in WordPress

English | [日本語](../../ja/components/dependency-injection/wordpress.md)

The [Kernel](../kernel/README.md) creates one container for the whole of WordPress. Plugins and themes register with the Kernel and add their services to the same container.

## Lifecycle of the container

| Phase | Object | Operations | Timing |
|---|---|---|---|
| Register | `ContainerBuilder` | `register()`, `loadConfig()`, `addCompilerPass()` | `init` (priority 0) |
| Compile | `ContainerBuilder` → `Container` | `compile()` | `init` (priority 0) |
| Run | `Container` (read-only) | `get()`, `has()` | After compiling |

Register plugins and themes with the Kernel before `init`. For the relation to the loading of WordPress, see the [Kernel reference](../kernel/reference.md).

## Using it in plugins and themes

Register the services in `register()` of a class that extends `AbstractPlugin`. For a theme, use `AbstractTheme`.

```php
// MyPlugin.php
use WPPack\Component\DependencyInjection\Container;
use WPPack\Component\DependencyInjection\ContainerBuilder;
use WPPack\Component\Kernel\AbstractPlugin;

final class MyPlugin extends AbstractPlugin
{
    public function register(ContainerBuilder $builder): void
    {
        $builder->loadConfig(__DIR__ . '/config/services.php');
    }

    public function getCompilerPasses(): array
    {
        return [new RegisterNotificationChannelsPass()];
    }

    public function boot(Container $container): void
    {
        // Initialization after the container is compiled
    }
}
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

For how to register plugins and themes with the Kernel, see [Kernel](../kernel/README.md).

## Injecting WordPress objects

`WordPressServiceProvider` registers the global variables of WordPress as services. You can inject them without `global $wpdb`, and replace them with mocks in tests.

```php
use WPPack\Component\DependencyInjection\WordPress\WordPressServiceProvider;

$builder->addServiceProvider(new WordPressServiceProvider());
```

```php
final class UserRepository
{
    public function __construct(
        private readonly \wpdb $wpdb,
    ) {}

    public function find(int $id): ?object
    {
        return $this->wpdb->get_row($this->wpdb->prepare(
            "SELECT * FROM {$this->wpdb->users} WHERE ID = %d",
            $id,
        ));
    }
}
```

| Service ID | Class | Injection by type |
|---|---|---|
| `wpdb` | `wpdb` | Yes |
| `wp_filesystem` | `WP_Filesystem_Base` | Yes |
| `wp` | `WP` | Yes |
| `wp_rewrite` | `WP_Rewrite` | Yes |
| `wp_the_query` | `WP_Query` | No (use the ID) |
| `wp_query` | `WP_Query` | No (use the ID) |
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

Inject a service by its ID with `new Reference('wp_query')` or `#[Autowire(service: 'wp_query')]`.

If the global variable is not initialized when you get the service, a `RuntimeException` is thrown. Call `WP_Filesystem()` before you get `wp_filesystem`.

### Registering with your own factory

Register objects that are not in the list with a [factory](service-creation.md#creating-with-a-factory).

```php
final class WordPressFactory
{
    public static function getCurrentUser(): \WP_User
    {
        return wp_get_current_user();
    }
}

$builder->register(\WP_User::class)
    ->setFactory([WordPressFactory::class, 'getCurrentUser']);
```
