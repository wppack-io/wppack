# SiteHealth component

English | [日本語](../../ja/components/site-health/README.md)

**Package:** `wppack/site-health`
**Namespace:** `WPPack\Component\SiteHealth\`
**Category:** Admin

An attribute-based component for registering and managing WordPress Site Health checks (the `site_status_tests` and `debug_information` filters).

## Installation

```bash
composer require wppack/site-health
```

## Basic concepts

### Before (traditional WordPress)

```php
add_filter('site_status_tests', 'my_custom_site_health_tests');
function my_custom_site_health_tests($tests) {
    $tests['direct']['my_custom_test'] = [
        'label' => __('My Custom Test'),
        'test' => 'my_custom_health_check_function',
    ];
    return $tests;
}

function my_custom_health_check_function() {
    $result = [
        'label' => __('My Custom Check'),
        'status' => 'good',
        'badge' => [
            'label' => __('Performance'),
            'color' => 'green',
        ],
        'description' => '<p>' . __('The custom check passed.') . '</p>',
        'actions' => '',
        'test' => 'my_custom_test',
    ];

    if (some_condition_fails()) {
        $result['status'] = 'critical';
        $result['badge']['color'] = 'red';
        $result['description'] = '<p>' . __('The check failed!') . '</p>';
    }

    return $result;
}
```

### After (WPPack)

```php
use WPPack\Component\SiteHealth\HealthCheckInterface;
use WPPack\Component\SiteHealth\Attribute\AsHealthCheck;
use WPPack\Component\SiteHealth\Result;

#[AsHealthCheck(
    id: 'my_custom_test',
    label: 'My Custom Test',
    category: 'performance',
)]
class MyCustomCheck implements HealthCheckInterface
{
    public function run(): Result
    {
        if (some_condition_fails()) {
            return Result::critical(
                label: __('The check failed!', 'my-plugin'),
                description: __('Please fix this issue.', 'my-plugin'),
            );
        }

        return Result::good(
            label: __('My Custom Check', 'my-plugin'),
            description: __('The custom check passed.', 'my-plugin'),
        );
    }
}
```

## Quick start

### Registering a custom health check

```php
use WPPack\Component\Database\DatabaseManager;
use WPPack\Component\SiteHealth\HealthCheckInterface;
use WPPack\Component\SiteHealth\Attribute\AsHealthCheck;
use WPPack\Component\SiteHealth\Result;

#[AsHealthCheck(
    id: 'database_optimization',
    label: 'Database Optimization',
    category: 'performance',
)]
class DatabaseOptimizationCheck implements HealthCheckInterface
{
    public function __construct(
        private readonly DatabaseManager $db,
    ) {}

    public function run(): Result
    {
        $overhead = (int) $this->db->fetchOne(
            "SELECT SUM(DATA_FREE) FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE()"
        );

        $overheadMb = round($overhead / 1024 / 1024, 2);

        if ($overheadMb > 100) {
            return Result::critical(
                label: __('Database needs optimization', 'my-plugin'),
                description: sprintf(
                    __('Your database has %sMB of overhead.', 'my-plugin'),
                    $overheadMb
                ),
                actions: sprintf(
                    '<a href="%s">%s</a>',
                    admin_url('tools.php'),
                    __('Optimize Database', 'my-plugin')
                ),
            );
        }

        if ($overheadMb > 50) {
            return Result::recommended(
                label: __('Database could be optimized', 'my-plugin'),
                description: sprintf(
                    __('Your database has %sMB of overhead.', 'my-plugin'),
                    $overheadMb
                ),
            );
        }

        return Result::good(
            label: __('Database is optimized', 'my-plugin'),
            description: __('No significant overhead detected.', 'my-plugin'),
        );
    }
}
```

Parameters of `#[AsHealthCheck]`:

| Parameter | Type | Default | Description |
|-----------|------|-----------|------|
| `id` | `string` | (required) | Test ID |
| `label` | `string` | (required) | Test name |
| `category` | `string` | (required) | Label shown in the badge. The value is output as is |
| `async` | `bool` | `false` | Register as an asynchronous test |

### Asynchronous health checks

WordPress also supports asynchronous tests (the `async` category):

```php
use WPPack\Component\HttpClient\HttpClient;
use WPPack\Component\HttpClient\Exception\ConnectionException;
use WPPack\Component\SiteHealth\Attribute\AsHealthCheck;
use WPPack\Component\SiteHealth\HealthCheckInterface;
use WPPack\Component\SiteHealth\Result;

#[AsHealthCheck(
    id: 'external_api_connectivity',
    label: 'External API Connectivity',
    category: 'security',
    async: true,
)]
class ExternalApiCheck implements HealthCheckInterface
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
                description: $e->getMessage(),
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

`SiteHealthRegistry` registers only `async_direct_test`, which the scheduled WordPress check (cron) runs directly. The Site Health screen calls asynchronous tests through the AJAX action `health-check-{id}` (the first `_` in `id` is replaced with `-`), but no handler is registered for it. To show the result on the screen as well, register the handler yourself:

```php
use WPPack\Component\HttpClient\HttpClient;

add_action('wp_ajax_health-check-external-api_connectivity', function (): void {
    check_ajax_referer('health-check-site-status');

    if (!current_user_can('view_site_health_checks')) {
        wp_send_json_error();
    }

    $check = new ExternalApiCheck(new HttpClient());
    wp_send_json_success($check->run()->toArray('external_api_connectivity', 'security'));
});
```

### Adding debug information

Add a custom section to the Site Health "Info" tab in WordPress (the `debug_information` filter):

```php
use WPPack\Component\SiteHealth\Attribute\AsDebugInfo;
use WPPack\Component\SiteHealth\DebugSectionInterface;

#[AsDebugInfo(
    section: 'my-plugin',
    label: 'My Plugin',
)]
class MyPluginDebugInfo implements DebugSectionInterface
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

Parameters of `#[AsDebugInfo]`:

| Parameter | Type | Default | Description |
|-----------|------|-----------|------|
| `section` | `string` | (required) | Section key |
| `label` | `string` | (required) | Section heading |
| `description` | `?string` | `null` | Description shown below the heading |
| `showCount` | `bool` | `false` | Show the number of fields in the heading |
| `private` | `bool` | `false` | Exclude the whole section from the information copied to the clipboard |

Besides `label` and `value`, a field accepts `debug`, the value used when copying, and `private`, which excludes the field from the copy.

### Check with dependency injection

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
class CacheStatusCheck implements HealthCheckInterface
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

## Result class

The `Result` class is an object-oriented wrapper for the WordPress health check result array:

```php
use WPPack\Component\SiteHealth\Result;

// Factory method for each status
Result::good(label: '...', description: '...');
Result::recommended(label: '...', description: '...');
Result::critical(label: '...', description: '...');

// With actions (a link that explains the fix)
Result::critical(
    label: '...',
    description: '...',
    actions: '<a href="...">Fix this</a>',
);
```

Maps directly to the WordPress status values:

| Method | WordPress status | Badge color |
|---------|-------------------|------------|
| `Result::good()` | `good` | `green` |
| `Result::recommended()` | `recommended` | `orange` |
| `Result::critical()` | `critical` | `red` |

Read the values with `getStatus()` / `getLabel()` / `getDescription()` / `getActions()`. `toArray(string $test, string $badgeLabel)` returns the array in the WordPress format.

## Hook attributes

→ See [Hook component — SiteHealth](../hook/site-health.md) for details.

## Registering health checks

### SiteHealthRegistry (standalone)

Without a DI container, you can register health checks and debug information directly with `SiteHealthRegistry`.

```php
use WPPack\Component\Cache\CacheManager;
use WPPack\Component\Database\DatabaseManager;
use WPPack\Component\HttpClient\HttpClient;
use WPPack\Component\SiteHealth\SiteHealthRegistry;

add_action('init', function () {
    $registry = new SiteHealthRegistry();
    $registry
        ->add(new DatabaseOptimizationCheck(new DatabaseManager()))
        ->add(new CacheStatusCheck(new CacheManager()))
        ->add(new ExternalApiCheck(new HttpClient()))
        ->add(new MyPluginDebugInfo())
        ->register();
});
```

`add()` has a fluent interface and accepts both `HealthCheckInterface` and `DebugSectionInterface`. Each object needs the matching attribute (`#[AsHealthCheck]` / `#[AsDebugInfo]`); without it, `InvalidArgumentException` is thrown.

`register()` calls `add_filter('site_status_tests', ...)` and `add_filter('debug_information', ...)` internally. It is idempotent, so calling it more than once is safe. Calling `add()` after `register()` throws `LogicException`.

### With the DI container

`SiteHealthServiceProvider` registers `SiteHealthRegistry` in the container. Checks are not discovered automatically, so add them in the plugin's `boot()`.

```php
use WPPack\Component\Cache\CacheManager;
use WPPack\Component\Database\DatabaseManager;
use WPPack\Component\DependencyInjection\Container;
use WPPack\Component\DependencyInjection\ContainerBuilder;
use WPPack\Component\HttpClient\HttpClient;
use WPPack\Component\Kernel\AbstractPlugin;
use WPPack\Component\SiteHealth\DependencyInjection\SiteHealthServiceProvider;
use WPPack\Component\SiteHealth\SiteHealthRegistry;

class MyPlugin extends AbstractPlugin
{
    public function register(ContainerBuilder $builder): void
    {
        $builder->addServiceProvider(new SiteHealthServiceProvider());

        $builder->register(DatabaseManager::class);
        $builder->register(CacheManager::class);
        $builder->register(HttpClient::class);

        $builder->register(DatabaseOptimizationCheck::class)->autowire();
        $builder->register(CacheStatusCheck::class)->autowire();
        $builder->register(ExternalApiCheck::class)->autowire();
        $builder->register(MyPluginDebugInfo::class)->autowire();
    }

    public function boot(Container $container): void
    {
        $container->get(SiteHealthRegistry::class)
            ->add($container->get(DatabaseOptimizationCheck::class))
            ->add($container->get(CacheStatusCheck::class))
            ->add($container->get(ExternalApiCheck::class))
            ->add($container->get(MyPluginDebugInfo::class))
            ->register();
    }
}
```

## When to use this component

**Good fit:**
- Integrating the state of a plugin into Site Health
- Checking server environment requirements
- Monitoring connections to databases and external services
- Providing debug information

**Consider an alternative:**
- Internal checks that do not need to appear in Site Health
- Real-time monitoring (use an external monitoring tool)

## Main classes

| Class | Description |
|-------|------|
| `HealthCheckInterface` | Health check contract |
| `Result` | Wrapper for a test result |
| `DebugSectionInterface` | Debug information section contract |
| `Status` | Status enum (`Good` / `Recommended` / `Critical`) |
| `SiteHealthRegistry` | Registers health checks and debug information |
| `DependencyInjection\SiteHealthServiceProvider` | DI registration of `SiteHealthRegistry` |
| `Attribute\AsHealthCheck` | Health check registration attribute |
| `Attribute\AsDebugInfo` | Debug information registration attribute |
| `Exception\InvalidArgumentException` | An object without the attribute was passed to `add()` |
| `Exception\LogicException` | `add()` was called after `register()` |

## Dependencies

### Recommended
- **DependencyInjection component** — for injecting services
