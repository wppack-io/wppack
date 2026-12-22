# WPPack Plugin

[![codecov](https://img.shields.io/codecov/c/github/wppack-io/wppack?component=plugin)](https://codecov.io/github/wppack-io/wppack)

Plugin development framework for WordPress.

> [!NOTE]
> This package has no classes of its own. The attributes for the plugin lifecycle, management, and update hooks are in the Hook component (`wppack/hook`). For plugin bootstrapping, use `AbstractPlugin` of [`wppack/kernel`](../Kernel/).

## Installation

```bash
composer require wppack/plugin wppack/hook
```

## Usage

### Plugin Action Links

```php
use WPPack\Component\Hook\Attribute\Plugin\Filter\PluginActionLinksFilter;

final class MyPluginLinks
{
    #[PluginActionLinksFilter(plugin: 'my-plugin/my-plugin.php')]
    public function addSettingsLink(array $links): array
    {
        array_unshift($links, '<a href="' . admin_url('options-general.php?page=my-plugin') . '">Settings</a>');
        return $links;
    }
}
```

### Plugin Activation Event

```php
use WPPack\Component\Hook\Attribute\Plugin\Action\ActivatedPluginAction;

final class PluginWatcher
{
    #[ActivatedPluginAction]
    public function onPluginActivated(string $plugin, bool $networkWide): void
    {
        // React to other plugin activation
    }
}
```

## Available Attributes

### Actions

- `ActivatedPluginAction` — `activated_plugin`
- `DeactivatedPluginAction` — `deactivated_plugin`
- `UpgraderProcessCompleteAction` — `upgrader_process_complete`
- `PluginLoadedAction` — `plugin_loaded`
- `MuPluginsLoadedAction` — `muplugins_loaded`
- `AfterPluginRowAction` — `after_plugin_row`

### Filters

- `PluginActionLinksFilter` — `plugin_action_links_{plugin}`
- `NetworkPluginActionLinksFilter` — `network_admin_plugin_action_links_{plugin}`
- `PluginRowMetaFilter` — `plugin_row_meta`
- `PreSetSiteTransientUpdatePluginsFilter` — `pre_set_site_transient_update_plugins`
- `PluginsApiFilter` — `plugins_api`

## Documentation

See [docs/components/plugin/](../../../docs/components/plugin/) for full documentation.

## License

MIT
