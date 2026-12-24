# Setting component

English | [日本語](../../ja/components/setting/README.md)

**Package:** `wppack/setting`
**Namespace:** `WPPack\Component\Setting\`
**Category:** Admin

A component for using the WordPress Settings API with modern PHP. You define settings pages, sections, and fields in a class and register them with `SettingsRegistry`.

## Installation

```bash
composer require wppack/setting
```

## Main classes

| Class | Description |
|--------|------|
| `AsSettingsPage` | Class-level attribute that defines a settings page |
| `AbstractSettingsPage` | Base class for settings pages |
| `SettingsConfigurator` | Builder that defines sections and fields |
| `SectionDefinition` | Section definition (fluent API + built-in field types) |
| `FieldDefinition` | Field definition (value object) |
| `SettingsRenderer` | Renderer for both page and field templates |
| `ValidationContext` | Reports validation errors, warnings, and information |
| `SettingsRegistry` | Registry that registers settings pages |

## Basic concepts

### Before (traditional WordPress)

```php
add_action('admin_menu', function () {
    add_options_page('My Plugin', 'My Plugin', 'manage_options', 'my-plugin', 'render_page');
});
add_action('admin_init', function () {
    register_setting('my_plugin_settings', 'my_plugin_options');
    add_settings_section('general', 'General Settings', null, 'my-plugin');
    add_settings_field('api_key', 'API Key', 'api_key_callback', 'my-plugin', 'general');
});
// Forms, validation, and saving take 50+ more lines of procedural code...
```

### After (WPPack)

```php
use WPPack\Component\Setting\AbstractSettingsPage;
use WPPack\Component\Setting\Attribute\AsSettingsPage;
use WPPack\Component\Setting\SettingsConfigurator;
use WPPack\Component\Setting\ValidationContext;

#[AsSettingsPage(
    slug: 'my-plugin',
    label: 'My Plugin Settings',
    menuLabel: 'My Plugin',
    optionName: 'my_plugin_options',
)]
class MyPluginSettings extends AbstractSettingsPage
{
    protected function configure(SettingsConfigurator $settings): void
    {
        $settings->section('general', __('General', 'my-plugin'))
            ->text('api_key', __('API Key', 'my-plugin'), placeholder: 'Enter your key')
            ->checkbox('debug', __('Debug Mode', 'my-plugin'), label: 'Enable debug mode')
            ->number('cache_ttl', __('Cache TTL', 'my-plugin'), min: 0, step: 60, description: 'Seconds');
    }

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
}
```

## Usage

### AsSettingsPage attribute

A class-level attribute that defines the metadata of a settings page.

```php
use WPPack\Component\Admin\Attribute\AdminScope;
use WPPack\Component\Setting\AbstractSettingsPage;
use WPPack\Component\Setting\Attribute\AsSettingsPage;

#[AsSettingsPage(
    slug: 'my-plugin',            // Page slug (required)
    label: 'My Plugin Settings',  // Page title (required)
    menuLabel: 'My Plugin',       // Name shown in the menu (default: same as label)
    optionName: 'my_plugin_opts', // Option name (default: slug with hyphens replaced by underscores)
    optionGroup: 'my_plugin_grp', // Option group (default: same as optionName)
    parent: 'options-general.php',// Parent menu (null for top level, default: options-general.php)
    icon: null,                   // Icon for a top-level menu
    position: null,               // Position in the menu
    scope: AdminScope::Site,      // Where the page is registered (Site / Network / Auto)
)]
class MyPluginSettings extends AbstractSettingsPage { /* ... */ }
```

Specify the capability required to view and save the page with `#[IsGranted]` (`WPPack\Component\Role\Attribute\IsGranted`). The default is `'manage_options'`. For saving, `AbstractSettingsPage` passes the capability to `options.php` with the WordPress `option_page_capability_{optionGroup}` filter.

### AbstractSettingsPage

The base class for settings pages. Define sections and fields in the `configure()` method. The constructor reads the attribute, so if a subclass defines a constructor, call `parent::__construct()`.

#### Required methods

- `configure(SettingsConfigurator $settings): void` — define sections and fields

#### Optional methods

- `__invoke(): string` — render the page. If defined, its return value is output as the page (otherwise `SettingsRenderer::renderPage()` outputs it)
- `sanitize(array $input): array` — sanitize (type conversion and normalization)
- `validate(array $input, ValidationContext $context): array` — validate (report errors)
- `createRenderer(): SettingsRenderer` — create the renderer (can be overridden in subclasses)

#### Helper methods

- `getOption(string $key, mixed $default = null): mixed` — get a stored option value (requires `OptionManager`)
- `getRenderer(): SettingsRenderer` — get the renderer instance (lazily initialized)
- `render(string $template, array $context = []): string` — render a template ([Templating integration](#templating-integration))

### SettingsConfigurator

Define sections and fields with a fluent API. With the built-in field types, you do not need to write HTML by hand.

```php
protected function configure(SettingsConfigurator $settings): void
{
    $settings->section('general', 'General Settings')
        ->text('api_key', 'API Key', placeholder: 'Enter your key')
        ->checkbox('debug', 'Debug Mode', label: 'Enable debug mode')
        ->number('cache_ttl', 'Cache TTL', min: 0, step: 60, description: 'Seconds')
        ->select('log_level', 'Log Level', choices: ['debug' => 'Debug', 'info' => 'Info']);

    $settings->section('advanced', 'Advanced', fn() => print('<p>Description</p>'))
        ->textarea('bio', 'Bio', rows: 5)
        ->field('special', 'Special', fn(array $args) => printf('<div>Custom</div>'));
}
```

### Built-in field types

`SectionDefinition` has nine built-in field type methods.

| Method | Default CSS | label_for |
|---------|-------------|-----------|
| `text()` | `regular-text` | Yes |
| `password()` | `regular-text` | Yes |
| `url()` | `regular-text code` | Yes |
| `email()` | `regular-text` | Yes |
| `number()` | `small-text` | Yes |
| `textarea()` | `large-text` | Yes |
| `checkbox()` | — | No |
| `select()` | — | Yes |
| `radio()` | — | No |

Each method delegates to the `SettingsRenderer` method of the same name, which outputs the HTML.

#### The field() method

`field()` accepts both `\Closure` and `string`.

```php
$settings->section('general', 'General')
    // Closure → used as is (does not go through the renderer)
    ->field('special', 'Special', fn(array $args) => printf('Custom HTML'))
    // String → delegates to the renderer method of the same name
    ->field('content', 'Content', 'wysiwyg', [  // → renderer->wysiwyg(context)
        'id' => 'content',
        'name' => $this->optionName . '[content]',
        'default' => '',
    ]);
```

When you pass a string, the array in the fourth argument becomes the `$context` of the renderer method, and the stored value is added under the `value` key. The value is looked up by the `id` key, and `default` is used if nothing is stored. `id` and `name` are not set automatically. If the renderer has no method of that name, `\LogicException` is thrown.

### Two-stage sanitize/validate pipeline

When the form is submitted, the input is processed in two stages.

```mermaid
flowchart LR
    form["Form submission"] --> callback["sanitizeCallback()"]
    callback --> sanitize["sanitize<br/>(override sanitize() /<br/>type conversion and normalization)"]
    sanitize --> validate["validate<br/>(validate() + ValidationContext /<br/>error reporting)"]
```

#### 1. sanitize

Override the `sanitize()` method to convert and normalize the input values.

```php
protected function sanitize(array $input): array
{
    $input['api_key'] = trim((string) ($input['api_key'] ?? ''));
    $input['debug'] = !empty($input['debug']);
    $input['cache_ttl'] = absint($input['cache_ttl'] ?? 0);

    return $input;
}
```

#### 2. validate

Override the `validate()` method to validate the input and report errors.

```php
protected function validate(array $input, ValidationContext $context): array
{
    if ($input['api_key'] === '') {
        $context->error('api_key_required', __('API Key is required.', 'my-plugin'));
        $input['api_key'] = $context->oldValue('api_key', '');
    }

    return $input;
}
```

### ValidationContext

The context object that the `validate()` method receives. It wraps the WordPress `add_settings_error()` function and gives access to the previous values.

| Method | Description |
|--------|------|
| `error(string $code, string $message): void` | Add an error notice |
| `warning(string $code, string $message): void` | Add a warning notice |
| `info(string $code, string $message): void` | Add an information notice |
| `oldValue(string $key, mixed $default = null): mixed` | Get the stored value |

### Pipeline behavior

| sanitize() | validate() | Behavior |
|:---:|:---:|:---|
| No | No | WordPress default (no sanitize_callback) |
| Yes | No | sanitize only |
| No | Yes | validate only |
| Yes | Yes | Applied in the order sanitize → validate |

### SettingsRegistry

Registers settings pages in WordPress. It binds to the `admin_menu` hook (`network_admin_menu` in the network admin) and the `admin_init` hook. The built-in field types, `getOption()`, and `validate()` need an `OptionManager`; without one, `\LogicException` is thrown.

```php
use WPPack\Component\Option\OptionManager;
use WPPack\Component\Setting\SettingsRegistry;

$registry = new SettingsRegistry(new OptionManager());
$registry->register(new MyPluginSettings());
// admin_menu → addMenuPage() is called automatically
// admin_init → initSettings() is called automatically
```

### Top-level menu

Use `parent: null` to register a top-level menu.

```php
#[AsSettingsPage(
    slug: 'my-plugin',
    label: 'My Plugin',
    parent: null,
    icon: 'dashicons-admin-generic',
    position: 80,
)]
class MyPluginSettings extends AbstractSettingsPage { /* ... */ }
```

The default renderer shows the "saved" and validation notices on every page. On pages whose parent menu is `options-general.php` WordPress shows them, and on other pages `renderHeader()` calls `settings_errors()`. If a page outside `options-general.php` defines `__invoke()`, or its custom renderer does not call `parent::renderHeader()`, call `settings_errors()` yourself.

### SettingsRenderer

A renderer that keeps the page and field templates in one class. If the page class does not define `__invoke()`, `SettingsRenderer::renderPage()` outputs the page. `renderPage()` calls `renderHeader()`, `renderForm()`, and `renderFooter()` in order.

The default `SettingsRenderer` outputs standard WordPress admin HTML. Extend it to customize the output for each plugin.

```php
use WPPack\Component\Setting\AbstractSettingsPage;
use WPPack\Component\Setting\SettingsRenderer;

class MyPluginRenderer extends SettingsRenderer
{
    // Add tabs to the page header
    public function renderHeader(AbstractSettingsPage $page): void
    {
        parent::renderHeader($page);
        echo '<nav class="nav-tab-wrapper">';
        echo '<a class="nav-tab nav-tab-active">General</a>';
        echo '<a class="nav-tab">Advanced</a>';
        echo '</nav>';
    }

    // Change the template of text fields
    public function text(array $context): void
    {
        printf(
            '<div class="my-field"><input type="text" id="%s" name="%s" value="%s" /></div>',
            esc_attr($context['id']),
            esc_attr($context['name']),
            esc_attr($context['value']),
        );
    }

    // Define a custom field type as a method of the same name
    public function wysiwyg(array $context): void
    {
        wp_editor($context['value'], $context['id'], [
            'textarea_name' => $context['name'],
        ]);
    }
}
```

Override `createRenderer()` in the settings page to use the custom renderer.

```php
#[AsSettingsPage(slug: 'my-plugin', label: 'My Plugin')]
class MyPluginSettings extends AbstractSettingsPage
{
    protected function createRenderer(): SettingsRenderer
    {
        return new MyPluginRenderer();
    }

    protected function configure(SettingsConfigurator $settings): void
    {
        $settings->section('general', 'General')
            ->text('api_key', 'API Key')               // MyPluginRenderer::text()
            ->checkbox('debug', 'Debug Mode')            // SettingsRenderer::checkbox() (default)
            ->field('content', 'Content', 'wysiwyg', [   // MyPluginRenderer::wysiwyg()
                'id' => 'content',
                'name' => $this->optionName . '[content]',
                'default' => '',
            ]);
    }
}
```

### Templating integration

Pass a `TemplateRendererInterface` to `SettingsRegistry` and it is injected into each page on registration. Define `__invoke()` and call the `render()` shortcut method to switch to template-based rendering. Calling `render()` when no renderer is injected throws `\LogicException`.

```php
use WPPack\Component\Option\OptionManager;
use WPPack\Component\Setting\SettingsRegistry;

// Pass a TemplateRendererInterface to the registry
$registry = new SettingsRegistry(new OptionManager(), $renderer);
$registry->register(new MyPluginSettings());
```

```php
#[AsSettingsPage(slug: 'my-plugin', label: 'My Plugin Settings')]
class MyPluginSettings extends AbstractSettingsPage
{
    protected function configure(SettingsConfigurator $settings): void
    {
        $settings->section('general', 'General')
            ->text('api_key', 'API Key');
    }

    // Delegate to Templating with the render() shortcut
    public function __invoke(): string
    {
        return $this->render('setting/my-plugin.html.twig', [
            'page' => $this,
        ]);
    }
}
```

> When `__invoke()` is defined, `SettingsRenderer::renderPage()` is not called. The template has to output the form, including `settings_fields()`, `do_settings_sections()`, and `submit_button()`.

## Network admin support

`AsSettingsPage` also accepts the `scope` parameter, using `AdminScope` from the Admin component.

```php
use WPPack\Component\Admin\Attribute\AdminScope;
use WPPack\Component\Setting\AbstractSettingsPage;
use WPPack\Component\Setting\Attribute\AsSettingsPage;

#[AsSettingsPage(
    slug: 'my-plugin',
    label: 'My Plugin Settings',
    parent: 'options-general.php',
    scope: AdminScope::Auto,
)]
class MyPluginSettings extends AbstractSettingsPage { /* ... */ }
```

With `AdminScope::Auto`, the second argument of `SettingsRegistry::register()` decides where the page is registered. In the plugin's `boot()`, call it as `$registry->register($page, $this->isNetworkActivated())`. The automatic parent menu adjustment (`options-general.php` to `settings.php`) also applies.

> [!NOTE]
> The standard form cannot save values in the network admin, because its target, `options.php`, does not exist there. Override `SettingsRenderer::renderForm()` and provide your own form target and save handling. `getOption()` and `ValidationContext::oldValue()` read options of the current site, not network options.

For details on `AdminScope`, detection with `isNetworkActivated()`, and the parent menu adjustment, see the [Admin component documentation](../admin/README.md).

## Named Hook attributes

→ See the [Hook component documentation](../hook/setting.md).

## WordPress integration

- Settings appear as regular WordPress admin pages
- Compatible with **WordPress user roles and capabilities**
- Supports registering pages in the network admin of a **multisite network**
- Stays compatible with the **WordPress Settings API**
- Supports the **WordPress admin color schemes** and responsive design

## Placement in plugins and themes

When you create settings page classes in a plugin or theme, we recommend this directory structure.

```
src/
└── Setting/
    └── Page/
        ├── GeneralSettings.php
        ├── AdvancedSettings.php
        └── DisplaySettings.php
```

> See the [plugin development guide](../../guides/plugin-development.md) and the [theme development guide](../../guides/theme-development.md) for details.

## Dependencies

### Required
- **Admin component** (`wppack/admin`) - `AdminScope`
- **Option component** (`wppack/option`) - reading options through `OptionManager`
- **Role component** (`wppack/role`) - specifying the capability with `#[IsGranted]`
- **HttpFoundation component** (`wppack/http-foundation`)

### Recommended
- **Templating component** (`wppack/templating`) - template rendering with `render()`
- **Escaper component** (`wppack/escaper`) - pass it to the `SettingsRenderer` constructor to delegate escaping
- **Hook component** (`wppack/hook`) - for Named Hook attributes
