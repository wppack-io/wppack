# Feed

English | [日本語](../../ja/components/feed/README.md)

Defines custom WordPress feeds with classes and attributes, and registers them with `add_feed()` of WordPress.

## Where to start

| Goal | Page |
|---|---|
| Add a custom feed | [Registering your first feed](#registering-your-first-feed) on this page |
| Change the content of an existing feed (RSS 2.0, Atom) | [Changing existing feeds](#changing-existing-feeds) on this page |
| Change which posts a feed contains | [Changing the feed query](#changing-the-feed-query) on this page |
| Find the attributes for the feed hooks | [Feed named hook attributes](../hook/feed.md) |
| Look up classes and methods | [Classes](#classes) on this page |

## Installation

```bash
composer require wppack/feed
```

To change [existing feeds](#changing-existing-feeds) or the [query](#changing-the-feed-query) with attributes, you also need `wppack/hook`.

## Registering your first feed

This example publishes a list of products at `/feed/products/`.

### 1. Define the feed

Extend `AbstractFeed`, add `#[AsFeed]`, and output the feed in `render()`.

```php
use WPPack\Component\Feed\AbstractFeed;
use WPPack\Component\Feed\Attribute\AsFeed;

#[AsFeed(slug: 'products', label: 'Product Feed')]
final class ProductFeed extends AbstractFeed
{
    public function render(): void
    {
        query_posts([
            'post_type' => 'product',
            'posts_per_page' => 20,
            'post_status' => 'publish',
        ]);

        header('Content-Type: application/rss+xml; charset=' . get_option('blog_charset'));
        load_template(ABSPATH . 'wp-includes/feed-rss2.php');
    }
}
```

`wp-includes/feed-rss2.php` outputs the posts of the main query, so this example replaces the main query with `query_posts()`.

### 2. Register it

`FeedRegistry::register()` calls `add_feed()`, so run it on the `init` hook.

```php
use WPPack\Component\Feed\FeedRegistry;

$registry = new FeedRegistry();

add_action('init', static function () use ($registry): void {
    $registry->register(new ProductFeed());
});
```

### 3. Update the rewrite rules

After adding a feed, save the settings in "Settings > Permalinks", or run `flush_rewrite_rules()`.

## AsFeed arguments

| Argument | Type | Default | Description |
|---|---|---|---|
| `slug` | `string` | (required) | Slug in the feed URL (`/feed/{slug}/`) |
| `label` | `string` | `''` | Name of the feed. Not used in the feed output |

The values are available as `$feed->slug` and `$feed->label`.

Instantiating a class without `#[AsFeed]` throws a `LogicException`. If you define a constructor, call `parent::__construct()`.

## Changing existing feeds

Use the attributes of [Hook](../hook/README.md). You do not need to extend `AbstractFeed`. This example adds a price to each RSS 2.0 item and shortens the excerpt.

```php
use WPPack\Component\Hook\Attribute\AsHookSubscriber;
use WPPack\Component\Hook\Attribute\Feed\Action\Rss2ItemAction;
use WPPack\Component\Hook\Attribute\Feed\Action\Rss2NsAction;
use WPPack\Component\Hook\Attribute\Feed\Filter\TheExcerptRssFilter;

#[AsHookSubscriber]
final class FeedCustomizer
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

    #[TheExcerptRssFilter]
    public function customizeExcerpt(string $excerpt): string
    {
        return wp_trim_words(strip_tags($excerpt), 30);
    }
}
```

Attributes such as `#[Rss2ItemAction]` apply to all RSS 2.0 feeds, including custom feeds that use `feed-rss2.php`.

## Changing the feed query

```php
use WPPack\Component\Hook\Attribute\AsHookSubscriber;
use WPPack\Component\Hook\Attribute\Query\Action\PreGetPostsAction;

#[AsHookSubscriber]
final class FeedQueryModifier
{
    #[PreGetPostsAction]
    public function modifyFeedQuery(\WP_Query $query): void
    {
        if (!$query->is_main_query() || !$query->is_feed()) {
            return;
        }

        $query->set('post_type', ['post', 'product']);
        $query->set('posts_per_rss', 30);
        $query->set('orderby', 'modified');
    }
}
```

## Classes

| Class | Description |
|---|---|
| `AbstractFeed` | Base class of custom feeds. `render()` outputs the feed, `register()` calls `add_feed()` |
| `Attribute\AsFeed` | Attribute that sets the `slug` and `label` of a feed |
| `FeedRegistry` | Registers and manages feeds |

| `FeedRegistry` method | Returns | Description |
|---|---|---|
| `register(AbstractFeed $feed)` | `void` | Register a feed |
| `has(string $slug)` | `bool` | Whether the feed is registered |
| `all()` | `array<string, AbstractFeed>` | Get the registered feeds, keyed by slug |
