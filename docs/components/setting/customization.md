# Customizing the output

English | [日本語](../../ja/components/setting/customization.md)

How to change the HTML of a settings page and its fields. See [Setting](README.md) for how to create the page.

| What to change | How |
|---|---|
| Add a single field | [Pass a function to `field()`](#add-a-custom-field) |
| Change part of the page, or the built-in fields | [Extend `SettingsRenderer`](#change-the-html-of-the-page-and-the-fields) |
| Generate the whole page with a template | [Define `__invoke()`](#use-a-template) |

## Add a custom field

The third argument of `field()` is a function that outputs the HTML of the field. The `name` attribute has the format `option name[field ID]`.

```php
$settings->section('general', 'General')
    ->field('color', 'Color', function (array $args): void {
        printf(
            '<input type="color" name="%s" value="%s">',
            esc_attr($this->optionName . '[color]'),
            esc_attr($this->getOption('color', '#000000')),
        );
    });
```

## Change the HTML of the page and the fields

Extend `SettingsRenderer` and override the methods you want to change. Add new types of fields as methods.

```php
use WPPack\Component\Setting\AbstractSettingsPage;
use WPPack\Component\Setting\SettingsRenderer;

final class MyPluginRenderer extends SettingsRenderer
{
    // Add tabs to the header
    public function renderHeader(AbstractSettingsPage $page): void
    {
        parent::renderHeader($page);
        echo '<nav class="nav-tab-wrapper">';
        echo '<a class="nav-tab nav-tab-active">General</a>';
        echo '<a class="nav-tab">Advanced</a>';
        echo '</nav>';
    }

    // Change the fields of text()
    public function text(array $context): void
    {
        printf(
            '<div class="my-field"><input type="text" id="%s" name="%s" value="%s" /></div>',
            esc_attr($context['id']),
            esc_attr($context['name']),
            esc_attr($context['value']),
        );
    }

    // Add a new type of field
    public function wysiwyg(array $context): void
    {
        wp_editor($context['value'], $context['id'], [
            'textarea_name' => $context['name'],
        ]);
    }
}
```

Return the renderer from `createRenderer()` of the settings page. To add a field of a new type, pass the method name as the third argument of `field()`.

```php
use WPPack\Component\Setting\AbstractSettingsPage;
use WPPack\Component\Setting\Attribute\AsSettingsPage;
use WPPack\Component\Setting\SettingsConfigurator;
use WPPack\Component\Setting\SettingsRenderer;

#[AsSettingsPage(slug: 'my-plugin', label: 'My Plugin')]
final class MyPluginSettings extends AbstractSettingsPage
{
    protected function createRenderer(): SettingsRenderer
    {
        return new MyPluginRenderer();
    }

    protected function configure(SettingsConfigurator $settings): void
    {
        $settings->section('general', 'General')
            ->text('api_key', 'API Key')               // MyPluginRenderer::text()
            ->checkbox('debug', 'Debug Mode')          // SettingsRenderer::checkbox()
            ->field('content', 'Content', 'wysiwyg', [ // MyPluginRenderer::wysiwyg()
                'id' => 'content',
                'name' => $this->optionName . '[content]',
                'default' => '',
            ]);
    }
}
```

The array in the fourth argument is passed to the method as `$context`. `value` is added to it: the saved value for `id`, or `default` if nothing is saved. `id` and `name` are not set automatically, so always include them. If the renderer does not have the method, a `\LogicException` is thrown.

## Use a template

Pass a renderer of [Templating](../templating/README.md) (`wppack/templating`) to `SettingsRegistry` and define `__invoke()` in the settings page.

```php
use WPPack\Component\Option\OptionManager;
use WPPack\Component\Setting\SettingsRegistry;

$registry = new SettingsRegistry(new OptionManager(), $renderer); // An implementation of TemplateRendererInterface
$registry->register(new MyPluginSettings());
```

```php
use WPPack\Component\Setting\AbstractSettingsPage;
use WPPack\Component\Setting\Attribute\AsSettingsPage;
use WPPack\Component\Setting\SettingsConfigurator;

#[AsSettingsPage(slug: 'my-plugin', label: 'My Plugin Settings')]
final class MyPluginSettings extends AbstractSettingsPage
{
    protected function configure(SettingsConfigurator $settings): void
    {
        $settings->section('general', 'General')
            ->text('api_key', 'API Key');
    }

    public function __invoke(): string
    {
        return $this->render('setting/my-plugin.html.twig', [
            'page' => $this,
        ]);
    }
}
```

If `__invoke()` is defined, `SettingsRenderer::renderPage()` is not called. The template has to output the form with `settings_fields()`, `do_settings_sections()` and `submit_button()`. Calling `render()` without a renderer throws a `\LogicException`.

## Show the notices

By default, every page shows that the settings were saved and the results of the validation. WordPress outputs these notices on pages of the "Settings" menu, and `SettingsRenderer::renderHeader()` on all others.

On a page outside the "Settings" menu, call `settings_errors()` yourself in these cases:

- The page defines `__invoke()`
- `renderHeader()` is overridden without a call to `parent::renderHeader()`
