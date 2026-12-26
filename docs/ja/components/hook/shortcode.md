# Shortcode Named Hook アトリビュート

[English](../../../components/hook/shortcode.md) | 日本語

ショートコードのフックに対応するアトリビュートです。名前空間は `WPPack\Component\Hook\Attribute\Shortcode\Filter` です。使い方は [Hook](README.md) を参照してください。

## フィルター

| アトリビュート | WordPress フック | 説明 |
|---|---|---|
| `#[ShortcodeAttsFilter(string $shortcode)]` | `shortcode_atts_{shortcode}` | ショートコードの属性を変更する |
| `#[DoShortcodeTagFilter]` | `do_shortcode_tag` | ショートコードの出力を変更する |
| `#[PreDoShortcodeTagFilter]` | `pre_do_shortcode_tag` | ショートコードを実行せずに出力を返す |
| `#[NoTexturizeShortcodesFilter]` | `no_texturize_shortcodes` | `wptexturize()` の対象から除外するショートコードを変更する |
| `#[StripShortcodesTagNamesFilter]` | `strip_shortcodes_tagnames` | `strip_shortcodes()` が削除するショートコードを変更する |

## 使用上の補足

`shortcode` にはショートコード名を指定します。

## 例

```php
use WPPack\Component\Hook\Attribute\Shortcode\Filter\DoShortcodeTagFilter;
use WPPack\Component\Hook\Attribute\Shortcode\Filter\NoTexturizeShortcodesFilter;
use WPPack\Component\Hook\Attribute\Shortcode\Filter\ShortcodeAttsFilter;

final class ShortcodeSubscriber
{
    #[ShortcodeAttsFilter('gallery')]
    public function filterGalleryAtts(array $out, array $pairs, array $atts): array
    {
        return $out;
    }

    #[DoShortcodeTagFilter(priority: 5)]
    public function filterOutput(string $output, string $tag, array $attr): string
    {
        return $output;
    }

    #[NoTexturizeShortcodesFilter]
    public function excludeCode(array $shortcodes): array
    {
        $shortcodes[] = 'code';

        return $shortcodes;
    }
}
```
