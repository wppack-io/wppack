# Query Component

[English](../../../components/query/README.md) | 日本語

**Package:** `wppack/query`
**Namespace:** `WPPack\Component\Query\`
**Category:** Data

Query コンポーネントは、WordPress のネイティブクエリ（`WP_Query`、`WP_User_Query`、`WP_Term_Query`）に対する型安全で流暢なラッパーを提供します。

## Query コンポーネント vs Database コンポーネント

| | Query | Database |
|---|---|---|
| **対象** | WordPress ネイティブクエリ | カスタムテーブル |
| **ラップ対象** | `WP_Query`, `WP_User_Query`, `WP_Term_Query` | `$wpdb` |
| **用途** | 投稿・ユーザー・タームの検索 | カスタムテーブルへの CRUD 操作 |
| **使い分け** | WordPress 標準のデータ（投稿、ページ、カスタム投稿タイプ、ユーザー、タクソノミー）を扱う場合 | `dbDelta()` で作成したカスタムテーブルを扱う場合 |

> [!TIP]
> WordPress の `wp_posts`、`wp_users`、`wp_terms` テーブルに対するクエリには **Query コンポーネント**を使用してください。独自に作成したカスタムテーブルに対するクエリには **Database コンポーネント**を使用してください。

## インストール

```bash
composer require wppack/query
```

## このコンポーネントの機能

- **DI ファースト** — `QueryFactory` をコンストラクタ注入して使用
- **流暢なクエリビルダー** — チェーン可能なメソッドで可読性の高いコード
- **統一 `where()` API** — `where('p.status = :status')`, `where('m.key = :val')`, `where('t.category IN :ids')` で標準フィールド・meta_query・tax_query を統一的に構築
- **プレフィックスルーティング** — `p.` で標準フィールド、`m.` で meta_query、`t.` で tax_query を自動ルーティング
- **Doctrine 互換** — `setMaxResults()`, `setFirstResult()`, `setParameter()` で Doctrine ORM に近い操作感
- **統一インターフェース** — 投稿・ユーザー・タームに対する一貫した API
- **実行メソッドで取得形式を選択** — `get()`, `first()`, `getIds()`, `count()`, `exists()`

## 基本コンセプト

### Before（従来の WordPress）

```php
// 従来の WordPress — 複雑な配列構文
$query = new WP_Query([
    'post_type' => 'product',
    'post_status' => 'publish',
    'posts_per_page' => 10,
    'meta_query' => [
        'relation' => 'AND',
        [
            'key' => 'featured',
            'value' => '1',
            'compare' => '='
        ],
        [
            'key' => 'price',
            'value' => 100,
            'compare' => '<='
        ]
    ],
    'tax_query' => [
        [
            'taxonomy' => 'product_category',
            'field' => 'slug',
            'terms' => ['electronics']
        ]
    ],
    'orderby' => 'meta_value_num',
    'meta_key' => 'price',
    'order' => 'ASC'
]);

$products = [];
while ($query->have_posts()) {
    $query->the_post();
    $products[] = get_post();
}
wp_reset_postdata();
```

### After（WPPack）

```php
use WPPack\Component\Query\Enum\Order;
use WPPack\Component\Query\QueryFactory;

public function __construct(private readonly QueryFactory $query) {}

$result = $this->query->posts('product')
    ->where('p.status = :status')
    ->andWhere('m.featured = :feat')
    ->andWhere('m.price:numeric <= :price')
    ->andWhere('t.product_category:slug IN :cats')
    ->setParameter('status', 'publish')
    ->setParameter('feat', true)
    ->setParameter('price', 100)
    ->setParameter('cats', ['electronics'])
    ->orderBy('m.price:numeric', Order::Asc)
    ->setMaxResults(10)
    ->get();

foreach ($result as $post) {
    // $post は WP_Post
}
```

## エントリポイント: QueryFactory

`QueryFactory` を DI コンテナから注入して使用します:

```php
use WPPack\Component\Query\QueryFactory;
use WPPack\Component\Query\Result\PostQueryResult;

class ProductService
{
    public function __construct(
        private readonly QueryFactory $query,
    ) {}

    public function getFeaturedProducts(): PostQueryResult
    {
        return $this->query->posts('product')
            ->where('p.status = :status')
            ->andWhere('m.featured = :feat')
            ->setParameter('status', 'publish')
            ->setParameter('feat', true)
            ->setMaxResults(10)
            ->get();
    }
}
```

### ファクトリメソッド

```php
// 投稿クエリ
$this->query->posts('product');          // post_type 指定
$this->query->posts(['post', 'page']);   // 複数 post_type
$this->query->posts();                   // post_type 未指定

// ユーザークエリ
$this->query->users();

// タームクエリ
$this->query->terms('category');         // taxonomy 指定
$this->query->terms(['category', 'post_tag']); // 複数 taxonomy
$this->query->terms();                  // taxonomy 未指定
```

## where / andWhere / orWhere（式パース + setParameter）

Doctrine DQL ライクな式文字列で標準フィールド・meta_query・tax_query を統一的に構築します。

### 式の構文

```
<prefix>.<key>[:<hint>] <operator> [:<placeholder>]
```

| 要素 | 説明 | 例 |
|------|------|-----|
| prefix | `p` / `post` = 標準投稿フィールド, `u` / `user` = 標準ユーザーフィールド, `t` / `term` = 標準タームフィールド, `m` / `meta` = meta_query, `t` / `tax` / `taxonomy` = tax_query（投稿クエリ時） | `p.status`, `u.role`, `t.slug`, `m.price`, `t.category`（tax_query） |
| key | フィールド名、meta キー、またはタクソノミー名 | `status`, `role`, `price`, `category` |
| hint | meta → type (numeric, date 等), tax → field (slug, name 等) | `m.price:numeric`, `t.category:slug` |
| operator | 比較演算子 | `=`, `!=`, `>`, `>=`, `<`, `<=`, `LIKE`, `NOT LIKE`, `IN`, `NOT IN`, `BETWEEN`, `NOT BETWEEN`, `EXISTS`, `NOT EXISTS`, `REGEXP`, `NOT REGEXP`, `AND` |
| placeholder | `:name` で値を参照 | `:price`, `:cats` |

> [!NOTE]
> 式のパーサーはどの演算子もすべてのプレフィックスで受け付け、meta_query と tax_query へそのまま渡します。tax_query で WordPress が解釈するのは `IN`、`NOT IN`、`AND`、`EXISTS`、`NOT EXISTS` だけです。ターム 1 つを指定するときも `=` ではなく `IN` を使ってください。`AND` は tax_query 専用です。

### 標準フィールドプレフィックス

標準フィールドは `where()` 内で直接指定でき、対応する WordPress クエリ引数に変換されます。

#### 投稿（`p` / `post`）

| フィールド | 対応演算子 | WordPress 引数 |
|-----------|-----------|---------------|
| `p.type` | `=`, `IN` | `post_type` |
| `p.status` | `=`, `IN` | `post_status` |
| `p.author` | `=`, `IN`, `NOT IN` | `author`, `author__in`, `author__not_in` |
| `p.id` | `=`, `IN`, `NOT IN` | `p`, `post__in`, `post__not_in` |
| `p.parent` | `=`, `IN` | `post_parent`, `post_parent__in` |

#### ユーザー（`u` / `user`）

| フィールド | 対応演算子 | WordPress 引数 |
|-----------|-----------|---------------|
| `u.role` | `=`, `IN`, `NOT IN` | `role`, `role__in`, `role__not_in` |
| `u.id` | `=`, `IN`, `NOT IN` | `include`, `exclude` |

#### ターム（`t` / `term`）

| フィールド | 対応演算子 | WordPress 引数 |
|-----------|-----------|---------------|
| `t.taxonomy` | `=`, `IN` | `taxonomy` |
| `t.id` | `=`, `IN`, `NOT IN` | `include`, `exclude` |
| `t.slug` | `=`, `IN` | `slug` |
| `t.parent` | `=` | `parent` |

> [!NOTE]
> `t.` の意味はビルダーで決まります。投稿クエリでは常に tax_query（`t.category:slug IN :cats` の `category` はタクソノミー名）、タームクエリでは常に標準タームフィールドです。

表にないフィールドや演算子を使うと、実行メソッドか `toArray()` を呼んだときに `\InvalidArgumentException` になります。

### ヒントのデフォルト値

| prefix | hint 省略時のデフォルト |
|--------|----------------------|
| `m.` (meta) | type なし（WordPress デフォルト = CHAR） |
| `t.` (tax) | field = `term_id` |

### setParameter() / setParameters()

式中の `:placeholder` に対応する値を `setParameter()` でバインドします:

```php
->where('m.price:numeric <= :price')
->setParameter('price', 100)

// 複数パラメータを一括バインド
->where('m.price:numeric BETWEEN :range')
->setParameters(['range' => [100, 500]])
```

### AND 条件

```php
// where() と andWhere() は同じ条件リストに追加する（where() は前の条件を置き換えない）
$this->query->posts('product')
    ->where('p.status = :status')
    ->andWhere('m.featured = :feat')
    ->andWhere('m.price:numeric <= :price')
    ->setParameter('status', 'publish')
    ->setParameter('feat', true)
    ->setParameter('price', 100)
    ->get();

// → post_status: 'publish'
// → meta_query: ['relation' => 'AND', {featured=1}, {price<=100, type=NUMERIC}]
```

### OR 条件

```php
$this->query->posts('product')
    ->orWhere('m.featured = :feat')
    ->orWhere('m.on_sale = :sale')
    ->setParameter('feat', true)
    ->setParameter('sale', true)
    ->get();

// → meta_query: ['relation' => 'OR', {featured=1}, {on_sale=1}]
```

OR でまとまるのは `orWhere()` で追加した条件どうしだけです。`where()` / `andWhere()` で追加した条件とは AND で結ばれます:

```php
$this->query->posts('product')
    ->where('m.status = :status')
    ->orWhere('m.featured = :feat')
    ->orWhere('m.on_sale = :sale')
    ->setParameters(['status' => 'active', 'feat' => true, 'sale' => true])
    ->get();

// → status = 'active' AND (featured = 1 OR on_sale = 1)
```

meta_query と tax_query は別々に組み立てられ、WordPress が両者を AND で結びます。`orWhere('m.…')` と `orWhere('t.…')` を並べても、メタとタクソノミーの間は OR になりません。

### 複合条件（WQL 式）

単一の式文字列に複数の条件を書けます:

```php
$this->query->posts('product')
    ->where('m.status = :status AND m.price:numeric <= :price AND t.category IN :cats')
    ->setParameter('status', 'active')
    ->setParameter('price', 100)
    ->setParameter('cats', [1, 2])
    ->get();
```

> [!WARNING]
> パーサーは `OR` と括弧も受け付けますが、`OR` でつないだ条件のうち先頭のものは残りと AND で結ばれます。`where('m.a = :a OR m.b = :b')` は `m.a` と `m.b` の両方を満たす投稿だけを返します。OR 条件には `orWhere()` か、次の Closure ネストを使ってください。

#### WQL 式の文法

```
expression = or_expr
or_expr    = and_expr ( 'OR' and_expr )*
and_expr   = primary ( 'AND' primary )*
primary    = '(' expression ')' | condition
condition  = <prefix>.<key>[:<hint>] <operator> [:<placeholder>]
```

`AND` は `OR` より優先されます。

#### プレフィックス混在ルール

| コンテキスト | 例 | 許可 | 理由 |
|------------|---|------|------|
| トップレベル AND | `m.a = :a AND t.b IN :b` | OK | meta_query + tax_query に分割 |
| トップレベル OR | `m.a = :a OR t.b IN :b` | **NG** | WP で OR 横断不可 |
| 括弧内（同一プレフィックス） | `(m.a = :a OR m.b = :b)` | OK | 同一プレフィックス |
| 括弧内（混在） | `(m.a = :a OR t.b IN :b)` | **NG** | WP で表現不可 |

> [!NOTE]
> 標準フィールド（`p.`, `u.`, `t.`）は OR グループ内では使用できません。標準フィールドは WordPress クエリ引数に直接マッピングされるため、OR 条件を表現できないためです。

### 複合条件（Closure ネスト）

`andWhere()` と `orWhere()` には Closure も渡せます（`where()` は文字列だけ）。OR のグループは、Closure の中のすべての条件を `orWhere()` で追加して作ります:

```php
use WPPack\Component\Query\Condition\ConditionGroup;

// WHERE status = 'active' AND (featured = 1 OR on_sale = 1)
$this->query->posts('product')
    ->where('m.status = :status')
    ->andWhere(function (ConditionGroup $group): void {
        $group->orWhere('m.featured = :feat')
              ->orWhere('m.on_sale = :sale');
    })
    ->setParameter('status', 'active')
    ->setParameter('feat', true)
    ->setParameter('sale', true)
    ->get();
```

### EXISTS / NOT EXISTS

プレースホルダー不要で使用可能:

```php
->where('m.thumbnail EXISTS')
->andWhere('m.deleted_at NOT EXISTS')
```

## タクソノミー条件（tax_query）

`t.` / `tax.` / `taxonomy.` プレフィックスで tax_query を構築します:

```php
// 基本（term_id 指定）
->where('t.category IN :cats')
->setParameter('cats', [1, 2])

// slug 指定
->where('t.product_category:slug IN :cats')
->setParameter('cats', ['electronics'])

// 複数条件（AND）
->where('t.category IN :cats')
->andWhere('t.post_tag:slug IN :tags')
->setParameter('cats', [1])
->setParameter('tags', ['sale'])

// 複数条件（OR）
->orWhere('t.category IN :cats')
->orWhere('t.post_tag:slug IN :tags')
->setParameter('cats', [1])
->setParameter('tags', ['sale'])

// ネスト
->where('t.category IN :cats')
->andWhere(function (ConditionGroup $group): void {
    $group->orWhere('t.post_tag:slug IN :sale_tags')
          ->orWhere('t.post_tag:slug IN :clearance_tags');
})
->setParameter('cats', [1])
->setParameter('sale_tags', ['sale'])
->setParameter('clearance_tags', ['clearance'])

// EXISTS / NOT EXISTS
->where('t.category EXISTS')
->andWhere('t.post_tag NOT EXISTS')
```

## 投稿クエリ（PostQueryBuilder）

### 標準フィールドの指定

`where()` / `andWhere()` で `p.` プレフィックスを使って標準投稿フィールドを指定します:

```php
// post_status
->where('p.status = :status')->setParameter('status', 'publish')
->where('p.status IN :statuses')->setParameter('statuses', ['publish', 'draft'])

// author
->where('p.author = :author')->setParameter('author', 5)
->where('p.author IN :authors')->setParameter('authors', [5, 10])
->where('p.author NOT IN :excluded')->setParameter('excluded', [3])

// post ID
->where('p.id = :id')->setParameter('id', 42)
->where('p.id IN :ids')->setParameter('ids', [1, 2, 3])
->where('p.id NOT IN :excluded_ids')->setParameter('excluded_ids', [99])

// parent
->where('p.parent = :parent')->setParameter('parent', 10)
->where('p.parent IN :parents')->setParameter('parents', [10, 20])
```

組み合わせる場合は `andWhere()` を使います:

```php
$this->query->posts('product')
    ->where('p.status = :status')
    ->andWhere('p.author IN :authors')
    ->setParameter('status', 'publish')
    ->setParameter('authors', [5, 10])
    ->get();
```

### その他の投稿クエリメソッド

```php
$this->query->posts('product')
    ->search('keyword')                   // s = 'keyword'
    ->orderBy('date', 'DESC')             // orderby + order
    ->after('2024-01-01')                 // date_query
    ->before('2024-12-31')                // date_query
    ->date(['year' => 2024])              // date_query の条件を配列で追加
    ->setMaxResults(10)                   // posts_per_page = 10
    ->setFirstResult(5)                   // offset = 5
```

### Doctrine 互換ページネーション

| メソッド | WordPress 引数 | 説明 |
|---------|---------------|------|
| `setMaxResults(10)` | `posts_per_page` / `number` | 取得件数の上限 |
| `setFirstResult(20)` | `offset` | スキップする件数 |
| `setParameters([...])` | — | 複数パラメータを一括バインド |

```php
// 21件目〜30件目を取得
$this->query->posts('product')
    ->where('p.status = :status')
    ->setParameter('status', 'publish')
    ->setMaxResults(10)
    ->setFirstResult(20)
    ->get();
```

### ソート

```php
use WPPack\Component\Query\Enum\Order;

->orderBy('date', Order::Desc)                   // 通常のソート
->orderBy('title', 'ASC')                        // 文字列でも指定可
->orderBy('m.price:numeric', Order::Asc)         // メタ値でソート（プレフィックス + ヒント）
->addOrderBy('m.rating:numeric', Order::Desc)    // 複数ソート条件を追加
->orderBy(['date' => 'DESC', 'title' => 'ASC'])  // 配列は WP_Query の orderby にそのまま渡す（投稿クエリのみ）
```

文字列で方向を指定するときは大文字の `'ASC'` / `'DESC'` を使います。それ以外は `\ValueError` になります。方向を省略すると、投稿クエリは `DESC`、ユーザークエリとタームクエリは `ASC` です。

### パフォーマンスフラグ

```php
$this->query->posts('product')
    ->where('p.status = :status')
    ->setParameter('status', 'publish')
    ->noMetaCache()    // update_post_meta_cache = false
    ->noTermCache()    // update_post_term_cache = false
    ->withoutCount()   // no_found_rows = true（total/totalPages が 0 になる）
    ->setMaxResults(10)
    ->get();
```

### エスケープハッチ

```php
->arg('custom_key', $value)  // 任意の WP_Query arg を直接設定
```

### 実行メソッド

```php
$builder = $this->query->posts('product')
    ->where('p.status = :status')
    ->setParameter('status', 'publish')
    ->setMaxResults(10);

$result = $builder->get();       // PostQueryResult（WP_Post[] + pagination）
$post   = $builder->first();     // ?WP_Post（1件取得）
$ids    = $builder->getIds();    // list<int>（ID のみ、高速）
$count  = $builder->count();     // int（件数のみ、オブジェクト生成なし）
$exists = $builder->exists();    // bool（存在チェック、最速）
$args   = $builder->toArray();   // array（WP_Query args をデバッグ用に出力）
```

> [!NOTE]
> 上の例は各メソッドの戻り値を並べたものです。`first()`、`getIds()`、`count()`、`exists()` は `fields` や `posts_per_page` などの引数をビルダーに書き込むため、1 つのビルダーで続けて呼ぶと後の結果が変わります（たとえば `first()` の後の `getIds()` は 1 件しか返しません）。実行ごとに新しいビルダーを作ってください。

### PostQueryResult

```php
$result = $builder->get();

$result->all();          // list<WP_Post>
$result->first();        // ?WP_Post
$result->isEmpty();      // bool
$result->count();        // int（ページ内件数）
$result->ids();          // list<int>
$result->total;          // int（全件数）
$result->totalPages;     // int
$result->currentPage;    // int
$result->hasNextPage();  // bool
$result->wpQuery();      // WP_Query（エスケープハッチ）
foreach ($result as $post) { ... }  // IteratorAggregate
```

`currentPage` は `paged` 引数の値です。`setFirstResult()` では変わりません。ページ番号で取得するときは `->arg('paged', 2)` を使います。

## ユーザークエリ（UserQueryBuilder）

```php
$result = $this->query->users()
    ->where('u.role = :role')
    ->setParameter('role', 'author')
    ->andWhere('m.company = :company')
    ->setParameter('company', 'Acme')
    ->hasPublishedPosts()
    ->orderBy('display_name')
    ->setMaxResults(10)
    ->get();

// その他のメソッド
$builder->search('tanaka');              // search = '*tanaka*'
$builder->hasPublishedPosts('product');  // 指定した投稿タイプの公開投稿があるユーザー

// 実行メソッド
$result = $builder->get();       // UserQueryResult
$user   = $builder->first();     // ?WP_User
$ids    = $builder->getIds();    // list<int>
$count  = $builder->count();     // int
$exists = $builder->exists();    // bool
```

`UserQueryResult` のメソッドとプロパティは `PostQueryResult` と同じです（要素は `WP_User`、`wpQuery()` の代わりに `wpUserQuery()`）。

> [!NOTE]
> UserQueryBuilder では `u.`（標準ユーザーフィールド）と `m.`（meta）プレフィックスのみ使用可能です。`t.`（tax）プレフィックスは使用できません。

## タームクエリ（TermQueryBuilder）

```php
$result = $this->query->terms('category')
    ->hideEmpty()
    ->where('m.featured = :feat')
    ->setParameter('feat', true)
    ->orderBy('count', Order::Desc)
    ->setMaxResults(10)
    ->get();

// その他のメソッド
$builder->search('news');        // search = 'news'
$builder->childOf(10);           // child_of = 10

// 実行メソッド
$result = $builder->get();       // TermQueryResult
$term   = $builder->first();     // ?WP_Term
$ids    = $builder->getIds();    // list<int>
$count  = $builder->count();     // int
$exists = $builder->exists();    // bool
```

`TermQueryResult` には `all()`、`first()`、`isEmpty()`、`count()`、`ids()`、`total`、`wpTermQuery()` があります。`totalPages`、`currentPage`、`hasNextPage()` はありません。

> [!NOTE]
> TermQueryBuilder では `t.`（標準タームフィールド）と `m.`（meta）プレフィックスのみ使用可能です。`t.` プレフィックスはタームの標準フィールド（`t.slug`、`t.parent` 等）を指定するもので、投稿クエリにおける tax_query とは別概念です。検索対象のタクソノミーは `QueryFactory::terms('category')` で指定します。

## クイックスタート

### ブログクエリ

```php
<?php

use WPPack\Component\Query\Enum\Order;
use WPPack\Component\Query\QueryFactory;
use WPPack\Component\Query\Result\PostQueryResult;

class BlogService
{
    public function __construct(
        private readonly QueryFactory $query,
    ) {}

    public function getRecentPosts(int $limit = 10): PostQueryResult
    {
        return $this->query->posts('post')
            ->where('p.status = :status')
            ->setParameter('status', 'publish')
            ->orderBy('date', Order::Desc)
            ->setMaxResults($limit)
            ->get();
    }

    public function getFeaturedPosts(string $category, int $limit = 5): PostQueryResult
    {
        return $this->query->posts('post')
            ->where('p.status = :status')
            ->andWhere('m.featured = :feat')
            ->andWhere('t.category:slug IN :cats')
            ->setParameter('status', 'publish')
            ->setParameter('feat', true)
            ->setParameter('cats', [$category])
            ->orderBy('date', Order::Desc)
            ->setMaxResults($limit)
            ->get();
    }

    public function getAuthorPosts(int $authorId, int $limit = 20): PostQueryResult
    {
        return $this->query->posts('post')
            ->where('p.status = :status')
            ->andWhere('p.author = :author')
            ->setParameter('status', 'publish')
            ->setParameter('author', $authorId)
            ->orderBy('date', Order::Desc)
            ->setMaxResults($limit)
            ->get();
    }

    public function searchPosts(string $searchTerm, int $limit = 15): PostQueryResult
    {
        return $this->query->posts('post')
            ->where('p.status = :status')
            ->setParameter('status', 'publish')
            ->search($searchTerm)
            ->setMaxResults($limit)
            ->get();
    }
}
```

### EC クエリ

```php
<?php

use WPPack\Component\Query\Condition\ConditionGroup;
use WPPack\Component\Query\QueryFactory;
use WPPack\Component\Query\Result\PostQueryResult;

class ProductService
{
    public function __construct(
        private readonly QueryFactory $query,
    ) {}

    public function getProducts(array $filters = []): PostQueryResult
    {
        $builder = $this->query->posts('product')
            ->where('p.status = :status')
            ->andWhere('m.status = :meta_status')
            ->setParameter('status', 'publish')
            ->setParameter('meta_status', 'active');

        if (isset($filters['min_price'])) {
            $builder->andWhere('m.price:numeric >= :min_price')
                ->setParameter('min_price', $filters['min_price']);
        }

        if (isset($filters['max_price'])) {
            $builder->andWhere('m.price:numeric <= :max_price')
                ->setParameter('max_price', $filters['max_price']);
        }

        if (!empty($filters['categories'])) {
            $builder->andWhere('t.product_category:slug IN :cats')
                ->setParameter('cats', $filters['categories']);
        }

        if ($filters['in_stock_only'] ?? false) {
            $builder->andWhere('m.stock_quantity:numeric > :min_stock')
                ->setParameter('min_stock', 0);
        }

        return $builder
            ->orderBy($filters['sort_by'] ?? 'date', $filters['order'] ?? 'DESC')
            ->setMaxResults($filters['limit'] ?? 24)
            ->get();
    }

    public function getProductsWithComplexConditions(): PostQueryResult
    {
        // WHERE status = 'active' AND (featured = 1 OR on_sale = 1)
        return $this->query->posts('product')
            ->where('p.status = :status')
            ->andWhere('m.status = :meta_status')
            ->andWhere(function (ConditionGroup $group): void {
                $group->orWhere('m.featured = :feat')
                      ->orWhere('m.on_sale = :sale');
            })
            ->setParameter('status', 'publish')
            ->setParameter('meta_status', 'active')
            ->setParameter('feat', true)
            ->setParameter('sale', true)
            ->setMaxResults(24)
            ->get();
    }
}
```

### ユーザー・著者クエリ

```php
<?php

use WPPack\Component\Query\QueryFactory;
use WPPack\Component\Query\Result\UserQueryResult;

class UserService
{
    public function __construct(
        private readonly QueryFactory $query,
    ) {}

    public function getActiveAuthors(int $limit = 10): UserQueryResult
    {
        return $this->query->users()
            ->where('u.role IN :roles')
            ->setParameter('roles', ['author', 'editor', 'administrator'])
            ->hasPublishedPosts()
            ->orderBy('display_name')
            ->setMaxResults($limit)
            ->get();
    }
}
```

### タクソノミー・タームクエリ

```php
<?php

use WPPack\Component\Query\Enum\Order;
use WPPack\Component\Query\QueryFactory;
use WPPack\Component\Query\Result\TermQueryResult;

class CategoryService
{
    public function __construct(
        private readonly QueryFactory $query,
    ) {}

    public function getPopularCategories(int $limit = 10): TermQueryResult
    {
        return $this->query->terms('category')
            ->hideEmpty()
            ->orderBy('count', Order::Desc)
            ->setMaxResults($limit)
            ->get();
    }
}
```

## Named Hook アトリビュート

→ [Hook コンポーネントのドキュメント](../hook/query.md) を参照してください。

## Enum

`WPPack\Component\Query\Enum\` 名前空間にあります。`Order` は `orderBy()` / `addOrderBy()` に直接渡せます。ほかの Enum は `->value` で文字列にして使います。

| Enum | 値 |
|------|-----|
| `Order` | `ASC`, `DESC` |
| `PostStatus` | `publish`, `draft`, `pending`, `private`, `trash`, `auto-draft`, `inherit`, `future`, `any` |
| `MetaCompare` | meta_query の比較演算子 |
| `MetaType` | meta_query の型（`NUMERIC`, `DATE` 等） |
| `TaxField` | `term_id`, `name`, `slug`, `term_taxonomy_id` |
| `TaxOperator` | `IN`, `NOT IN`, `AND`, `EXISTS`, `NOT EXISTS` |

```php
use WPPack\Component\Query\Enum\PostStatus;

->where('p.status = :status')
->setParameter('status', PostStatus::Publish->value)
```

## エラー

| 例外 | 発生条件 | 発生するタイミング |
|------|---------|------------------|
| `\InvalidArgumentException` | 式の構文、プレフィックス、演算子の誤り。OR での標準フィールドの使用 | `where()` / `andWhere()` / `orWhere()` / `orderBy()` / `addOrderBy()` |
| `\InvalidArgumentException` | プレースホルダーの値が未設定。標準フィールドの名前や演算子が未対応 | 実行メソッド / `toArray()` |
| `\ValueError` | ソート方向の文字列が `ASC` / `DESC` でない | `orderBy()` / `addOrderBy()` |

## このコンポーネントの使用場面

**最適な用途:**
- 複数条件を持つ複雑な投稿クエリ
- DI を活用したテスタブルなクエリ構築
- カスタム投稿タイプを多用するプロジェクト
- 統一インターフェースで投稿・ユーザー・タームを検索

**別の方法を検討:**
- 基本的な `WP_Query` で十分なシンプルなクエリ
- カスタムテーブルへのクエリ（→ Database コンポーネントを使用）
- 投稿を ID で取得・保存する場合（→ PostType コンポーネントの `PostRepository`）

## 依存関係

### 必須
- PHP 8.2 以上
- WordPress 7.2 以上（`wordpress/core-implementation: ^7.2`）

### 推奨
- **Hook Component** — Named Hook アトリビュート
