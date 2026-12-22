# Escaper named hook attributes

English | [日本語](../../ja/components/hook/escaper.md)

## Named hook attributes

> Recommended location for subscribers that use named hooks: `src/Escaper/Subscriber/`

Of these hook names, WordPress core fires only `esc_html`. `esc_attr()`, `esc_url()`, and `esc_js()` fire filters with other names, so core never runs the callbacks of `#[EscAttrFilter]`, `#[EscUrlFilter]`, and `#[EscJsFilter]`. To change the output of these functions, use the generic `#[Filter]`.

| Function | Filter fired by WordPress core | Attribute to use |
|------|---------------|------|
| `esc_html()` | `esc_html` | `#[EscHtmlFilter]` |
| `esc_attr()` | `attribute_escape` | `#[Filter('attribute_escape')]` |
| `esc_url()` | `clean_url` | `#[Filter('clean_url')]` |
| `esc_js()` | `js_escape` | `#[Filter('js_escape')]` |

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

**WordPress Hook:** `esc_attr`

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

**WordPress Hook:** `esc_url`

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

**WordPress Hook:** `esc_js`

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
| `#[EscAttrFilter(priority: 10)]` | `esc_attr` | Filter attribute value escaping |
| `#[EscUrlFilter(priority: 10)]` | `esc_url` | Filter URL escaping |
| `#[EscJsFilter(priority: 10)]` | `esc_js` | Filter JS escaping |
