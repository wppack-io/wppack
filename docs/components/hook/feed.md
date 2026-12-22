# Feed named hook attributes

English | [日本語](../../ja/components/hook/feed.md)

## Named hook attributes

> Recommended location for subscribers that use named hooks: `src/Feed/Subscriber/`

### Action

```php
// RSS 2.0
#[Rss2HeadAction(priority?: int = 10)]           // rss2_head — RSS 2.0 header
#[Rss2ItemAction(priority?: int = 10)]            // rss2_item — RSS 2.0 item
#[Rss2NsAction(priority?: int = 10)]              // rss2_ns — RSS 2.0 namespace

// RSS 0.92
#[RssChannelAction(priority?: int = 10)]          // rss_channel — RSS channel
#[RssItemAction(priority?: int = 10)]             // rss_item — RSS item

// Atom
#[AtomHeadAction(priority?: int = 10)]            // atom_head — Atom header
#[AtomEntryAction(priority?: int = 10)]           // atom_entry — Atom entry

// Comment feed
#[CommentFeedRssAction(priority?: int = 10)]      // comment_feed_rss — Comment feed
```

### Filter

```php
// Content filters
#[TheContentFeedFilter(priority?: int = 10)]      // the_content_feed — Feed content
#[TheExcerptRssFilter(priority?: int = 10)]       // the_excerpt_rss — Feed excerpt
#[TheTitleRssFilter(priority?: int = 10)]         // the_title_rss — Feed title

// Feed settings
#[BloginfoRssFilter(priority?: int = 10)]         // bloginfo_rss — Blog information
#[FeedContentTypeFilter(priority?: int = 10)]     // feed_content_type — Content type
#[FeedLinksExtraFilter(priority?: int = 10)]      // feed_links_extra — Extra feed links
#[FeedLinkFilter(priority?: int = 10)]            // feed_link — Feed link
#[SelfLinkFilter(priority?: int = 10)]            // self_link — Self link
```

The actions are in the `WPPack\Component\Hook\Attribute\Feed\Action` namespace, and the filters are in the `WPPack\Component\Hook\Attribute\Feed\Filter` namespace.

> WordPress core does not fire `rss_channel`, `comment_feed_rss`, or `feed_links_extra`. For the corresponding core hooks, use the generic attributes: `#[Action('rss_head')]`, `#[Action('commentsrss2_head')]` / `#[Action('commentrss2_item')]`, and `#[Filter('feed_links_extra_args')]`.
