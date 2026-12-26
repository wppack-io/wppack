# Translation named hook attributes

English | [日本語](../../ja/components/hook/translation.md)

Attributes for the hooks of translations and locales. The namespaces are `WPPack\Component\Hook\Attribute\Translation\Action` and `WPPack\Component\Hook\Attribute\Translation\Filter`. For usage, see [Hook](README.md).

## Actions

| Attribute | WordPress hook | Description |
|---|---|---|
| `#[LoadTextdomainAction]` | `load_textdomain` | Run before a text domain is loaded |
| `#[UnloadTextdomainAction]` | `unload_textdomain` | Run before a text domain is unloaded |

## Filters

| Attribute | WordPress hook | Description |
|---|---|---|
| `#[LocaleFilter]` | `locale` | Change the locale of the site |
| `#[DetermineLocaleFilter]` | `determine_locale` | Change the locale of the current request |
| `#[GettextFilter]` | `gettext` | Change a translated string |

## Example

```php
use WPPack\Component\Hook\Attribute\Translation\Filter\GettextFilter;

final class TranslationSubscriber
{
    #[GettextFilter(priority: 20)]
    public function customizeTranslation(string $translation, string $text, string $domain): string
    {
        return $domain === 'my-plugin' && $text === 'Submit' ? 'Send' : $translation;
    }
}
```
