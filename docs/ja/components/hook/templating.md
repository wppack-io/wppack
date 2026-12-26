# Templating Named Hook アトリビュート

[English](../../../components/hook/templating.md) | 日本語

投稿の本文とタイトルのフックに対応するアトリビュートです。名前空間は `WPPack\Component\Hook\Attribute\Templating\Filter` です。使い方は [Hook](README.md) を参照してください。

## フィルター

| アトリビュート | WordPress フック | 説明 |
|---|---|---|
| `#[TheContentFilter]` | `the_content` | 投稿の本文を変更する |
| `#[TheTitleFilter]` | `the_title` | 投稿のタイトルを変更する |

## 例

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
