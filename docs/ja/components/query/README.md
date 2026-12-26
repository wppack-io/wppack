# Query

[English](../../../components/query/README.md) | 日本語

投稿、ユーザー、タームを検索するコンポーネントです。`WP_Query`、`WP_User_Query`、`WP_Term_Query` の引数を、メソッドと条件式で組み立てます。標準のフィールド、メタデータ、タクソノミーの条件を、同じ書き方で指定できます。

独自のテーブルを検索する場合は、[Database](../database/README.md) を使用します。

## 目的別の案内

| 目的 | ページ |
|---|---|
| 基本的な使い方を知る | このページの[最初のクエリを実行する](#最初のクエリを実行する) |
| 条件式の書き方を調べる、AND と OR を組み合わせる | [条件の指定](conditions.md) |
| 並べ替え、件数、日付などを指定する、結果を取得する | [クエリの作成と実行](queries.md) |
| ブログ、商品、著者、カテゴリーの検索例を参照する | [使用例](examples.md) |
| 式の文法、Enum、例外を調べる | [リファレンス](reference.md) |
| `pre_get_posts` などのフックを使用する | [Query Named Hook アトリビュート](../hook/query.md) |
| 投稿を ID で取得、保存する | [PostType](../post-type/README.md) の `PostRepository` |

## インストール

```bash
composer require wppack/query
```

## 最初のクエリを実行する

公開中の商品のうち、価格が 100 以下で、`electronics` カテゴリーに属するものを、価格の安い順に 10 件取得する例です。

```php
use WPPack\Component\Query\Enum\Order;
use WPPack\Component\Query\QueryFactory;

$query = new QueryFactory();

$result = $query->posts('product')
    ->where('p.status = :status')
    ->andWhere('m.price:numeric <= :price')
    ->andWhere('t.product_category:slug IN :categories')
    ->setParameter('status', 'publish')
    ->setParameter('price', 100)
    ->setParameter('categories', ['electronics'])
    ->orderBy('m.price:numeric', Order::Asc)
    ->setMaxResults(10)
    ->get();

foreach ($result as $post) {
    echo $post->post_title; // $post は WP_Post
}
```

条件式の先頭の文字が、条件の対象を表します。

| 式 | 対象 |
|---|---|
| `p.status` | 投稿の標準フィールド |
| `m.price` | メタデータ（`meta_query`） |
| `t.product_category` | タクソノミー（`tax_query`） |

`:price` のような名前はプレースホルダです。値は `setParameter()` で指定します。

## QueryFactory を注入する

DI コンテナを使用する場合は、`QueryFactory` をコンストラクタで受け取ります。

```php
use WPPack\Component\Query\QueryFactory;
use WPPack\Component\Query\Result\PostQueryResult;

final class ProductService
{
    public function __construct(
        private readonly QueryFactory $query,
    ) {}

    public function getFeaturedProducts(): PostQueryResult
    {
        return $this->query->posts('product')
            ->where('p.status = :status')
            ->andWhere('m.featured = :featured')
            ->setParameter('status', 'publish')
            ->setParameter('featured', true)
            ->setMaxResults(10)
            ->get();
    }
}
```

## 検索の対象を選択する

| メソッド | 対象 | 使用するクラス |
|---|---|---|
| `posts('product')` | 投稿。引数は投稿タイプ | `WP_Query` |
| `users()` | ユーザー | `WP_User_Query` |
| `terms('category')` | ターム。引数はタクソノミー | `WP_Term_Query` |

`posts()` と `terms()` には、`['post', 'page']` のような配列も渡せます。引数は省略できます。

## 動作条件

PHP 8.2 以上、WordPress 7.2 以上
