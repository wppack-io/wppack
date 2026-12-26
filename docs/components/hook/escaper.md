# Escaper named hook attributes

English | [日本語](../../ja/components/hook/escaper.md)

Attributes for the hooks that change the output of the escaping functions. The namespace is `WPPack\Component\Hook\Attribute\Escaper\Filter`. For usage, see [Hook](README.md).

## Filters

| Attribute | WordPress hook | Description |
|---|---|---|
| `#[EscHtmlFilter]` | `esc_html` | Change the output of `esc_html()` |
| `#[EscAttrFilter]` | `attribute_escape` | Change the output of `esc_attr()` |
| `#[EscUrlFilter]` | `clean_url` | Change the output of `esc_url()` |
| `#[EscJsFilter]` | `js_escape` | Change the output of `esc_js()` |

## Notes

The filter names of `esc_attr()`, `esc_url()` and `esc_js()` differ from the function names.

## Example

```php
use WPPack\Component\Hook\Attribute\Escaper\Filter\EscAttrFilter;
use WPPack\Component\Hook\Attribute\Escaper\Filter\EscHtmlFilter;
use WPPack\Component\Hook\Attribute\Escaper\Filter\EscJsFilter;
use WPPack\Component\Hook\Attribute\Escaper\Filter\EscUrlFilter;

final class EscaperSubscriber
{
    #[EscHtmlFilter]
    #[EscAttrFilter]
    #[EscJsFilter]
    public function filterText(string $safeText, string $text): string
    {
        return $safeText;
    }

    #[EscUrlFilter]
    public function filterUrl(string $url, string $originalUrl, string $context): string
    {
        return $url;
    }
}
```
