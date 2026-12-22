# Setting Component

[![codecov](https://img.shields.io/codecov/c/github/wppack-io/wppack?component=setting)](https://codecov.io/github/wppack-io/wppack)

Settings management for WordPress. Settings pages, sections and fields of the WordPress Settings API are defined in a class with the `#[AsSettingsPage]` attribute.

## Installation

```bash
composer require wppack/setting
```

## Usage

```php
use WPPack\Component\Setting\AbstractSettingsPage;
use WPPack\Component\Setting\Attribute\AsSettingsPage;
use WPPack\Component\Setting\SettingsConfigurator;
use WPPack\Component\Setting\SettingsRegistry;

#[AsSettingsPage(slug: 'my-plugin', label: 'My Plugin Settings', optionName: 'my_plugin_options')]
final class MyPluginSettings extends AbstractSettingsPage
{
    protected function configure(SettingsConfigurator $settings): void
    {
        $settings->section('general', 'General')
            ->text('api_key', 'API Key')
            ->checkbox('debug', 'Debug Mode');
    }
}

(new SettingsRegistry())->register(new MyPluginSettings());
```

## Key Classes

| Class | Description |
|-------|-------------|
| `AsSettingsPage` | Class-level attribute for defining a settings page |
| `AbstractSettingsPage` | Base class for settings pages |
| `SettingsConfigurator` | Builder for defining sections and fields |
| `SectionDefinition` | Section definition |
| `FieldDefinition` | Field definition (value object) |
| `ValidationContext` | Notification for validation errors, warnings, and info |
| `SettingsRegistry` | Registry that registers settings pages |

## Documentation

See [docs/components/setting/](../../../docs/components/setting/) for details.
