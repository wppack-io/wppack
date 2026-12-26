# Shortcode named hook attributes

English | [日本語](../../ja/components/hook/shortcode.md)

Attributes for the hooks of shortcodes. The namespace is `WPPack\Component\Hook\Attribute\Shortcode\Filter`. For usage, see [Hook](README.md).

## Filters

| Attribute | WordPress hook | Description |
|---|---|---|
| `#[ShortcodeAttsFilter(string $shortcode)]` | `shortcode_atts_{shortcode}` | Change the attributes of a shortcode |
| `#[DoShortcodeTagFilter]` | `do_shortcode_tag` | Change the output of a shortcode |
| `#[PreDoShortcodeTagFilter]` | `pre_do_shortcode_tag` | Return the output without running the shortcode |
| `#[NoTexturizeShortcodesFilter]` | `no_texturize_shortcodes` | Change the shortcodes that `wptexturize()` skips |
| `#[StripShortcodesTagNamesFilter]` | `strip_shortcodes_tagnames` | Change the shortcodes that `strip_shortcodes()` removes |

## Notes

`shortcode` is the name of the shortcode.

## Example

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
