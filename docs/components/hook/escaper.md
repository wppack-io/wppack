# Escaper named hook attributes

English | [日本語](../../ja/components/hook/escaper.md)

## Named hook attributes

> Recommended location for subscribers that use named hooks: `src/Escaper/Subscriber/`

Each attribute registers the filter that changes the output of the following function. The filter names of `esc_attr()`, `esc_url()`, and `esc_js()` differ from the function names.

| Function | Filter fired by WordPress core | Attribute to use |
|------|---------------|------|
| `esc_html()` | `esc_html` | `#[EscHtmlFilter]` |
| `esc_attr()` | `attribute_escape` | `#[EscAttrFilter]` |
| `esc_url()` | `clean_url` | `#[EscUrlFilter]` |
| `esc_js()` | `js_escape` | `#[EscJsFilter]` |

### `#[EscHtmlFilter]`

**WordPress Hook:** `esc_html`

```php
use WPPack\Component\Hook\Attribute\Escaper\Filter\EscHtmlFilter;

final class HtmlEscaper
{
    #[EscHtmlFilter(priority: 10)]
    public function escapeHtml(string $safeText, string $text): string
    {
        return $safeText;
    }
}
```

### `#[EscAttrFilter]`

**WordPress Hook:** `attribute_escape`

```php
use WPPack\Component\Hook\Attribute\Escaper\Filter\EscAttrFilter;

final class AttrEscaper
{
    #[EscAttrFilter(priority: 10)]
    public function escapeAttr(string $safeText, string $text): string
    {
        return $safeText;
    }
}
```

### `#[EscUrlFilter]`

**WordPress Hook:** `clean_url`

```php
use WPPack\Component\Hook\Attribute\Escaper\Filter\EscUrlFilter;

final class UrlEscaper
{
    #[EscUrlFilter(priority: 10)]
    public function escapeUrl(string $url, string $originalUrl, string $context): string
    {
        return $url;
    }
}
```

### `#[EscJsFilter]`

**WordPress Hook:** `js_escape`

```php
use WPPack\Component\Hook\Attribute\Escaper\Filter\EscJsFilter;

final class JsEscaper
{
    #[EscJsFilter(priority: 10)]
    public function escapeJs(string $safeText, string $text): string
    {
        return $safeText;
    }
}
```

## Quick reference

| Attribute | WordPress Hook | Description |
|-----------|---------------|------|
| `#[EscHtmlFilter(priority: 10)]` | `esc_html` | Filter HTML escaping |
| `#[EscAttrFilter(priority: 10)]` | `attribute_escape` | Filter attribute value escaping |
| `#[EscUrlFilter(priority: 10)]` | `clean_url` | Filter URL escaping |
| `#[EscJsFilter(priority: 10)]` | `js_escape` | Filter JS escaping |
