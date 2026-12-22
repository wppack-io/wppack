# Feed component

English | [日本語](../../ja/components/feed/README.md)

**Package:** `wppack/feed`
**Namespace:** `WPPack\Component\Feed\`
**Category:** Content

A component that registers custom WordPress feeds (`add_feed()`) with attributes. To change the content of existing feeds (RSS 2.0, Atom) or control the feed query, use the attributes of the Hook component.

## Installation

```bash
composer require wppack/feed
```

## Basic concepts

### Before (traditional WordPress)

```php
add_action('init', function () {
    add_feed('products', function () {
        load_template(ABSPATH . 'wp-includes/feed-rss2.php');
    });
});

add_action('rss2_item', function () {
    global $post;
    echo '<price>' . get_post_meta($post->ID, '_price', true) . '</price>';
});
```

### After (WPPack)

```php
use WPPack\Component\Feed\AbstractFeed;
use WPPack\Component\Feed\Attribute\AsFeed;
use WPPack\Component\Hook\Attribute\AsHookSubscriber;
use WPPack\Component\Hook\Attribute\Feed\Action\Rss2ItemAction;

#[AsHookSubscriber]
#[AsFeed(slug: 'products', label: 'Product Feed')]
class ProductFeed extends AbstractFeed
{
    public function render(): void
    {
        header('Content-Type: application/rss+xml; charset=' . get_option('blog_charset'));
        load_template(ABSPATH . 'wp-includes/feed-rss2.php');
    }

    #[Rss2ItemAction]
    public function addProductPrice(): void
    {
        global $post;
        $price = get_post_meta($post->ID, '_price', true);
        if ($price) {
            echo '<price>' . esc_html($price) . '</price>';
        }
    }
}
```

Named Hook attributes such as `#[Rss2ItemAction]` apply to every RSS 2.0 feed. They need to be registered with the Hook component.

## Usage

### 1. Registering a custom feed (AbstractFeed + AsFeed)

Extend `AbstractFeed` and specify the metadata with the `#[AsFeed]` attribute. Implement the feed output in the `render()` method.

```php
use WPPack\Component\Feed\AbstractFeed;
use WPPack\Component\Feed\Attribute\AsFeed;

#[AsFeed(slug: 'products', label: 'Product Feed')]
class ProductFeed extends AbstractFeed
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

Instantiating a class without `#[AsFeed]` throws a `LogicException`. If you define a constructor, call `parent::__construct()`.

#### AsFeed attribute

| Parameter | Type | Required | Default | Description |
|-----------|------|------|-----------|------|
| `slug` | `string` | Yes | — | Feed URL slug (`/feed/{slug}/`) |
| `label` | `string` | No | `''` | Feed title (metadata; not used in the feed output) |

The values are available as `$feed->slug` and `$feed->label`.

#### FeedRegistry

`FeedRegistry` manages several feeds in one place. `register()` calls `add_feed()`, so run it on the `init` hook.

```php
use WPPack\Component\Feed\FeedRegistry;

$registry = new FeedRegistry();

add_action('init', function () use ($registry): void {
    $registry->register(new ProductFeed());
    $registry->register(new EventFeed());

    // Check the registration
    $registry->has('products');           // true
    $registry->all();      // ['products' => ProductFeed, 'events' => EventFeed]
});
```

After you add a feed, you need to refresh the rewrite rules (save Settings > Permalinks, or call `flush_rewrite_rules()`).

### 2. Changing existing feeds (Named Hook attributes)

You can change existing RSS/Atom feeds with the Named Hook attributes. You do not need to extend `AbstractFeed`.

```php
use WPPack\Component\Hook\Attribute\AsHookSubscriber;
use WPPack\Component\Hook\Attribute\Feed\Action\Rss2ItemAction;
use WPPack\Component\Hook\Attribute\Feed\Action\Rss2NsAction;
use WPPack\Component\Hook\Attribute\Feed\Filter\TheExcerptRssFilter;

#[AsHookSubscriber]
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

    #[TheExcerptRssFilter]
    public function customizeExcerpt(string $excerpt): string
    {
        return wp_trim_words(strip_tags($excerpt), 30);
    }
}
```

### Controlling the feed query

```php
use WPPack\Component\Hook\Attribute\AsHookSubscriber;
use WPPack\Component\Hook\Attribute\Query\Action\PreGetPostsAction;

#[AsHookSubscriber]
class FeedQueryModifier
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

## Named Hook attributes

→ See the [Hook component documentation](../hook/feed.md).

## Main classes

| Class | Description |
|--------|------|
| `AbstractFeed` | Base class for custom feeds. `#[AsFeed]` specifies the metadata, `render()` outputs the feed, and `register()` calls `add_feed()` |
| `AsFeed` | Class-level attribute. Takes `slug` (required) and `label` (optional) |
| `FeedRegistry` | Registers and manages feeds in one place. `register()`, `has()`, `all()` |

## Dependencies

### Optional
- **Hook component** — needed only when you use the Named Hook attributes
