# Translation named hook attributes

English | [日本語](../../ja/components/hook/translation.md)

> Recommended location for subscribers that use named hooks: `src/Translation/Subscriber/`

Provides named hook attributes for the WordPress translation hooks. Using them requires `wppack/hook`. The Translation component does not depend on `wppack/hook`.

## Action

| Attribute | WordPress hook |
|---|---|
| `LoadTextdomainAction` | `load_textdomain` |
| `UnloadTextdomainAction` | `unload_textdomain` |

## Filter

| Attribute | WordPress hook |
|---|---|
| `LocaleFilter` | `locale` |
| `DetermineLocaleFilter` | `determine_locale` |
| `GettextFilter` | `gettext` |

## Example

```php
use WPPack\Component\Hook\Attribute\Translation\Filter\GettextFilter;

class TranslationCustomizer
{
    #[GettextFilter(priority: 20)]
    public function customizeTranslation(string $translation, string $text, string $domain): string
    {
        if ($domain === 'my-plugin' && $text === 'Submit') {
            return 'Send';
        }

        return $translation;
    }
}
```
