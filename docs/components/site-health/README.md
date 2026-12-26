# SiteHealth

English | [日本語](../../ja/components/site-health/README.md)

Adds your own tests and debug information to Site Health in WordPress.

## Where to start

| Goal | Page |
|---|---|
| Add a test | [Create your first test](#create-your-first-test) on this page |
| Add a test that takes time | [Add an async test](#add-an-async-test) on this page |
| Add entries to the "Info" tab | [Add debug information](#add-debug-information) on this page |
| Register from the DI container of a plugin | [Use the DI container](#use-the-di-container) on this page |
| Use the Site Health hooks | [SiteHealth named hook attributes](../hook/site-health.md) |
| Look up the arguments, methods and exceptions | [Reference](reference.md) |

## Installation

```bash
composer require wppack/site-health
```

## Create your first test

### 1. Define the test

Implement `HealthCheckInterface` and set the ID, the name and the label of the badge with `#[AsHealthCheck]`. `run()` returns the result of the test.

This example uses [Cache](../cache/README.md) (`wppack/cache`) to check that the object cache works.

```php
use WPPack\Component\Cache\CacheManager;
use WPPack\Component\SiteHealth\Attribute\AsHealthCheck;
use WPPack\Component\SiteHealth\HealthCheckInterface;
use WPPack\Component\SiteHealth\Result;

#[AsHealthCheck(
    id: 'cache_status',
    label: 'Object Cache Status',
    category: 'performance',
)]
final class CacheStatusCheck implements HealthCheckInterface
{
    public function __construct(
        private readonly CacheManager $cache,
    ) {}

    public function run(): Result
    {
        if (!wp_using_ext_object_cache()) {
            return Result::recommended(
                label: __('No persistent object cache', 'my-plugin'),
                description: __('Consider installing a persistent object cache for better performance.', 'my-plugin'),
            );
        }

        $this->cache->set('site_health_probe', 1, 'my-plugin');

        if ($this->cache->get('site_health_probe', 'my-plugin') !== 1) {
            return Result::critical(
                label: __('Object cache is not working', 'my-plugin'),
                description: __('A value written to the object cache could not be read back.', 'my-plugin'),
            );
        }

        return Result::good(
            label: __('Persistent object cache is active', 'my-plugin'),
            description: __('Your site is using a persistent object cache.', 'my-plugin'),
        );
    }
}
```

### 2. Register the test

Add the test to `SiteHealthRegistry` and call `register()`.

```php
use WPPack\Component\Cache\CacheManager;
use WPPack\Component\SiteHealth\SiteHealthRegistry;

add_action('init', static function (): void {
    $registry = new SiteHealthRegistry();
    $registry
        ->add(new CacheStatusCheck(new CacheManager()))
        ->register();
});
```

Add all tests before you call `register()`.

## Test results

Create the result with the method for its severity.

| Method | WordPress status | Badge color |
|---|---|---|
| `Result::good()` | `good` | `green` |
| `Result::recommended()` | `recommended` | `orange` |
| `Result::critical()` | `critical` | `red` |

`actions` takes HTML such as a link that helps to fix the problem.

```php
return Result::critical(
    label: __('Database needs optimization', 'my-plugin'),
    description: __('Your database has more than 100 MB of overhead.', 'my-plugin'),
    actions: sprintf(
        '<a href="%s">%s</a>',
        esc_url(admin_url('tools.php')),
        esc_html__('Optimize Database', 'my-plugin'),
    ),
);
```

## Add an async test

For a test that takes time, such as a connection to another server, set `async: true`. It runs in an AJAX request after the Site Health screen is displayed. This example uses [HttpClient](../http-client/README.md) (`wppack/http-client`).

```php
use WPPack\Component\HttpClient\Exception\ConnectionException;
use WPPack\Component\HttpClient\HttpClient;
use WPPack\Component\SiteHealth\Attribute\AsHealthCheck;
use WPPack\Component\SiteHealth\HealthCheckInterface;
use WPPack\Component\SiteHealth\Result;

#[AsHealthCheck(
    id: 'external_api_connectivity',
    label: 'External API Connectivity',
    category: 'security',
    async: true,
)]
final class ExternalApiCheck implements HealthCheckInterface
{
    public function __construct(
        private readonly HttpClient $httpClient,
    ) {}

    public function run(): Result
    {
        try {
            $response = $this->httpClient->get('https://api.example.com/health');
        } catch (ConnectionException $e) {
            return Result::recommended(
                label: __('Cannot reach external API', 'my-plugin'),
                description: esc_html($e->getMessage()),
            );
        }

        if ($response->failed()) {
            return Result::recommended(
                label: __('External API returned an error', 'my-plugin'),
                description: sprintf(__('Status code: %d', 'my-plugin'), $response->status()),
            );
        }

        return Result::good(
            label: __('External API is reachable', 'my-plugin'),
            description: __('Connection to external API is working.', 'my-plugin'),
        );
    }
}
```

Async tests also run in the scheduled check of WordPress (WP-Cron). Call `SiteHealthRegistry::register()` on a hook such as `init`, so that the tests are registered both in AJAX requests and in WP-Cron.

## Add debug information

Implement `DebugSectionInterface` and set the section with `#[AsDebugInfo]`. It is registered in the same way as a test.

```php
use WPPack\Component\SiteHealth\Attribute\AsDebugInfo;
use WPPack\Component\SiteHealth\DebugSectionInterface;

#[AsDebugInfo(
    section: 'my-plugin',
    label: 'My Plugin',
)]
final class MyPluginDebugInfo implements DebugSectionInterface
{
    public function getFields(): array
    {
        return [
            'version' => [
                'label' => __('Version', 'my-plugin'),
                'value' => MY_PLUGIN_VERSION,
            ],
            'cache_backend' => [
                'label' => __('Cache Backend', 'my-plugin'),
                'value' => wp_using_ext_object_cache() ? 'persistent' : 'default',
            ],
            'api_status' => [
                'label' => __('API Status', 'my-plugin'),
                'value' => get_option('my_plugin_api_status', 'unknown'),
                'private' => true,
            ],
        ];
    }
}
```

| Field key | Required | Description |
|---|---|---|
| `label` | Yes | The name of the entry |
| `value` | Yes | The value shown on the screen |
| `debug` | No | The value copied to the clipboard |
| `private` | No | If `true`, the entry is left out of the information copied to the clipboard |

## Use the DI container

Add `SiteHealthServiceProvider` to get `SiteHealthRegistry` from the container. Tests are not discovered automatically: in a plugin that uses [Kernel](../kernel/README.md), add them in `boot()`.

```php
use WPPack\Component\Cache\CacheManager;
use WPPack\Component\DependencyInjection\Container;
use WPPack\Component\DependencyInjection\ContainerBuilder;
use WPPack\Component\HttpClient\HttpClient;
use WPPack\Component\Kernel\AbstractPlugin;
use WPPack\Component\SiteHealth\DependencyInjection\SiteHealthServiceProvider;
use WPPack\Component\SiteHealth\SiteHealthRegistry;

final class MyPlugin extends AbstractPlugin
{
    public function register(ContainerBuilder $builder): void
    {
        $builder->addServiceProvider(new SiteHealthServiceProvider());

        $builder->register(CacheManager::class);
        $builder->register(HttpClient::class);

        $builder->register(CacheStatusCheck::class)->autowire();
        $builder->register(ExternalApiCheck::class)->autowire();
        $builder->register(MyPluginDebugInfo::class);
    }

    public function boot(Container $container): void
    {
        $container->get(SiteHealthRegistry::class)
            ->add($container->get(CacheStatusCheck::class))
            ->add($container->get(ExternalApiCheck::class))
            ->add($container->get(MyPluginDebugInfo::class))
            ->register();
    }
}
```
