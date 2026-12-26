# Option

English | [日本語](../../ja/components/option/README.md)

Gets, adds, updates and deletes WordPress options. It provides functions such as `get_option()` as methods of classes, which a DI container can inject.

| Class | Works with |
|---|---|
| `OptionManager` | The options of the current site (the `wp_options` table) |
| `SiteOptionManager` | The network-wide options (the `wp_sitemeta` table) |

## Where to start

| Goal | Page |
|---|---|
| Work with the options of a site | [Work with options](#work-with-options) on this page |
| Work with the network-wide options of a multisite | [Work with network-wide options](#work-with-network-wide-options) on this page |
| Use the hooks that run when options are read or updated | [Option named hook attributes](../hook/option.md) |

## Installation

```bash
composer require wppack/option
```

## Work with options

```php
use WPPack\Component\Option\OptionManager;

$option = new OptionManager();

// Get a value, or the second argument if the option does not exist
$settings = $option->get('my_plugin_settings', []);

// Add an option. Returns false if it already exists
$option->add('my_plugin_version', '1.0.0');

// Update an option. It is created if it does not exist
$option->update('my_plugin_settings', ['debug' => true]);

// Delete an option
$option->delete('my_plugin_old_setting');
```

With a DI container, receive the class in the constructor.

```php
use WPPack\Component\Option\OptionManager;

final class PluginSettings
{
    public function __construct(
        private readonly OptionManager $option,
    ) {}

    public function isDebug(): bool
    {
        return $this->option->get('my_plugin_settings', [])['debug'] ?? false;
    }
}
```

### Methods

| Method | Description | WordPress function |
|---|---|---|
| `get(string $option, mixed $default = false): mixed` | Get a value | `get_option()` |
| `add(string $option, mixed $value = '', ?bool $autoload = null): bool` | Add an option | `add_option()` |
| `update(string $option, mixed $value, ?bool $autoload = null): bool` | Update an option, creating it if it does not exist | `update_option()` |
| `delete(string $option): bool` | Delete an option | `delete_option()` |

### Set autoload

The third argument of `add()` and `update()` sets whether the option is autoloaded.

| Value | Behavior |
|---|---|
| `true` | Autoload the option |
| `false` | Do not autoload the option |
| `null` (default) | Leave an existing option unchanged. For a new option, WordPress decides |

```php
$option->add('my_large_data', $data, false);
$option->update('my_setting', 'value', true);
```

## Work with network-wide options

`SiteOptionManager` works with the options shared by the whole network of a multisite. On a single site, it works with the normal options.

```php
use WPPack\Component\Option\SiteOptionManager;

$siteOption = new SiteOptionManager();

$settings = $siteOption->get('network_settings', []);
$siteOption->update('network_settings', ['maintenance' => false]);
$siteOption->delete('network_old_setting');
```

| Method | Description | WordPress function |
|---|---|---|
| `get(string $option, mixed $default = false): mixed` | Get a value | `get_site_option()` |
| `update(string $option, mixed $value): bool` | Update an option, creating it if it does not exist | `update_site_option()` |
| `delete(string $option): bool` | Delete an option | `delete_site_option()` |

There is no `add()`. `update()` creates an option that does not exist.
