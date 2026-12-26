# Templating named hook attributes

English | [日本語](../../ja/components/hook/templating.md)

Attributes for the hooks of the content and title of posts. The namespace is `WPPack\Component\Hook\Attribute\Templating\Filter`. For usage, see [Hook](README.md).

## Filters

| Attribute | WordPress hook | Description |
|---|---|---|
| `#[TheContentFilter]` | `the_content` | Change the content of a post |
| `#[TheTitleFilter]` | `the_title` | Change the title of a post |

## Example

```php
use WPPack\Component\Hook\Attribute\Templating\Filter\TheContentFilter;
use WPPack\Component\Hook\Attribute\Templating\Filter\TheTitleFilter;

final class ContentSubscriber
{
    #[TheContentFilter(priority: 20)]
    public function wrapContent(string $content): string
    {
        return '<div class="formatted">' . $content . '</div>';
    }

    #[TheTitleFilter]
    public function trimTitle(string $title): string
    {
        return trim($title);
    }
}
```
