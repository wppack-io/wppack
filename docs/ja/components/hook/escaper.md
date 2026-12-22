# Escaper Named Hook アトリビュート

[English](../../../components/hook/escaper.md) | 日本語

## Named Hook アトリビュート

> Named Hook を使用するサブスクライバーの推奨配置先: `src/Escaper/Subscriber/`

WordPress コアがこの名前で発火するのは `esc_html` だけです。`esc_attr()`、`esc_url()`、`esc_js()` は別の名前のフィルターを発火するため、`#[EscAttrFilter]`、`#[EscUrlFilter]`、`#[EscJsFilter]` のコールバックはコアからは実行されません。これらの関数の出力を変更するには、汎用の `#[Filter]` を使います。

| 関数 | WordPress コアが発火するフィルター | 使用するアトリビュート |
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

## クイックリファレンス

| Attribute | WordPress Hook | 説明 |
|-----------|---------------|------|
| `#[EscHtmlFilter(priority: 10)]` | `esc_html` | HTML エスケープをフィルター |
| `#[EscAttrFilter(priority: 10)]` | `esc_attr` | 属性値エスケープをフィルター |
| `#[EscUrlFilter(priority: 10)]` | `esc_url` | URL エスケープをフィルター |
| `#[EscJsFilter(priority: 10)]` | `esc_js` | JS エスケープをフィルター |
