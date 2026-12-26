# Implementing plugins and themes

English | [日本語](../../ja/components/kernel/plugins-and-themes.md)

What `AbstractPlugin` and `AbstractTheme` offer. For how to register them, see [Kernel](README.md).

## Registering services and parameters

In `register()`, you can add service providers and configuration files and set parameters. Get the path and URL of the plugin with `getPath()`, `getUrl()` and `getBasename()`.

```php
use WPPack\Component\DependencyInjection\ContainerBuilder;
use WPPack\Component\DependencyInjection\WordPress\WordPressServiceProvider;

public function register(ContainerBuilder $builder): void
{
    // The WordPress services
    $builder->addServiceProvider(new WordPressServiceProvider());

    $builder->setParameter('plugin.dir', $this->getPath());
    $builder->setParameter('plugin.url', $this->getUrl());
}
```

`WPPack\Component\HttpFoundation\Request` is registered in the container as a public service.

## Adding compiler passes

The compiler passes returned by `getCompilerPasses()` can modify definitions, including those of services registered by other plugins.

Compiler passes run on the one shared container. If several plugins return a pass of the same class, the pass runs once per plugin. Write your own passes so that running them more than once is safe.

## Defining activation and deactivation

`onActivate()` and `onDeactivate()` are registered on the WordPress activation and deactivation hooks automatically.

```php
public function onActivate(): void
{
    // On activation (create tables, and so on)
}

public function onDeactivate(): void
{
    // On deactivation
}
```

## Checking for network activation

`isNetworkActivated()` of `AbstractPlugin` returns `true` if the plugin is network-activated on a multisite. On a single site, it always returns `false`.

Use it in `boot()` to pass the activation status to, for example, `AdminPageRegistry`.

```php
public function boot(Container $container): void
{
    $pageRegistry = $container->get(AdminPageRegistry::class);
    $pageRegistry->register($page, $this->isNetworkActivated());
}
```

## Loading translations

With `#[TextDomain]` on the plugin class, `load_plugin_textdomain()` is called before `boot()`. Repeat the attribute if there are several text domains.

```php
use WPPack\Component\DependencyInjection\ContainerBuilder;
use WPPack\Component\Kernel\AbstractPlugin;
use WPPack\Component\Kernel\Attribute\TextDomain;

#[TextDomain(domain: 'my-plugin')]
final class MyPlugin extends AbstractPlugin
{
    public function register(ContainerBuilder $builder): void
    {
        // ...
    }
}
```

| Parameter | Type | Default | Description |
|---|---|---|---|
| `domain` | `string` | (required) | Text domain |
| `path` | `string` | `'languages'` | Directory of the language files (relative to the plugin directory) |

`#[TextDomain]` is not read on theme classes. In a theme, call `load_theme_textdomain()` in `boot()`.

To get translated strings, you can use the `Translator` of [Translation](../translation/README.md).

## Installing a drop-in

A plugin that installs a drop-in such as `object-cache.php` in `WP_CONTENT_DIR` uses the `ManagesDropin` trait.

```php
use WPPack\Component\DependencyInjection\ContainerBuilder;
use WPPack\Component\Kernel\AbstractPlugin;
use WPPack\Component\Kernel\ManagesDropin;

final class MyCachePlugin extends AbstractPlugin
{
    use ManagesDropin;

    public function register(ContainerBuilder $builder): void {}

    public function onActivate(): void
    {
        $this->installDropin();
    }

    public function onDeactivate(): void
    {
        $this->uninstallDropin();
    }

    private function getDropinFilename(): string
    {
        return 'object-cache.php';
    }

    private function getDropinSignature(): string
    {
        return 'My Object Cache Drop-in';
    }

    private function resolveDropinSource(): ?string
    {
        return $this->getPath() . 'drop-in/object-cache.php';
    }
}
```

| Method | Behavior |
|---|---|
| `installDropin()` | Creates a symbolic link, or copies the file if the link cannot be created. Does nothing if a file with the same name already exists or `WP_CONTENT_DIR` is not writable |
| `uninstallDropin()` | Deletes the file only if it is a symbolic link to this plugin's file, or if its first 512 bytes contain the string from `getDropinSignature()` |
