# Templating named hook attributes

English | [日本語](../../ja/components/hook/templating.md)

The Hook component provides named hook attributes for the `the_content` / `the_title` filters:

```php
use WPPack\Component\Hook\Attribute\Templating\Filter\TheContentFilter;
use WPPack\Component\Hook\Attribute\Templating\Filter\TheTitleFilter;

final class ContentFormatter
{
    #[TheContentFilter(priority: 20)]
    public function formatContent(string $content): string
    {
        return '<div class="formatted">' . $content . '</div>';
    }

    #[TheTitleFilter]
    public function formatTitle(string $title): string
    {
        return trim($title);
    }
}
```
