# Debug

English | [日本語](../../ja/components/debug/README.md)

A component that adds a debug toolbar and an error page to WordPress development environments. For each request, it collects information such as queries, memory, execution time, cache and emails, and shows it at the bottom of the page.

> [!WARNING]
> **This component is for development environments only.**
>
> - **Never use it in production.** It is disabled automatically when `wp_get_environment_type() === 'production'`.
> - The collected data can contain **confidential information** such as request headers, POST parameters and database queries. Known sensitive keys such as passwords and tokens are masked automatically, but this does not cover every case.
> - Set `ipWhitelist` and `roleWhitelist` to restrict access.
> - In staging environments, we recommend `enabled: false` by default and turning it on only when needed.

## Where to start

| Goal | Page |
|---|---|
| Use it as a WordPress plugin | [DebugPlugin](../../plugins/debug-plugin.md) |
| Register it in a DI container and show the toolbar | [Showing the toolbar](#showing-the-toolbar) on this page |
| Restrict the IP addresses and roles that can see it | [Configuration](#configuration) on this page |
| Measure the execution time of a closure | [Measuring a closure](#measuring-a-closure) on this page |
| Look up how exceptions, `wp_die()` and redirects are shown | [Error pages](error-pages.md) |
| Look up the collected data, or collect your own | [Data collectors](collectors.md) |
| Add your own panel, or show Debug Bar extensions | [Toolbar](toolbar.md) |
| Show logs and PHP errors in the toolbar | [Integration with Logger](logger.md) |
| Look up compiler passes and classes | [Reference](reference.md) |

## Installation

```bash
composer require wppack/debug
```

PHP 8.2 or later and WordPress 7.2 or later are required. Add the following packages for the features you use.

| Package | Feature |
|---|---|
| `wppack/dependency-injection` | Registration in a DI container, and detection of `#[AsDataCollector]` and `#[AsPanelRenderer]` |
| `wppack/logger` | [Showing logs and PHP errors](logger.md) |
| `wppack/database` | Collecting database queries |
| `wppack/cache` | Collecting cache operations |
| `wppack/http-foundation` | Uses the status code of an `HttpException` as the HTTP status of the error page |
| `psr/log` | Logs internal errors of `ExceptionHandler` and `WpDieHandler` |

## Showing the toolbar

If you activate [DebugPlugin](../../plugins/debug-plugin.md), all of the following is done for you. To integrate the component yourself, register it in a DI container.

```php
use WPPack\Component\Debug\DebugConfig;
use WPPack\Component\Debug\DependencyInjection\DebugServiceProvider;
use WPPack\Component\Debug\DependencyInjection\InjectContainerSnapshotPass;
use WPPack\Component\Debug\DependencyInjection\RegisterDataCollectorsPass;
use WPPack\Component\Debug\DependencyInjection\RegisterPanelRenderersPass;
use WPPack\Component\Debug\ErrorHandler\ExceptionHandler;
use WPPack\Component\Debug\Toolbar\ToolbarSubscriber;
use WPPack\Component\DependencyInjection\ContainerBuilder;

$builder = new ContainerBuilder();
$builder->addServiceProvider(new DebugServiceProvider());

// The DebugConfig registered by DebugServiceProvider has the defaults (disabled), so override it
$builder->register(DebugConfig::class)
    ->setArgument('$enabled', true)
    ->setArgument('$showToolbar', true);

$builder->addCompilerPass(new RegisterDataCollectorsPass());
$builder->addCompilerPass(new RegisterPanelRenderersPass());
$builder->addCompilerPass(new InjectContainerSnapshotPass());
$container = $builder->compile();

// Register the hooks and handlers explicitly
$container->get(ToolbarSubscriber::class)->register();
$container->get(ExceptionHandler::class)->register();
```

The toolbar is output on `wp_footer` and `admin_footer` at priority 9999. The CSS and JavaScript are output inline, so no assets have to be deployed.

## Configuration

Set the arguments of `DebugConfig`.

| Argument | Type | Default | Description |
|---|---|---|---|
| `enabled` | `bool` | `false` | Enables the debug features |
| `showToolbar` | `bool` | `false` | Shows the toolbar |
| `ipWhitelist` | `list<string>` | `['127.0.0.1', '::1']` | Allowed IP addresses |
| `roleWhitelist` | `list<string>` | `['administrator']` | Allowed roles. With an empty array, the role is not checked |

Each feature is active if the following method returns `true`.

| Method | Returns `true` if | Used for |
|---|---|---|
| `isEnabled()` | `enabled` is `true`, `WP_DEBUG` is not defined as `false`, and `wp_get_environment_type()` is not `production` | Precondition of the two below |
| `isAccessAllowed()` | `isEnabled()`, and the IP address and role are allowed | Error pages |
| `shouldShowToolbar()` | `isAccessAllowed()`, `showToolbar` is `true`, and the request is not Ajax, cron or REST API | Toolbar and the intermediate page for redirects |

`isAllowedIp($ip)` and `isAllowedRole()` check the IP address and the role separately.

## Measuring a closure

`profile()` of `Profiler` runs a closure, measures the time and returns the return value of the closure. The third argument sets the category (default: `default`).

```php
use WPPack\Component\Debug\Profiler\Profiler;
use WPPack\Component\Stopwatch\Stopwatch;

$profiler = new Profiler(new Stopwatch());

$result = $profiler->profile('order.create', function () use ($profiler, $data) {
    // Calls can be nested
    $user = $profiler->profile('order.user_lookup', fn () => findUser($data['user_id']));

    return $profiler->profile('order.save', fn () => saveOrder($user, $data));
});

// Get the results
$events = $profiler->getStopwatch()->getEvents();
```

To start and stop the measurement separately, use [Stopwatch](../stopwatch/README.md).
