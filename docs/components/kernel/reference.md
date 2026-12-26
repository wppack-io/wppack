# Kernel reference

English | [日本語](../../ja/components/kernel/reference.md)

The execution order and the classes. For how to use them, see [Kernel](README.md).

## Relation to the loading of WordPress

With [Handler](../handler/README.md), `Kernel::create()` is called before WordPress is loaded. Without it, the first `registerPlugin()` or `registerTheme()` creates the shared instance.

```mermaid
flowchart TB
    subgraph handler["Handler::run()"]
        create["Kernel::create($request)<br/>Creates the shared instance and keeps the Request"]
    end
    core["WordPress core loads"]
    subgraph collect["Calls to registerPlugin() / registerTheme()"]
        mu["MU plugins load"] --> plugins["Plugins load"] --> loaded["plugins_loaded"] --> theme["functions.php of the theme"] --> after["after_setup_theme"]
    end
    init["init (priority 0)<br/>boot()"]
    run["wp_loaded and later"]
    handler --> core --> collect --> init --> run
```

## Order of boot()

```mermaid
flowchart TB
    request["Register the Request as a service"]
    register["register()<br/>plugins → themes"]
    passes["Add the passes of getCompilerPasses()<br/>plugins → themes"]
    compile["Compile the container"]
    plugins["For each plugin,<br/>process #[TextDomain] and call boot()"]
    themes["boot() of the themes"]
    request --> register --> passes --> compile --> plugins --> themes
```

The `Request` is the one passed to `create($request)`. If none was passed, it is created with `Request::createFromGlobals()`.

## Kernel

The class is `final` and cannot be extended.

### Constructor

| Parameter | Default | Description |
|---|---|---|
| `environment` | `null` | Environment name. With `null`, the value of `wp_get_environment_type()` |
| `debug` | `null` | Debug mode. With `null`, the value of `WP_DEBUG` (`false` if not defined) |
| `autoBoot` | `true` | Boot the shared instance automatically on the `init` hook (priority 0) |

Only the shared instance, which `getInstance()` and `create()` return, is booted automatically. For an instance created with `new Kernel()`, you need to call `boot()` whatever the value of `autoBoot`. The shared instance is created with the default values.

### Static methods

| Method | Returns | Description |
|---|---|---|
| `create(?Request $request = null)` | `self` | Get the shared instance and keep the `Request`. Can be called before WordPress is loaded |
| `getInstance()` | `self` | Get the shared instance, creating it if there is none |
| `registerPlugin(PluginInterface $plugin)` | `void` | Add a plugin to the shared instance and register its activation and deactivation hooks. After boot, only the hooks |
| `registerTheme(ThemeInterface $theme)` | `void` | Add a theme to the shared instance |

### Instance methods

| Method | Returns | Description |
|---|---|---|
| `addPlugin(PluginInterface $plugin)` | `self` | Add a plugin |
| `addTheme(ThemeInterface $theme)` | `self` | Add a theme |
| `boot()` | `Container` | Register, compile and initialize |
| `getContainer()` | `Container` | Get the compiled container |
| `getEnvironment()` | `string` | Environment name (`production`, `staging`, `development`, `local`) |
| `isDebug()` | `bool` | Whether debug mode is on |
| `isBooted()` | `bool` | Whether the Kernel has booted |
| `getPlugins()` | `PluginInterface[]` | The added plugins |
| `getThemes()` | `ThemeInterface[]` | The added themes |

### Exceptions

| Operation | Exception |
|---|---|
| Calling `boot()` twice | `KernelAlreadyBootedException` |
| Calling `addPlugin()`, `addTheme()` or `registerTheme()` after boot | `KernelAlreadyBootedException` |
| Calling `getContainer()` before `boot()` has completed | `LogicException` |

Inside `boot()` of a plugin or theme, use the `$container` argument instead of `getContainer()`.

`KernelAlreadyBootedException` extends `LogicException` and implements `WPPack\Component\Kernel\Exception\ExceptionInterface`.

## PluginInterface

An interface that extends `ServiceProviderInterface`. `AbstractPlugin` implements all methods except `register()`.

| Method | Returns | Description | In `AbstractPlugin` |
|---|---|---|---|
| `getFile()` | `string` | Path of the main file | Constructor argument |
| `getPath()` | `string` | Path of the plugin directory (with a trailing slash) | `plugin_dir_path()` |
| `getUrl()` | `string` | URL of the plugin directory (with a trailing slash) | `plugin_dir_url()` |
| `getBasename()` | `string` | Basename of the plugin | `plugin_basename()` |
| `register(ContainerBuilder $builder)` | `void` | Register services | None |
| `getCompilerPasses()` | `CompilerPassInterface[]` | Return the compiler passes | Empty array |
| `boot(Container $container)` | `void` | Initialization after compilation | Does nothing |
| `onActivate()` | `void` | Runs on activation | Does nothing |
| `onDeactivate()` | `void` | Runs on deactivation | Does nothing |

`AbstractPlugin` also has [`isNetworkActivated()`](plugins-and-themes.md#checking-for-network-activation).

## ThemeInterface

An interface that extends `ServiceProviderInterface`. `AbstractTheme` implements all methods except `register()`.

| Method | Returns | Description | In `AbstractTheme` |
|---|---|---|---|
| `getFile()` | `string` | Path of `functions.php` | Constructor argument |
| `getPath()` | `string` | Path of the theme directory (with a trailing slash) | `dirname()` |
| `getUrl()` | `string` | URL of the theme directory (with a trailing slash) | `get_theme_root_uri()` |
| `register(ContainerBuilder $builder)` | `void` | Register services | None |
| `getCompilerPasses()` | `CompilerPassInterface[]` | Return the compiler passes | Empty array |
| `boot(Container $container)` | `void` | Initialization after compilation | Does nothing |

## Other classes

| Class | Description |
|---|---|
| `Attribute\TextDomain` | [Attribute that declares a text domain](plugins-and-themes.md#loading-translations) |
| `ManagesDropin` | [Trait that installs and removes a drop-in](plugins-and-themes.md#installing-a-drop-in) |
