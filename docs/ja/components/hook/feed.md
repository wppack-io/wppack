# Feed Named Hook アトリビュート

[English](../../../components/hook/feed.md) | 日本語

フィード（RSS 2.0、RSS 0.92、Atom）のフックに対応するアトリビュートです。名前空間は `WPPack\Component\Hook\Attribute\Feed\Action` と `WPPack\Component\Hook\Attribute\Feed\Filter` です。使い方は [Hook](README.md) を参照してください。

## アクション

| アトリビュート | WordPress フック | 説明 |
|---|---|---|
| `#[Rss2HeadAction]` | `rss2_head` | RSS 2.0 のヘッダーに出力する |
| `#[Rss2ItemAction]` | `rss2_item` | RSS 2.0 の各項目に出力する |
| `#[Rss2NsAction]` | `rss2_ns` | RSS 2.0 に XML 名前空間を追加する |
| `#[RssItemAction]` | `rss_item` | RSS 0.92 の各項目に出力する |
| `#[AtomHeadAction]` | `atom_head` | Atom のヘッダーに出力する |
| `#[AtomEntryAction]` | `atom_entry` | Atom の各エントリに出力する |

## フィルター

| アトリビュート | WordPress フック | 説明 |
|---|---|---|
| `#[TheContentFeedFilter]` | `the_content_feed` | フィードの本文を変更する |
| `#[TheExcerptRssFilter]` | `the_excerpt_rss` | フィードの抜粋を変更する |
| `#[TheTitleRssFilter]` | `the_title_rss` | フィードのタイトルを変更する |
| `#[BloginfoRssFilter]` | `bloginfo_rss` | フィードに出力するサイトの情報を変更する |
| `#[FeedContentTypeFilter]` | `feed_content_type` | フィードの Content-Type を変更する |
| `#[FeedLinksExtraFilter]` | `feed_links_extra_args` | 追加のフィードのリンクの引数を変更する |
| `#[FeedLinkFilter]` | `feed_link` | フィードのリンクを変更する |
| `#[SelfLinkFilter]` | `self_link` | フィードの自己参照リンクを変更する |
