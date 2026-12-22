# Plugin component

English | [日本語](../../ja/components/plugin/README.md)

**Package:** `wppack/plugin`
**Namespace:** `WPPack\Component\Plugin\`
**Category:** Substrate (Runtime)

This component wraps the hooks of the WordPress plugin lifecycle (such as `activated_plugin`, `deactivated_plugin`, and `plugin_action_links_{plugin}`) in named hook attributes.

> [!NOTE]
> Framework features such as plugin bootstrapping, the service container, and the service provider pattern are provided by the [Kernel component](../kernel/README.md).

> [!NOTE]
> For the `plugins_loaded` hook, use `PluginsLoadedAction` of the Hook component. The Plugin component provides named hooks specific to managing, updating, and loading plugins.

## Installation

```bash
composer require wppack/plugin
```

## Hook attributes

The attribute classes are in the `WPPack\Component\Hook\Attribute\Plugin\Action\` and `Filter\` namespaces of the Hook component (`wppack/hook`). To use them, install `wppack/hook` as well.

→ See [Hook component — Plugin](../hook/plugin.md) for details.

## When to use this component

> [!NOTE]
> Plugin path resolution (`getPath()` / `getUrl()` / `getBasename()`) is provided by `AbstractPlugin` of the [Kernel component](../kernel/README.md).

**Good fit:**
- You want to extend the plugins screen (action links, row meta) declaratively
- You want to react when other plugins are activated, deactivated, or updated
- You want to handle hooks such as `plugin_action_links`, `plugin_row_meta`, and `upgrader_process_complete` in a type-safe way

**Consider alternatives:**
- Initialization, activation, and deactivation of your own plugin → use `PluginInterface` ([Kernel component](../kernel/README.md))

