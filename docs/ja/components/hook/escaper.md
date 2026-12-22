# Escaper Named Hook アトリビュート

[English](../../../components/hook/escaper.md) | 日本語

## Named Hook アトリビュート

> Named Hook を使用するサブスクライバーの推奨配置先: `src/Escaper/Subscriber/`

各アトリビュートは、次の関数の出力を変更するフィルターに登録されます。`esc_attr()`、`esc_url()`、`esc_js()` のフィルター名は関数名と異なります。

| 関数 | WordPress コアが発火するフィルター | 使用するアトリビュート |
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

## クイックリファレンス

| Attribute | WordPress Hook | 説明 |
|-----------|---------------|------|
| `#[EscHtmlFilter(priority: 10)]` | `esc_html` | HTML エスケープをフィルター |
| `#[EscAttrFilter(priority: 10)]` | `attribute_escape` | 属性値エスケープをフィルター |
| `#[EscUrlFilter(priority: 10)]` | `clean_url` | URL エスケープをフィルター |
| `#[EscJsFilter(priority: 10)]` | `js_escape` | JS エスケープをフィルター |
