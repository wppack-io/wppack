# Plugin named hook attributes

English | [日本語](../../ja/components/hook/plugin.md)

> Recommended location for subscribers that use named hooks: `src/Plugin/Subscriber/`

The Hook component provides named hook attributes for the WordPress plugin hooks.

> [!NOTE]
> Initialize your own plugin in `PluginInterface::boot()`, and handle its activation and deactivation in `PluginInterface::onActivate()` / `onDeactivate()`. Use the hooks on this page to react to events of other plugins and to extend the plugin admin screens.

## Plugin lifecycle hooks

### #[ActivatedPluginAction(priority?: int = 10)]

**WordPress hook:** `activated_plugin`

Subscribes to the event fired when another plugin is activated. For the activation of your own plugin, use `PluginInterface::onActivate()`.

```php
use WPPack\Component\Hook\Attribute\Plugin\Action\ActivatedPluginAction;

class PluginCompatibility
{
    #[ActivatedPluginAction]
    public function onOtherPluginActivated(string $plugin, bool $network_wide): void
    {
        if (str_contains($plugin, 'woocommerce')) {
            delete_transient('wppack_compatibility_cache');
        }
    }
}
```

### #[DeactivatedPluginAction(priority?: int = 10)]

**WordPress hook:** `deactivated_plugin`

Subscribes to the event fired when another plugin is deactivated. For the deactivation of your own plugin, use `PluginInterface::onDeactivate()`.

```php
use WPPack\Component\Hook\Attribute\Plugin\Action\DeactivatedPluginAction;

class PluginCompatibility
{
    #[DeactivatedPluginAction]
    public function onOtherPluginDeactivated(string $plugin, bool $network_wide): void
    {
        if (str_contains($plugin, 'woocommerce')) {
            delete_transient('wppack_compatibility_cache');
        }
    }
}
```

## Plugin management hooks

### #[PluginActionLinksFilter(plugin: string, priority?: int = 10)]

**WordPress hook:** `plugin_action_links_{plugin}`

```php
use WPPack\Component\Hook\Attribute\Plugin\Filter\PluginActionLinksFilter;

class PluginActionLinks
{
    #[PluginActionLinksFilter(plugin: 'wppack-plugin/wppack-plugin.php')]
    public function addActionLinks(array $links): array
    {
        $settings_link = sprintf(
            '<a href="%s">%s</a>',
            admin_url('admin.php?page=wppack-settings'),
            __('Settings', 'wppack')
        );
        array_unshift($links, $settings_link);

        return $links;
    }
}
```

### #[NetworkPluginActionLinksFilter(plugin: string, priority?: int = 10)]

**WordPress hook:** `network_admin_plugin_action_links_{plugin}`

Customizes the plugin action links in the network admin of a multisite.

```php
use WPPack\Component\Hook\Attribute\Plugin\Filter\NetworkPluginActionLinksFilter;

class NetworkPluginActionLinks
{
    #[NetworkPluginActionLinksFilter(plugin: 'wppack-plugin/wppack-plugin.php')]
    public function addNetworkActionLinks(array $links): array
    {
        $settings_link = sprintf(
            '<a href="%s">%s</a>',
            network_admin_url('admin.php?page=wppack-network-settings'),
            __('Network Settings', 'wppack')
        );
        array_unshift($links, $settings_link);

        return $links;
    }
}
```

### #[PluginRowMetaFilter(priority?: int = 10)]

**WordPress hook:** `plugin_row_meta`

```php
use WPPack\Component\Hook\Attribute\Plugin\Filter\PluginRowMetaFilter;

class PluginRowMeta
{
    #[PluginRowMetaFilter]
    public function addMetaLinks(array $links, string $plugin_file): array
    {
        if ($plugin_file !== plugin_basename(WPPACK_PLUGIN_FILE)) {
            return $links;
        }

        $links[] = sprintf(
            '<a href="%s" target="_blank">%s</a>',
            'https://wppack.io/docs',
            __('Documentation', 'wppack')
        );

        return $links;
    }
}
```

### #[AfterPluginRowAction(priority?: int = 10)]

**WordPress hook:** `after_plugin_row`

Outputs custom content after each row of the plugin list table.

```php
use WPPack\Component\Hook\Attribute\Plugin\Action\AfterPluginRowAction;

class PluginRowInfo
{
    #[AfterPluginRowAction]
    public function addPluginRowNotice(string $plugin_file, array $plugin_data, string $status): void
    {
        if ($plugin_file !== plugin_basename(WPPACK_PLUGIN_FILE)) {
            return;
        }

        printf(
            '<tr class="plugin-update-tr"><td colspan="4"><div class="notice inline notice-info">%s</div></td></tr>',
            __('Premium version available.', 'wppack')
        );
    }
}
```

## Plugin update hooks

### #[UpgraderProcessCompleteAction(priority?: int = 10)]

**WordPress hook:** `upgrader_process_complete`

```php
use WPPack\Component\Hook\Attribute\Plugin\Action\UpgraderProcessCompleteAction;

class PluginUpdater
{
    #[UpgraderProcessCompleteAction]
    public function onUpgradeComplete(object $upgrader, array $options): void
    {
        if ($options['type'] !== 'plugin' || $options['action'] !== 'update') {
            return;
        }

        if (!isset($options['plugins']) || !in_array('my-plugin/my-plugin.php', $options['plugins'])) {
            return;
        }

        wp_cache_flush();
    }
}
```

### #[PreSetSiteTransientUpdatePluginsFilter(priority?: int = 10)]

**WordPress hook:** `pre_set_site_transient_update_plugins`

Changes the transient that holds the plugin update information, to integrate updates from a custom update server.

```php
use WPPack\Component\Hook\Attribute\Plugin\Filter\PreSetSiteTransientUpdatePluginsFilter;

class CustomUpdateChecker
{
    #[PreSetSiteTransientUpdatePluginsFilter]
    public function checkForUpdates(mixed $transient): mixed
    {
        if (empty($transient->checked)) {
            return $transient;
        }

        // Fetch the update information from the custom update server and merge it
        $remote = $this->fetchUpdateInfo();
        if ($remote && version_compare($remote->version, $transient->checked['my-plugin/my-plugin.php'] ?? '', '>')) {
            $transient->response['my-plugin/my-plugin.php'] = $remote;
        }

        return $transient;
    }
}
```

### #[PluginsApiFilter(priority?: int = 10)]

**WordPress hook:** `plugins_api`

Filters the result of the plugin information API. Use it to customize the plugin details dialog.

```php
use WPPack\Component\Hook\Attribute\Plugin\Filter\PluginsApiFilter;

class CustomPluginInfo
{
    #[PluginsApiFilter]
    public function overridePluginInfo(mixed $result, string $action, object $args): mixed
    {
        if ($action !== 'plugin_information' || ($args->slug ?? '') !== 'my-plugin') {
            return $result;
        }

        // Return the custom plugin information
        return $this->fetchPluginInfo();
    }
}
```

## Plugin loading hooks

### #[PluginLoadedAction(priority?: int = 10)]

**WordPress hook:** `plugin_loaded`

Runs when an individual plugin is loaded.

```php
use WPPack\Component\Hook\Attribute\Plugin\Action\PluginLoadedAction;

class PluginLoadTracker
{
    #[PluginLoadedAction]
    public function onPluginLoaded(string $plugin): void
    {
        if (str_contains($plugin, 'woocommerce')) {
            // Prepare the integration early, as soon as WooCommerce is loaded
        }
    }
}
```

### #[NetworkPluginsLoadedAction(priority?: int = 10)]

**WordPress hook:** `network_plugins_loaded`

WordPress core does not fire this hook. The method runs only if other code fires `network_plugins_loaded`. The hook that core fires each time it loads a network plugin is `network_plugin_loaded`. Subscribe to it with the generic `#[Action('network_plugin_loaded')]`.

```php
use WPPack\Component\Hook\Attribute\Plugin\Action\NetworkPluginsLoadedAction;

class NetworkSetup
{
    #[NetworkPluginsLoadedAction]
    public function onNetworkPluginsLoaded(): void
    {
        // Code to run when network_plugins_loaded is fired
    }
}
```

### #[MuPluginsLoadedAction(priority?: int = 10)]

**WordPress hook:** `muplugins_loaded`

Runs when the must-use plugins are loaded.

```php
use WPPack\Component\Hook\Attribute\Plugin\Action\MuPluginsLoadedAction;

class EarlySetup
{
    #[MuPluginsLoadedAction]
    public function onMuPluginsLoaded(): void
    {
        // Early setup after the MU plugins are loaded
    }
}
```

## Quick reference

```php
// Plugin management
#[ActivatedPluginAction(priority?: int = 10)]        // After a plugin is activated
#[DeactivatedPluginAction(priority?: int = 10)]      // After a plugin is deactivated
#[PluginActionLinksFilter(plugin: string, priority?: int = 10)]           // Plugin action links
#[NetworkPluginActionLinksFilter(plugin: string, priority?: int = 10)]    // Network admin action links
#[PluginRowMetaFilter(priority?: int = 10)]          // Plugin row meta links
#[AfterPluginRowAction(priority?: int = 10)]         // After a row of the plugin list

// Plugin updates
#[UpgraderProcessCompleteAction(priority?: int = 10)]                     // After an update completes
#[PreSetSiteTransientUpdatePluginsFilter(priority?: int = 10)]            // Change the update information
#[PluginsApiFilter(priority?: int = 10)]                                  // Filter the plugin API result

// Plugin loading
#[PluginLoadedAction(priority?: int = 10)]           // An individual plugin is loaded
#[NetworkPluginsLoadedAction(priority?: int = 10)]   // network_plugins_loaded (not fired by core)
#[MuPluginsLoadedAction(priority?: int = 10)]        // The must-use plugins are loaded
```

> [!NOTE]
> For the `plugins_loaded` hook, use [`PluginsLoadedAction`](../hook/README.md) of the Hook component.
