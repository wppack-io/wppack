# Feed

[English](../../../components/feed/README.md) | 日本語

WordPress の独自のフィードを、クラスとアトリビュートで定義して登録するコンポーネントです。登録には WordPress の `add_feed()` を使用します。

## 目的別の案内

| 目的 | ページ |
|---|---|
| 独自のフィードを追加する | このページの[最初のフィードを登録する](#最初のフィードを登録する) |
| 既存のフィード（RSS 2.0、Atom）の内容を変更する | このページの[既存のフィードを変更する](#既存のフィードを変更する) |
| フィードに含める投稿を変更する | このページの[フィードのクエリを変更する](#フィードのクエリを変更する) |
| フィードのフックに対応するアトリビュートを探す | [Feed Named Hook アトリビュート](../hook/feed.md) |
| クラスとメソッドを調べる | このページの[クラス](#クラス) |

## インストール

```bash
composer require wppack/feed
```

[既存のフィード](#既存のフィードを変更する)や[クエリ](#フィードのクエリを変更する)をアトリビュートで変更する場合は、`wppack/hook` も必要です。

## 最初のフィードを登録する

商品の一覧を `/feed/products/` で配信する例です。

### 1. フィードを定義する

`AbstractFeed` を継承し、`#[AsFeed]` を付けて、`render()` でフィードを出力します。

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

`wp-includes/feed-rss2.php` はメインクエリの投稿を出力します。そのため、この例では `query_posts()` でメインクエリを置き換えています。

### 2. 登録する

`FeedRegistry::register()` は `add_feed()` を呼び出すため、`init` フックで実行します。

```php
use WPPack\Component\Feed\FeedRegistry;

$registry = new FeedRegistry();

add_action('init', static function () use ($registry): void {
    $registry->register(new ProductFeed());
});
```

### 3. リライトルールを更新する

フィードを追加した後は、「設定 > パーマリンク」で設定を保存するか、`flush_rewrite_rules()` を実行します。

## AsFeed の引数

| 引数 | 型 | デフォルト | 説明 |
|---|---|---|---|
| `slug` | `string` | （必須） | フィードの URL のスラッグ（`/feed/{slug}/`） |
| `label` | `string` | `''` | フィードの名前。フィードの出力には使用されない |

値は `$feed->slug` と `$feed->label` で参照できます。

`#[AsFeed]` のないクラスをインスタンス化すると、`LogicException` がスローされます。コンストラクタを定義する場合は、`parent::__construct()` を呼び出してください。

## 既存のフィードを変更する

[Hook](../hook/README.md) のアトリビュートを使用します。`AbstractFeed` の継承は不要です。次の例では、RSS 2.0 の各項目に価格を追加し、抜粋を短くします。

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

`#[Rss2ItemAction]` などのアトリビュートは、`feed-rss2.php` を使用する独自のフィードを含む、すべての RSS 2.0 フィードに適用されます。

## フィードのクエリを変更する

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

## クラス

| クラス | 説明 |
|---|---|
| `AbstractFeed` | 独自のフィードの基底クラス。`render()` でフィードを出力し、`register()` で `add_feed()` を呼び出す |
| `Attribute\AsFeed` | フィードの `slug` と `label` を指定するアトリビュート |
| `FeedRegistry` | フィードを登録、管理する |

| `FeedRegistry` のメソッド | 戻り値 | 説明 |
|---|---|---|
| `register(AbstractFeed $feed)` | `void` | フィードを登録する |
| `has(string $slug)` | `bool` | フィードが登録されているかどうか |
| `all()` | `array<string, AbstractFeed>` | スラッグをキーとする、登録済みのフィードの配列を返す |
