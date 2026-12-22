# WPPack Feed

[![codecov](https://img.shields.io/codecov/c/github/wppack-io/wppack?component=feed)](https://codecov.io/github/wppack-io/wppack)

RSS/Atom feed for WordPress. Provides `AbstractFeed` and the `#[AsFeed]` attribute for custom feed registration.

## Installation

```bash
composer require wppack/feed
```

## Usage

### Custom Feed Registration

```php
use WPPack\Component\Feed\AbstractFeed;
use WPPack\Component\Feed\Attribute\AsFeed;

#[AsFeed(slug: 'products', label: 'Product Feed')]
class ProductFeed extends AbstractFeed
{
    public function render(): void
    {
        query_posts(['post_type' => 'product', 'posts_per_page' => 20]);

        header('Content-Type: application/rss+xml; charset=' . get_option('blog_charset'));
        load_template(ABSPATH . 'wp-includes/feed-rss2.php');
    }
}
```

### FeedRegistry

```php
use WPPack\Component\Feed\FeedRegistry;

add_action('init', function (): void {
    $registry = new FeedRegistry();
    $registry->register(new ProductFeed()); // Calls add_feed()
});
```

The feed is served at `/feed/products/`. Refresh the rewrite rules after you add a feed.

### Named Hook Attributes

Provided by `wppack/hook`, for modifying existing feeds:

```php
use WPPack\Component\Hook\Attribute\Feed\Action\Rss2ItemAction;
use WPPack\Component\Hook\Attribute\Feed\Action\Rss2NsAction;
use WPPack\Component\Hook\Attribute\Feed\Filter\TheContentFeedFilter;

class FeedCustomizer
{
    #[Rss2NsAction]
    public function addCustomNamespace(): void
    {
        echo 'xmlns:custom="http://example.com/custom"' . "\n";
    }

    #[Rss2ItemAction]
    public function addCustomFields(): void
    {
        global $post;
        $price = get_post_meta($post->ID, '_price', true);
        if ($price) {
            echo '<custom:price>' . esc_html($price) . '</custom:price>';
        }
    }

    #[TheContentFeedFilter]
    public function filterContent(string $content): string
    {
        return strip_tags($content, '<p><a><strong><em>');
    }
}
```

**Action Attributes:**
- `#[Rss2HeadAction]` — `rss2_head`
- `#[Rss2ItemAction]` — `rss2_item`
- `#[Rss2NsAction]` — `rss2_ns`
- `#[RssItemAction]` — `rss_item`
- `#[AtomHeadAction]` — `atom_head`
- `#[AtomEntryAction]` — `atom_entry`

**Filter Attributes:**
- `#[TheContentFeedFilter]` — `the_content_feed`
- `#[TheExcerptRssFilter]` — `the_excerpt_rss`
- `#[TheTitleRssFilter]` — `the_title_rss`
- `#[BloginfoRssFilter]` — `bloginfo_rss`
- `#[FeedContentTypeFilter]` — `feed_content_type`
- `#[FeedLinkFilter]` — `feed_link`
- `#[SelfLinkFilter]` — `self_link`

## Documentation

See [docs/components/feed/](../../../docs/components/feed/) for full documentation.

## License

MIT
