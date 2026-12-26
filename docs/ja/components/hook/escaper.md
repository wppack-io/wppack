# Escaper Named Hook アトリビュート

[English](../../../components/hook/escaper.md) | 日本語

エスケープ関数の出力を変更するフックに対応するアトリビュートです。名前空間は `WPPack\Component\Hook\Attribute\Escaper\Filter` です。使い方は [Hook](README.md) を参照してください。

## フィルター

| アトリビュート | WordPress フック | 説明 |
|---|---|---|
| `#[EscHtmlFilter]` | `esc_html` | `esc_html()` の出力を変更する |
| `#[EscAttrFilter]` | `attribute_escape` | `esc_attr()` の出力を変更する |
| `#[EscUrlFilter]` | `clean_url` | `esc_url()` の出力を変更する |
| `#[EscJsFilter]` | `js_escape` | `esc_js()` の出力を変更する |

## 使用上の補足

`esc_attr()`、`esc_url()`、`esc_js()` のフィルター名は、関数名と異なります。

## 例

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
