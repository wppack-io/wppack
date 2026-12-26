# Plugin named hook attributes

English | [日本語](../../ja/components/hook/plugin.md)

Attributes for the hooks of plugins (activation, loading, updates and the plugin list). The namespaces are `WPPack\Component\Hook\Attribute\Plugin\Action` and `WPPack\Component\Hook\Attribute\Plugin\Filter`. For usage, see [Hook](README.md).

## Actions

| Attribute | WordPress hook | Description |
|---|---|---|
| `#[ActivatedPluginAction]` | `activated_plugin` | Run after another plugin is activated |
| `#[DeactivatedPluginAction]` | `deactivated_plugin` | Run after another plugin is deactivated |
| `#[AfterPluginRowAction]` | `after_plugin_row` | Output after each row of the plugin list |
| `#[UpgraderProcessCompleteAction]` | `upgrader_process_complete` | Run after an update completes |
| `#[PluginLoadedAction]` | `plugin_loaded` | Run after an individual plugin is loaded |
| `#[MuPluginsLoadedAction]` | `muplugins_loaded` | Run after the must-use plugins are loaded |

## Filters

| Attribute | WordPress hook | Description |
|---|---|---|
| `#[PluginActionLinksFilter(string $plugin)]` | `plugin_action_links_{plugin}` | Change the action links in the plugin list |
| `#[NetworkPluginActionLinksFilter(string $plugin)]` | `network_admin_plugin_action_links_{plugin}` | Change the action links in the plugin list of the network admin |
| `#[PluginRowMetaFilter]` | `plugin_row_meta` | Change the meta links in the plugin list |
| `#[PreSetSiteTransientUpdatePluginsFilter]` | `pre_set_site_transient_update_plugins` | Change the plugin update information, for example to add updates from a custom update server |
| `#[PluginsApiFilter]` | `plugins_api` | Change the result of the plugin information API, which the plugin details dialog shows |

## Notes

`plugin` is the path of the plugin file relative to the plugins directory, such as `my-plugin/my-plugin.php`.

> [!NOTE]
> Initialize your own plugin in `PluginInterface::boot()`, and handle its activation and deactivation in `onActivate()` and `onDeactivate()`. For the `plugins_loaded` hook, use `#[PluginsLoadedAction]`, one of the [lifecycle attributes](README.md#lifecycle).

## Example

```php
use WPPack\Component\Hook\Attribute\Plugin\Action\ActivatedPluginAction;
use WPPack\Component\Hook\Attribute\Plugin\Action\AfterPluginRowAction;
use WPPack\Component\Hook\Attribute\Plugin\Action\DeactivatedPluginAction;
use WPPack\Component\Hook\Attribute\Plugin\Action\PluginLoadedAction;
use WPPack\Component\Hook\Attribute\Plugin\Action\UpgraderProcessCompleteAction;
use WPPack\Component\Hook\Attribute\Plugin\Filter\NetworkPluginActionLinksFilter;
use WPPack\Component\Hook\Attribute\Plugin\Filter\PluginActionLinksFilter;
use WPPack\Component\Hook\Attribute\Plugin\Filter\PluginRowMetaFilter;

final class PluginSubscriber
{
    private const PLUGIN = 'my-plugin/my-plugin.php';

    #[ActivatedPluginAction]
    #[DeactivatedPluginAction]
    public function clearCompatibilityCache(string $plugin, bool $networkWide): void
    {
        if (str_contains($plugin, 'woocommerce')) {
            delete_transient('my_plugin_compatibility');
        }
    }

    // $plugin is the full path of the main file of the plugin
    #[PluginLoadedAction]
    public function onPluginLoaded(string $plugin): void
    {
        if (str_ends_with($plugin, '/woocommerce.php')) {
            // Prepare the integration with WooCommerce
        }
    }

    #[UpgraderProcessCompleteAction]
    public function onUpdated(object $upgrader, array $options): void
    {
        if ($options['type'] === 'plugin' && in_array(self::PLUGIN, $options['plugins'] ?? [], true)) {
            wp_cache_flush();
        }
    }

    #[PluginActionLinksFilter(self::PLUGIN)]
    public function addSettingsLink(array $links): array
    {
        array_unshift($links, sprintf(
            '<a href="%s">%s</a>',
            esc_url(admin_url('admin.php?page=my-plugin')),
            esc_html__('Settings', 'my-plugin'),
        ));

        return $links;
    }

    #[NetworkPluginActionLinksFilter(self::PLUGIN)]
    public function addNetworkSettingsLink(array $links): array
    {
        array_unshift($links, sprintf(
            '<a href="%s">%s</a>',
            esc_url(network_admin_url('admin.php?page=my-plugin-network')),
            esc_html__('Network Settings', 'my-plugin'),
        ));

        return $links;
    }

    #[PluginRowMetaFilter]
    public function addDocumentationLink(array $links, string $pluginFile): array
    {
        if ($pluginFile === self::PLUGIN) {
            $links[] = '<a href="https://example.com/docs">' . esc_html__('Documentation', 'my-plugin') . '</a>';
        }

        return $links;
    }

    #[AfterPluginRowAction]
    public function showNotice(string $pluginFile, array $pluginData, string $status): void
    {
        if ($pluginFile === self::PLUGIN) {
            printf(
                '<tr class="plugin-update-tr"><td colspan="4"><div class="notice inline notice-info">%s</div></td></tr>',
                esc_html__('Premium version available.', 'my-plugin'),
            );
        }
    }
}
```

More examples: [Custom update server](examples.md#custom-update-server)
