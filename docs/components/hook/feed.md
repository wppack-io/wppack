# Feed named hook attributes

English | [日本語](../../ja/components/hook/feed.md)

Attributes for the hooks of the feeds (RSS 2.0, RSS 0.92 and Atom). The namespaces are `WPPack\Component\Hook\Attribute\Feed\Action` and `WPPack\Component\Hook\Attribute\Feed\Filter`. For usage, see [Hook](README.md).

## Actions

| Attribute | WordPress hook | Description |
|---|---|---|
| `#[Rss2HeadAction]` | `rss2_head` | Output in the RSS 2.0 header |
| `#[Rss2ItemAction]` | `rss2_item` | Output in each RSS 2.0 item |
| `#[Rss2NsAction]` | `rss2_ns` | Add XML namespaces to RSS 2.0 |
| `#[RssItemAction]` | `rss_item` | Output in each RSS 0.92 item |
| `#[AtomHeadAction]` | `atom_head` | Output in the Atom header |
| `#[AtomEntryAction]` | `atom_entry` | Output in each Atom entry |

## Filters

| Attribute | WordPress hook | Description |
|---|---|---|
| `#[TheContentFeedFilter]` | `the_content_feed` | Change the content in the feed |
| `#[TheExcerptRssFilter]` | `the_excerpt_rss` | Change the excerpt in the feed |
| `#[TheTitleRssFilter]` | `the_title_rss` | Change the title in the feed |
| `#[BloginfoRssFilter]` | `bloginfo_rss` | Change the site information in the feed |
| `#[FeedContentTypeFilter]` | `feed_content_type` | Change the Content-Type of the feed |
| `#[FeedLinksExtraFilter]` | `feed_links_extra_args` | Change the arguments of the extra feed links |
| `#[FeedLinkFilter]` | `feed_link` | Change the feed link |
| `#[SelfLinkFilter]` | `self_link` | Change the self link of the feed |
