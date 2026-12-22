# Feed コンポーネント

[English](../../../components/feed/README.md) | 日本語

**パッケージ:** `wppack/feed`
**名前空間:** `WPPack\Component\Feed\`
**Category:** Content

WordPress のカスタムフィードをアトリビュートベースで登録（`add_feed()`）するコンポーネントです。既存のフィード（RSS 2.0、Atom）のコンテンツの変更やフィードクエリの制御には、Hook コンポーネントのアトリビュートを使います。

## インストール

```bash
composer require wppack/feed
```

## 基本コンセプト

### Before（従来の WordPress）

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

### After（WPPack）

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

`#[Rss2ItemAction]` などの Named Hook アトリビュートは、すべての RSS 2.0 フィードに適用されます。Hook コンポーネントでの登録が必要です。

## 使い方

### 1. カスタムフィード登録（AbstractFeed + AsFeed）

`AbstractFeed` を継承し `#[AsFeed]` アトリビュートでメタデータを指定します。`render()` メソッドでフィード出力を実装します。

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

`wp-includes/feed-rss2.php` はメインクエリの投稿を出力するため、この例では `query_posts()` でメインクエリを置き換えています。

`#[AsFeed]` のないクラスをインスタンス化すると `LogicException` になります。コンストラクタを定義する場合は、`parent::__construct()` を呼んでください。

#### AsFeed アトリビュート

| パラメータ | 型 | 必須 | デフォルト | 説明 |
|-----------|------|------|-----------|------|
| `slug` | `string` | はい | — | フィード URL スラッグ（`/feed/{slug}/`） |
| `label` | `string` | いいえ | `''` | フィードタイトル（メタデータ用。フィードの出力には使われない） |

値は `$feed->slug` と `$feed->label` で参照できます。

#### FeedRegistry

`FeedRegistry` で複数のフィードを一括管理できます。`register()` は `add_feed()` を呼び出すため、`init` フックで実行します。

```php
use WPPack\Component\Feed\FeedRegistry;

$registry = new FeedRegistry();

add_action('init', function () use ($registry): void {
    $registry->register(new ProductFeed());
    $registry->register(new EventFeed());

    // 登録確認
    $registry->has('products');           // true
    $registry->all();      // ['products' => ProductFeed, 'events' => EventFeed]
});
```

フィードを追加した後は、リライトルールの更新（設定 > パーマリンクの保存、または `flush_rewrite_rules()`）が必要です。

### 2. 既存フィード修正（Named Hook アトリビュート）

既存の RSS/Atom フィードを Named Hook アトリビュートで修正できます。`AbstractFeed` の継承は不要です。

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

### フィードクエリの制御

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

## Named Hook アトリビュート

→ [Hook コンポーネントのドキュメント](../hook/feed.md) を参照してください。

## 主要クラス

| クラス | 説明 |
|--------|------|
| `AbstractFeed` | カスタムフィードの基底クラス。`#[AsFeed]` でメタデータ指定、`render()` で出力、`register()` で `add_feed()` を呼び出し |
| `AsFeed` | クラスレベルアトリビュート。`slug`（必須）と `label`（オプション）を指定 |
| `FeedRegistry` | フィードの一括登録・管理。`register()`, `has()`, `all()` |

## 依存関係

### オプション
- **Hook コンポーネント** — Named Hook アトリビュート使用時のみ必要
