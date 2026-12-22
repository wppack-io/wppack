# Shortcode named hook attributes

English | [日本語](../../ja/components/hook/shortcode.md)

> Recommended location for subscribers that use named hooks: `src/Shortcode/Subscriber/`

Provides named hook attributes for the WordPress shortcode hooks.

## Filters

| Attribute | Additional parameter | WordPress hook |
|-----------|--------------|-----------------|
| `#[ShortcodeAttsFilter]` | `shortcode: string` | `shortcode_atts_{shortcode}` |
| `#[DoShortcodeTagFilter]` | - | `do_shortcode_tag` |
| `#[PreDoShortcodeTagFilter]` | - | `pre_do_shortcode_tag` |
| `#[NoTexturizeShortcodesFilter]` | - | `no_texturize_shortcodes` |
| `#[StripShortcodesTagNamesFilter]` | - | `strip_shortcodes_tag_names` |

> [!NOTE]
> WordPress core does not fire `strip_shortcodes_tag_names`. The hook that `strip_shortcodes()` fires is `strip_shortcodes_tagnames`. Register it with the generic `#[Filter('strip_shortcodes_tagnames')]`.
## Example

```php
use WPPack\Component\Hook\Attribute\Shortcode\Filter\ShortcodeAttsFilter;
use WPPack\Component\Hook\Attribute\Shortcode\Filter\DoShortcodeTagFilter;
use WPPack\Component\Hook\Attribute\Shortcode\Filter\NoTexturizeShortcodesFilter;

final class ShortcodeHooks
{
    #[ShortcodeAttsFilter(shortcode: 'gallery')]
    public function filterGalleryAtts(array $out, array $pairs, array $atts): array
    {
        // Filter the attributes of the gallery shortcode
        return $out;
    }

    #[DoShortcodeTagFilter(priority: 5)]
    public function filterShortcodeOutput(string $output, string $tag, array $attr): string
    {
        // Filter the shortcode output
        return $output;
    }

    #[NoTexturizeShortcodesFilter]
    public function addNoTexturizeShortcodes(array $shortcodes): array
    {
        $shortcodes[] = 'code';
        return $shortcodes;
    }
}
```
