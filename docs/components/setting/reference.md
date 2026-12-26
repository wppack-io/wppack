# Setting reference

English | [日本語](../../ja/components/setting/reference.md)

Lists of the attributes, methods and classes. See [Setting](README.md) for usage.

## Arguments of AsSettingsPage

| Argument | Type | Default | Description |
|---|---|---|---|
| `slug` | `string` | (required) | The slug of the page |
| `label` | `string` | (required) | The title of the page |
| `menuLabel` | `string` | The value of `label` | The name in the menu |
| `optionName` | `string` | `slug` with `-` replaced by `_` | The name of the option that holds the values |
| `optionGroup` | `string` | The value of `optionName` | The option group of the Settings API |
| `parent` | `?string` | `'options-general.php'` | The slug of the parent menu. `null` adds a top-level menu |
| `icon` | `?string` | `null` | The icon of a top-level menu |
| `position` | `?int` | `null` | The position in the menu |
| `scope` | `AdminScope` | `AdminScope::Site` | [Which admin the page is added to](../admin/network-admin.md) |

Creating an instance of a class without `#[AsSettingsPage]` throws a `\LogicException`.

## AbstractSettingsPage

If you define a constructor, call `parent::__construct()`: the parent constructor reads the values of `#[AsSettingsPage]`.

### Methods to define

| Method | Required | Description |
|---|---|---|
| `configure(SettingsConfigurator $settings): void` | Yes | Defines the sections and fields |
| `sanitize(array $input): array` | No | Converts the types and formats of the values |
| `validate(array $input, ValidationContext $context): array` | No | Checks the values |
| `createRenderer(): SettingsRenderer` | No | Creates the [renderer](customization.md#change-the-html-of-the-page-and-the-fields) |
| `__invoke(): string` | No | Returns the [HTML of the whole page](customization.md#use-a-template) |

If neither `sanitize()` nor `validate()` is defined, no `sanitize_callback` is registered with the Settings API.

### Methods to call

| Method | Description |
|---|---|
| `getOption(string $key, mixed $default = null): mixed` | Returns a saved value |
| `getRenderer(): SettingsRenderer` | Returns the renderer, which is created on the first call |
| `render(string $template, array $context = []): string` | Generates HTML from a template |

## WordPress hooks used

| Hook | Action |
|---|---|
| `admin_menu` (`network_admin_menu` in the network admin) | Adds the page to the menu |
| `admin_init` | Registers the setting, the sections and the fields |
| `option_page_capability_{optionGroup}` | Uses the capability of `#[IsGranted]` when saving |

## HTML of the built-in fields

The HTML of each field is output by the method of the same name in `SettingsRenderer`.

| Method | Default of `class` | Heading linked to the field (`label_for`) |
|---|---|---|
| `text()`, `password()`, `email()` | `regular-text` | Yes |
| `url()` | `regular-text code` | Yes |
| `number()` | `small-text` | Yes |
| `textarea()` | `large-text` | Yes |
| `select()` | None | Yes |
| `checkbox()`, `radio()` | None | No |

`renderPage()` outputs the page by calling `renderHeader()`, `renderForm()` and `renderFooter()` in this order.

## Classes

| Class | Description |
|---|---|
| `Attribute\AsSettingsPage` | The attribute that defines a settings page |
| `AbstractSettingsPage` | The base class of settings pages |
| `SettingsRegistry` | Registers settings pages |
| `SettingsConfigurator` | Adds sections |
| `SectionDefinition` | Defines a section and adds its fields |
| `FieldDefinition` | Defines a field |
| `SettingsRenderer` | Outputs the HTML of the page and the fields. An [`Escaper`](../escaper/README.md) passed to the constructor is used for escaping |
| `ValidationContext` | Shows the results of the validation and returns saved values |
