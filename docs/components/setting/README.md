# Setting

English | [日本語](../../ja/components/setting/README.md)

Defines settings pages as classes and registers them with the Settings API of WordPress. It displays the fields, sanitizes and validates the values, and saves them.

## Where to start

| Goal | Page |
|---|---|
| Define and register a settings page | [Create your first settings page](#create-your-first-settings-page) on this page |
| Find the field types | [Define the fields](#define-the-fields) on this page |
| Validate the input | [Sanitize and validate the values](#sanitize-and-validate-the-values) on this page |
| Set the menu position and the capability | [Set the menu and the capability](#set-the-menu-and-the-capability) on this page |
| Change the HTML of the page or the fields | [Customizing the output](customization.md) |
| Build a settings screen with React | [React screens](../admin/react.md#create-a-settings-screen) |
| Use the hooks of the settings pages | [Setting named hook attributes](../hook/setting.md) |
| Look up the arguments, methods and classes | [Reference](reference.md) |

## Installation

```bash
composer require wppack/setting
```

## Create your first settings page

### 1. Define the class

Extend `AbstractSettingsPage` and define the sections and fields in `configure()`.

```php
use WPPack\Component\Setting\AbstractSettingsPage;
use WPPack\Component\Setting\Attribute\AsSettingsPage;
use WPPack\Component\Setting\SettingsConfigurator;

#[AsSettingsPage(
    slug: 'my-plugin',
    label: 'My Plugin Settings',
    menuLabel: 'My Plugin',
    optionName: 'my_plugin_options',
)]
final class MyPluginSettings extends AbstractSettingsPage
{
    protected function configure(SettingsConfigurator $settings): void
    {
        $settings->section('general', __('General', 'my-plugin'))
            ->text('api_key', __('API Key', 'my-plugin'), placeholder: 'Enter your key')
            ->checkbox('debug', __('Debug Mode', 'my-plugin'), label: 'Enable debug mode')
            ->number('cache_ttl', __('Cache TTL', 'my-plugin'), min: 0, step: 60, description: 'Seconds');
    }
}
```

The values of the fields are saved as an array in the single option set by `optionName`.

In a plugin, we recommend `src/Setting/Page/` for the settings page classes ([plugin development guide](../../guides/plugin-development.md)).

### 2. Register the page

Register it with `SettingsRegistry` before the `admin_menu` hook. The options are read with the `OptionManager` of [Option](../option/README.md).

```php
use WPPack\Component\Option\OptionManager;
use WPPack\Component\Setting\SettingsRegistry;

$registry = new SettingsRegistry(new OptionManager());
$registry->register(new MyPluginSettings());
```

Without an `OptionManager`, displaying the built-in fields, `getOption()` and `validate()` throw a `\LogicException`.

## Define the fields

Add a section with `section()`, then call the methods of the fields. The third argument of `section()` is a function that outputs HTML below the heading.

```php
protected function configure(SettingsConfigurator $settings): void
{
    $settings->section('general', 'General Settings')
        ->text('api_key', 'API Key', placeholder: 'Enter your key')
        ->select('log_level', 'Log Level', choices: ['debug' => 'Debug', 'info' => 'Info']);

    $settings->section('advanced', 'Advanced', fn() => print('<p>Description</p>'))
        ->textarea('bio', 'Bio', rows: 5);
}
```

| Method | Field | Specific arguments |
|---|---|---|
| `text()` | Single-line text | `default`, `class`, `placeholder` |
| `password()` | Password | `class` |
| `url()` | URL | `default`, `class`, `placeholder` |
| `email()` | Email address | `default`, `class`, `placeholder` |
| `number()` | Number | `default`, `min`, `max`, `step`, `class` |
| `textarea()` | Multi-line text | `default`, `rows`, `cols`, `class` |
| `checkbox()` | Checkbox | `label` |
| `select()` | Select list | `choices` (required), `default` |
| `radio()` | Radio buttons | `choices` (required), `default` |

In all methods, the first argument is the ID of the field and the second is its heading. `description` adds a text below the field. For any other kind of field, define a [custom field](customization.md#add-a-custom-field).

## Sanitize and validate the values

`sanitize()` converts the types and formats of the values, and `validate()` checks them. Both are optional.

```mermaid
flowchart LR
    form["Form submission"] --> sanitize["sanitize()<br/>Convert types"] --> validate["validate()<br/>Check and notify"] --> save["Save the option"]
```

```php
use WPPack\Component\Setting\ValidationContext;

protected function sanitize(array $input): array
{
    $input['api_key'] = trim((string) ($input['api_key'] ?? ''));
    $input['debug'] = !empty($input['debug']);
    $input['cache_ttl'] = absint($input['cache_ttl'] ?? 0);

    return $input;
}

protected function validate(array $input, ValidationContext $context): array
{
    if ($input['api_key'] === '') {
        $context->error('api_key_required', __('API Key is required.', 'my-plugin'));
        $input['api_key'] = $context->oldValue('api_key', '');
    }

    if ($input['cache_ttl'] < 60) {
        $context->warning('cache_ttl_min', __('Cache TTL must be at least 60 seconds.', 'my-plugin'));
        $input['cache_ttl'] = 60;
    }

    return $input;
}
```

The values that `validate()` returns are saved. `ValidationContext` provides these methods.

| Method | Behavior |
|---|---|
| `error($code, $message)` | Shows an error notice |
| `warning($code, $message)` | Shows a warning notice |
| `info($code, $message)` | Shows an info notice |
| `oldValue($key, $default = null)` | Returns the saved value |

## Set the menu and the capability

By default, the page is added to the "Settings" menu. Set `parent` to `null` for a top-level menu.

```php
use WPPack\Component\Role\Attribute\IsGranted;
use WPPack\Component\Setting\AbstractSettingsPage;
use WPPack\Component\Setting\Attribute\AsSettingsPage;

#[AsSettingsPage(
    slug: 'my-plugin',
    label: 'My Plugin',
    parent: null,
    icon: 'dashicons-admin-generic',
    position: 80,
)]
#[IsGranted('manage_options')]
final class MyPluginSettings extends AbstractSettingsPage
{
    // ...
}
```

Set the capability needed to open and save the page with the `#[IsGranted]` attribute of [Role](../role/README.md). The default is `manage_options`.

## Add the page to the network admin

`scope` and the second argument of `SettingsRegistry::register()` add the page to the network admin of a multisite. They work as described for [Admin](../admin/network-admin.md).

> [!NOTE]
> The standard form cannot save values in the network admin, because its target, `options.php`, does not exist there. Override [`SettingsRenderer::renderForm()`](customization.md#change-the-html-of-the-page-and-the-fields) and provide the target and the code that saves. `getOption()` and `ValidationContext::oldValue()` read the options of the current site, not those of the network.
