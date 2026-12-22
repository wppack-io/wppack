# Option component

English | [日本語](../../ja/components/option/README.md)

**Package:** `wppack/option`
**Namespace:** `WPPack\Component\Option\`
**Category:** Data

A modern object-oriented wrapper for the WordPress Options API. Simple manager classes provide the option operations. The named hook attributes for the option-related WordPress hooks are in the Hook component (`wppack/hook`).

## Installation

```bash
composer require wppack/option
```

## Basic concepts

### Before (traditional WordPress)

```php
// Traditional WordPress - direct calls to global functions
$value = get_option('my_plugin_settings', []);
update_option('my_plugin_settings', ['key' => 'value']);
add_option('my_plugin_new_option', 'default');
delete_option('my_plugin_old_option');

// Multisite
$networkValue = get_site_option('network_settings');
update_site_option('network_settings', ['key' => 'value']);
```

### After (WPPack)

```php
use WPPack\Component\Option\OptionManager;
use WPPack\Component\Option\SiteOptionManager;

// Injected by the DI container
public function __construct(
    private readonly OptionManager $option,
    private readonly SiteOptionManager $siteOption,
) {}

// Site options
$value = $this->option->get('my_plugin_settings', []);
$this->option->update('my_plugin_settings', ['key' => 'value']);
$this->option->add('my_plugin_new_option', 'default');
$this->option->delete('my_plugin_old_option');

// Multisite (network options)
$networkValue = $this->siteOption->get('network_settings');
$this->siteOption->update('network_settings', ['key' => 'value']);
```

## OptionManager

Works with the WordPress options of a site (the `wp_options` table).

### Methods

| Method | Description | WordPress function |
|---------|------|----------------|
| `get(string $option, mixed $default = false): mixed` | Get an option value | `get_option()` |
| `add(string $option, mixed $value = '', ?bool $autoload = null): bool` | Add a new option | `add_option()` |
| `update(string $option, mixed $value, ?bool $autoload = null): bool` | Update an option (created if it does not exist) | `update_option()` |
| `delete(string $option): bool` | Delete an option | `delete_option()` |

### Example

```php
use WPPack\Component\Option\OptionManager;

$option = new OptionManager();

// Get a value (the default if it does not exist)
$settings = $option->get('my_plugin_settings', []);

// Add (returns false if it already exists)
$option->add('my_plugin_version', '1.0.0');

// Update (created if it does not exist)
$option->update('my_plugin_settings', ['debug' => true]);

// Control autoload
$option->add('my_large_data', $data, false);       // Do not autoload
$option->update('my_setting', 'value', true);       // Autoload
$option->update('my_setting', 'value');              // Leave autoload unchanged (WordPress decides for a new option)

// Delete
$option->delete('my_plugin_old_setting');
```

## SiteOptionManager

Works with the network-wide options of a multisite (the `wp_sitemeta` table). On a single site, it falls back to `get_option()` / `update_option()` / `delete_option()`.

### Methods

| Method | Description | WordPress function |
|---------|------|----------------|
| `get(string $option, mixed $default = false): mixed` | Get a site option value | `get_site_option()` |
| `update(string $option, mixed $value): bool` | Update a site option (created if it does not exist) | `update_site_option()` |
| `delete(string $option): bool` | Delete a site option | `delete_site_option()` |

> [!NOTE]
> `SiteOptionManager` has no `add()` method. It is not needed, because `update_site_option()` creates an option that does not exist.

### Example

```php
use WPPack\Component\Option\SiteOptionManager;

$siteOption = new SiteOptionManager();

// Get the network-wide settings
$networkSettings = $siteOption->get('network_settings', []);

// Update (created if it does not exist)
$siteOption->update('network_settings', ['maintenance' => false]);

// Delete
$siteOption->delete('network_old_setting');
```

## Hook attributes

→ See [Hook component — Option](../hook/option.md) for details.

## Main classes

| Class | Description |
|-------|------|
| `OptionManager` | Manager for the options of a site |
| `SiteOptionManager` | Manager for network-wide options |
