# Plugin

English | [日本語](../../ja/components/plugin/README.md)

Registers the WordPress hooks related to plugin management (such as `activated_plugin`, `deactivated_plugin` and `plugin_action_links_{plugin}`) with PHP attributes.

The attribute classes are in the `WPPack\Component\Hook\Attribute\Plugin\Action\` and `WPPack\Component\Hook\Attribute\Plugin\Filter\` namespaces of the Hook component (`wppack/hook`).

## Where to start

| Goal | Page |
|---|---|
| Run code when another plugin is activated or deactivated | [Plugin lifecycle hooks](../hook/plugin.md#plugin-lifecycle-hooks) |
| Add links or information to the plugin list | [Plugin management hooks](../hook/plugin.md#plugin-management-hooks) |
| Run code when plugins are updated, change the update information | [Plugin update hooks](../hook/plugin.md#plugin-update-hooks) |
| Run code when plugins are loaded | [Plugin loading hooks](../hook/plugin.md#plugin-loading-hooks) |
| Run code on `plugins_loaded` | `PluginsLoadedAction` of [Hook](../hook/README.md) |
| Define the initialization, activation and deactivation of your own plugin, get its paths | [Kernel](../kernel/README.md) |

## Installation

```bash
composer require wppack/plugin wppack/hook
```
