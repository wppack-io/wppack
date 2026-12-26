# DebugPlugin

English | [日本語](../ja/plugins/debug-plugin.md)

Adds a debug toolbar and error pages to WordPress development environments. It provides the [Debug component](../components/debug/README.md) ready to use.

| Goal | Page |
|---|---|
| Show the toolbar | [Setting up](#setting-up) |
| Show it with Docker or behind a proxy | [Changing the IP addresses and roles](#changing-the-ip-addresses-and-roles) |
| Look up what the toolbar shows | [Data collectors](../components/debug/collectors.md) |
| Look up how exceptions, `wp_die()`, fatal errors and redirects are shown | [Error pages](../components/debug/error-pages.md) |
| Show your own data in the toolbar | [Showing your own data](#showing-your-own-data) |

## Setting up

PHP 8.2 or later and WordPress 7.2 or later are required.

```bash
composer require wppack/debug-plugin
```

In `wp-config.php`, set `WP_DEBUG` to `true` and the environment type to anything but `production`. Then activate the plugin.

```php
// wp-config.php
define('WP_DEBUG', true);
define('WP_ENVIRONMENT_TYPE', 'local'); // or 'development' / 'staging'
```

Without an environment type, WordPress assumes `production`, and neither the toolbar nor the error pages are shown.

`WP_DEBUG` can be left out if the environment type is `local` or `development`, or a development mode is set: WordPress then defines it as `true`. To disable the debug features in such an environment, set `define('WP_DEBUG', false);`.

## When it is shown

If `WP_DEBUG` is `false`, the plugin registers nothing. Otherwise, a request must meet all of these conditions:

| Condition | Toolbar, intermediate page for redirects | Error pages |
|---|---|---|
| The environment type is not `production` | Required | Required |
| The IP address of the request is allowed (default: `127.0.0.1` and `::1`) | Required | Required |
| The user has an allowed role (default: `administrator`) | Required | Required |
| The request is not Ajax, WP-Cron or REST API | Required | — |

## Changing the IP addresses and roles

With Docker or behind a proxy, `REMOTE_ADDR` is an IP address other than `127.0.0.1`. Register `DebugConfig` again in `register()` of your own plugin. The definition of a plugin registered after DebugPlugin is used.

```php
use WPPack\Component\Debug\DebugConfig;

$builder->register(DebugConfig::class)
    ->setArgument('$enabled', true)
    ->setArgument('$showToolbar', true)
    ->setArgument('$ipWhitelist', ['127.0.0.1', '::1', '172.18.0.1'])
    ->setArgument('$roleWhitelist', ['administrator']);
```

For the arguments, see [Configuration](../components/debug/README.md#configuration).

## Showing your own data

Create a [custom collector](../components/debug/collectors.md#creating-a-custom-collector) and register it as a service in `register()` of your own plugin.

```php
$builder->register(ApiCallsDataCollector::class);
```

## The fatal-error-handler.php drop-in

Activating the plugin creates `wp-content/fatal-error-handler.php`. This drop-in shows exceptions thrown while plugins load, and fatal PHP errors, on an error page ([how](../components/debug/error-pages.md#errors-while-plugins-load)).

- It is a symbolic link to the file of `wppack/debug`, or a copy where a link cannot be created.
- It is not created if a file with that name exists or `wp-content` is not writable.
- It only works if `WP_DEBUG` is `true`.
- Only the IP addresses `127.0.0.1` and `::1` are allowed. Changes to `DebugConfig` do not apply. The role is not checked, because the current user is not known at this stage.
- Deactivating the plugin deletes it, but only a file that WPPack created.

## What the plugin registers

| Kind | Content |
|---|---|
| Services | The services of `DebugServiceProvider` and `LoggerServiceProvider`, and the `logger.debug` channel. `DebugConfig` is registered with `enabled` and `showToolbar` set to `true` |
| Compiler passes | `RegisterLoggerPass`, `RegisterHookSubscribersPass`, and the [compiler passes of Debug](../components/debug/reference.md#compiler-passes) |
| Hooks and handlers | `ToolbarSubscriber`, `RedirectHandler`, `ExceptionHandler`, `WpDieHandler` |

## Related documentation

- [Debug component](../components/debug/README.md)
- [Integration with Logger](../components/debug/logger.md): showing logs and PHP errors
- [Toolbar](../components/debug/toolbar.md): your own panels, and Debug Bar extensions
