# Query Component

English | [日本語](../../ja/components/query/README.md)

**Package:** `wppack/query`
**Namespace:** `WPPack\Component\Query\`
**Category:** Data

The Query component provides a type-safe, fluent wrapper around the native WordPress queries (`WP_Query`, `WP_User_Query`, `WP_Term_Query`).

## Query component vs Database component

| | Query | Database |
|---|---|---|
| **Target** | Native WordPress queries | Custom tables |
| **Wraps** | `WP_Query`, `WP_User_Query`, `WP_Term_Query` | `$wpdb` |
| **Purpose** | Finding posts, users, and terms | CRUD operations on custom tables |
| **When to use** | You work with standard WordPress data (posts, pages, custom post types, users, taxonomies) | You work with custom tables created with `dbDelta()` |

> [!TIP]
> Use the **Query component** for queries on the WordPress `wp_posts`, `wp_users`, and `wp_terms` tables. Use the **Database component** for queries on custom tables that you created yourself.

## Installation

```bash
composer require wppack/query
```

## Features

- **DI first** — inject `QueryFactory` through the constructor
- **Fluent query builder** — readable code with chainable methods
- **Unified `where()` API** — `where('p.status = :status')`, `where('m.key = :val')`, and `where('t.category IN :ids')` build standard fields, meta_query, and tax_query in the same way
- **Prefix routing** — `p.` goes to standard fields, `m.` to meta_query, and `t.` to tax_query
- **Doctrine compatible** — `setMaxResults()`, `setFirstResult()`, and `setParameter()` feel close to Doctrine ORM
- **Uniform interface** — a consistent API for posts, users, and terms
- **The execution method decides the result format** — `get()`, `first()`, `getIds()`, `count()`, `exists()`

## Basic concepts

### Before (plain WordPress)

```php
// Plain WordPress — nested array syntax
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

### After (WPPack)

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
    // $post is a WP_Post
}
```

## Entry point: QueryFactory

Inject `QueryFactory` from the DI container:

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

### Factory methods

```php
// Post queries
$this->query->posts('product');          // one post_type
$this->query->posts(['post', 'page']);   // several post_types
$this->query->posts();                   // no post_type

// User queries
$this->query->users();

// Term queries
$this->query->terms('category');         // one taxonomy
$this->query->terms(['category', 'post_tag']); // several taxonomies
$this->query->terms();                  // no taxonomy
```

## where / andWhere / orWhere (expression parsing + setParameter)

Expression strings in the style of Doctrine DQL build standard fields, meta_query, and tax_query in the same way.

### Expression syntax

```
<prefix>.<key>[:<hint>] <operator> [:<placeholder>]
```

| Element | Description | Example |
|------|------|-----|
| prefix | `p` / `post` = standard post field, `u` / `user` = standard user field, `t` / `term` = standard term field, `m` / `meta` = meta_query, `t` / `tax` / `taxonomy` = tax_query (in post queries) | `p.status`, `u.role`, `t.slug`, `m.price`, `t.category` (tax_query) |
| key | Field name, meta key, or taxonomy name | `status`, `role`, `price`, `category` |
| hint | meta → type (numeric, date, and so on), tax → field (slug, name, and so on) | `m.price:numeric`, `t.category:slug` |
| operator | Comparison operator | `=`, `!=`, `>`, `>=`, `<`, `<=`, `LIKE`, `NOT LIKE`, `IN`, `NOT IN`, `BETWEEN`, `NOT BETWEEN`, `EXISTS`, `NOT EXISTS`, `REGEXP`, `NOT REGEXP`, `AND` |
| placeholder | `:name` refers to a value | `:price`, `:cats` |

> [!NOTE]
> The expression parser accepts every operator with every prefix and passes it to meta_query and tax_query as is. In a tax_query, WordPress understands only `IN`, `NOT IN`, `AND`, `EXISTS`, and `NOT EXISTS`. Use `IN` instead of `=` even for a single term. `AND` is for tax_query only.

### Standard field prefixes

You can write standard fields directly in `where()`. They are converted to the matching WordPress query arguments.

#### Posts (`p` / `post`)

| Field | Operators | WordPress argument |
|-----------|-----------|---------------|
| `p.type` | `=`, `IN` | `post_type` |
| `p.status` | `=`, `IN` | `post_status` |
| `p.author` | `=`, `IN`, `NOT IN` | `author`, `author__in`, `author__not_in` |
| `p.id` | `=`, `IN`, `NOT IN` | `p`, `post__in`, `post__not_in` |
| `p.parent` | `=`, `IN` | `post_parent`, `post_parent__in` |

#### Users (`u` / `user`)

| Field | Operators | WordPress argument |
|-----------|-----------|---------------|
| `u.role` | `=`, `IN`, `NOT IN` | `role`, `role__in`, `role__not_in` |
| `u.id` | `=`, `IN`, `NOT IN` | `include`, `exclude` |

#### Terms (`t` / `term`)

| Field | Operators | WordPress argument |
|-----------|-----------|---------------|
| `t.taxonomy` | `=`, `IN` | `taxonomy` |
| `t.id` | `=`, `IN`, `NOT IN` | `include`, `exclude` |
| `t.slug` | `=`, `IN` | `slug` |
| `t.parent` | `=` | `parent` |

> [!NOTE]
> The builder decides what `t.` means. In a post query it is always tax_query (`category` in `t.category:slug IN :cats` is the taxonomy name). In a term query it is always a standard term field.

A field or operator that is not in the tables raises `\InvalidArgumentException` when you call an execution method or `toArray()`.

### Hint defaults

| prefix | Default without a hint |
|--------|----------------------|
| `m.` (meta) | no type (WordPress default = CHAR) |
| `t.` (tax) | field = `term_id` |

### setParameter() / setParameters()

`setParameter()` binds a value to a `:placeholder` in the expression:

```php
->where('m.price:numeric <= :price')
->setParameter('price', 100)

// Bind several parameters at once
->where('m.price:numeric BETWEEN :range')
->setParameters(['range' => [100, 500]])
```

### AND conditions

```php
// where() and andWhere() add to the same list of conditions (where() does not replace earlier ones)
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

### OR conditions

```php
$this->query->posts('product')
    ->orWhere('m.featured = :feat')
    ->orWhere('m.on_sale = :sale')
    ->setParameter('feat', true)
    ->setParameter('sale', true)
    ->get();

// → meta_query: ['relation' => 'OR', {featured=1}, {on_sale=1}]
```

OR joins only the conditions added with `orWhere()`. They are joined with AND to the conditions added with `where()` / `andWhere()`:

```php
$this->query->posts('product')
    ->where('m.status = :status')
    ->orWhere('m.featured = :feat')
    ->orWhere('m.on_sale = :sale')
    ->setParameters(['status' => 'active', 'feat' => true, 'sale' => true])
    ->get();

// → status = 'active' AND (featured = 1 OR on_sale = 1)
```

meta_query and tax_query are built separately, and WordPress joins the two with AND. Putting `orWhere('m.…')` next to `orWhere('t.…')` does not create an OR between meta and taxonomy.

### Compound conditions (WQL expressions)

A single expression string can hold several conditions:

```php
$this->query->posts('product')
    ->where('m.status = :status AND m.price:numeric <= :price AND t.category IN :cats')
    ->setParameter('status', 'active')
    ->setParameter('price', 100)
    ->setParameter('cats', [1, 2])
    ->get();
```

> [!WARNING]
> The parser also accepts `OR` and parentheses, but it joins the first of the conditions connected by `OR` to the rest with AND. `where('m.a = :a OR m.b = :b')` returns only posts that match both `m.a` and `m.b`. For OR conditions, use `orWhere()` or the closure nesting described below.

#### WQL grammar

```
expression = or_expr
or_expr    = and_expr ( 'OR' and_expr )*
and_expr   = primary ( 'AND' primary )*
primary    = '(' expression ')' | condition
condition  = <prefix>.<key>[:<hint>] <operator> [:<placeholder>]
```

`AND` takes precedence over `OR`.

#### Rules for mixing prefixes

| Context | Example | Allowed | Reason |
|------------|---|------|------|
| Top-level AND | `m.a = :a AND t.b IN :b` | Yes | Split into meta_query + tax_query |
| Top-level OR | `m.a = :a OR t.b IN :b` | **No** | WordPress has no OR across the two |
| Inside parentheses (same prefix) | `(m.a = :a OR m.b = :b)` | Yes | Same prefix |
| Inside parentheses (mixed) | `(m.a = :a OR t.b IN :b)` | **No** | WordPress cannot express it |

> [!NOTE]
> Standard fields (`p.`, `u.`, `t.`) cannot be used inside an OR group. They map directly to WordPress query arguments, which cannot express OR.

### Compound conditions (closure nesting)

`andWhere()` and `orWhere()` also accept a closure (`where()` takes only a string). To create an OR group, add every condition in the closure with `orWhere()`:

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

These need no placeholder:

```php
->where('m.thumbnail EXISTS')
->andWhere('m.deleted_at NOT EXISTS')
```

## Taxonomy conditions (tax_query)

The `t.` / `tax.` / `taxonomy.` prefixes build a tax_query:

```php
// Basic (by term_id)
->where('t.category IN :cats')
->setParameter('cats', [1, 2])

// By slug
->where('t.product_category:slug IN :cats')
->setParameter('cats', ['electronics'])

// Several conditions (AND)
->where('t.category IN :cats')
->andWhere('t.post_tag:slug IN :tags')
->setParameter('cats', [1])
->setParameter('tags', ['sale'])

// Several conditions (OR)
->orWhere('t.category IN :cats')
->orWhere('t.post_tag:slug IN :tags')
->setParameter('cats', [1])
->setParameter('tags', ['sale'])

// Nested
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

## Post queries (PostQueryBuilder)

### Standard fields

Use the `p.` prefix in `where()` / `andWhere()` for standard post fields:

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

Use `andWhere()` to combine them:

```php
$this->query->posts('product')
    ->where('p.status = :status')
    ->andWhere('p.author IN :authors')
    ->setParameter('status', 'publish')
    ->setParameter('authors', [5, 10])
    ->get();
```

### Other post query methods

```php
$this->query->posts('product')
    ->search('keyword')                   // s = 'keyword'
    ->orderBy('date', 'DESC')             // orderby + order
    ->after('2024-01-01')                 // date_query
    ->before('2024-12-31')                // date_query
    ->date(['year' => 2024])              // add a date_query condition as an array
    ->setMaxResults(10)                   // posts_per_page = 10
    ->setFirstResult(5)                   // offset = 5
```

### Doctrine-compatible pagination

| Method | WordPress argument | Description |
|---------|---------------|------|
| `setMaxResults(10)` | `posts_per_page` / `number` | Maximum number of results |
| `setFirstResult(20)` | `offset` | Number of results to skip |
| `setParameters([...])` | — | Binds several parameters at once |

```php
// Get results 21 to 30
$this->query->posts('product')
    ->where('p.status = :status')
    ->setParameter('status', 'publish')
    ->setMaxResults(10)
    ->setFirstResult(20)
    ->get();
```

### Sorting

```php
use WPPack\Component\Query\Enum\Order;

->orderBy('date', Order::Desc)                   // plain sort
->orderBy('title', 'ASC')                        // a string works too
->orderBy('m.price:numeric', Order::Asc)         // sort by a meta value (prefix + hint)
->addOrderBy('m.rating:numeric', Order::Desc)    // add another sort condition
->orderBy(['date' => 'DESC', 'title' => 'ASC'])  // an array goes to WP_Query's orderby as is (post queries only)
```

A direction given as a string must be uppercase: `'ASC'` or `'DESC'`. Anything else raises `\ValueError`. Without a direction, post queries use `DESC`; user and term queries use `ASC`.

### Performance flags

```php
$this->query->posts('product')
    ->where('p.status = :status')
    ->setParameter('status', 'publish')
    ->noMetaCache()    // update_post_meta_cache = false
    ->noTermCache()    // update_post_term_cache = false
    ->withoutCount()   // no_found_rows = true (total/totalPages become 0)
    ->setMaxResults(10)
    ->get();
```

### Escape hatch

```php
->arg('custom_key', $value)  // set any WP_Query arg directly
```

### Execution methods

```php
$builder = $this->query->posts('product')
    ->where('p.status = :status')
    ->setParameter('status', 'publish')
    ->setMaxResults(10);

$result = $builder->get();       // PostQueryResult (WP_Post[] + pagination)
$post   = $builder->first();     // ?WP_Post (one post)
$ids    = $builder->getIds();    // list<int> (IDs only, fast)
$count  = $builder->count();     // int (count only, creates no objects)
$exists = $builder->exists();    // bool (existence check, fastest)
$args   = $builder->toArray();   // array (the WP_Query args, for debugging)
```

> [!NOTE]
> The example above lists the return value of each method. `first()`, `getIds()`, `count()`, and `exists()` write arguments such as `fields` and `posts_per_page` to the builder, so calling them one after another on the same builder changes the later results. For example, `getIds()` after `first()` returns only one ID. Create a new builder for each execution.

### PostQueryResult

```php
$result = $builder->get();

$result->all();          // list<WP_Post>
$result->first();        // ?WP_Post
$result->isEmpty();      // bool
$result->count();        // int (number on this page)
$result->ids();          // list<int>
$result->total;          // int (total number)
$result->totalPages;     // int
$result->currentPage;    // int
$result->hasNextPage();  // bool
$result->wpQuery();      // WP_Query (escape hatch)
foreach ($result as $post) { ... }  // IteratorAggregate
```

`currentPage` is the value of the `paged` argument. `setFirstResult()` does not change it. To fetch by page number, use `->arg('paged', 2)`.

## User queries (UserQueryBuilder)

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

// Other methods
$builder->search('tanaka');              // search = '*tanaka*'
$builder->hasPublishedPosts('product');  // users with published posts of this post type

// Execution methods
$result = $builder->get();       // UserQueryResult
$user   = $builder->first();     // ?WP_User
$ids    = $builder->getIds();    // list<int>
$count  = $builder->count();     // int
$exists = $builder->exists();    // bool
```

`UserQueryResult` has the same methods and properties as `PostQueryResult`. The elements are `WP_User` objects, and `wpUserQuery()` takes the place of `wpQuery()`.

> [!NOTE]
> UserQueryBuilder accepts only the `u.` (standard user field) and `m.` (meta) prefixes. The `t.` (tax) prefix is not available.

## Term queries (TermQueryBuilder)

```php
$result = $this->query->terms('category')
    ->hideEmpty()
    ->where('m.featured = :feat')
    ->setParameter('feat', true)
    ->orderBy('count', Order::Desc)
    ->setMaxResults(10)
    ->get();

// Other methods
$builder->search('news');        // search = 'news'
$builder->childOf(10);           // child_of = 10

// Execution methods
$result = $builder->get();       // TermQueryResult
$term   = $builder->first();     // ?WP_Term
$ids    = $builder->getIds();    // list<int>
$count  = $builder->count();     // int
$exists = $builder->exists();    // bool
```

`TermQueryResult` has `all()`, `first()`, `isEmpty()`, `count()`, `ids()`, `total`, and `wpTermQuery()`. It has no `totalPages`, `currentPage`, or `hasNextPage()`.

> [!NOTE]
> TermQueryBuilder accepts only the `t.` (standard term field) and `m.` (meta) prefixes. Here the `t.` prefix selects a standard term field (`t.slug`, `t.parent`, and so on). It is not the tax_query of post queries. Choose the taxonomy to search with `QueryFactory::terms('category')`.

## Quick start

### Blog queries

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

### E-commerce queries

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

### User and author queries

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

### Taxonomy and term queries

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

## Named Hook attributes

→ See the [Hook component documentation](../hook/query.md).

## Enum

The enums are in the `WPPack\Component\Query\Enum\` namespace. You can pass `Order` directly to `orderBy()` / `addOrderBy()`. For the others, use the string from `->value`.

| Enum | Values |
|------|-----|
| `Order` | `ASC`, `DESC` |
| `PostStatus` | `publish`, `draft`, `pending`, `private`, `trash`, `auto-draft`, `inherit`, `future`, `any` |
| `MetaCompare` | Comparison operators of meta_query |
| `MetaType` | Types of meta_query (`NUMERIC`, `DATE`, and so on) |
| `TaxField` | `term_id`, `name`, `slug`, `term_taxonomy_id` |
| `TaxOperator` | `IN`, `NOT IN`, `AND`, `EXISTS`, `NOT EXISTS` |

```php
use WPPack\Component\Query\Enum\PostStatus;

->where('p.status = :status')
->setParameter('status', PostStatus::Publish->value)
```

## Errors

| Exception | Cause | Raised by |
|------|---------|------------------|
| `\InvalidArgumentException` | Wrong expression syntax, prefix, or operator. A standard field used with OR | `where()` / `andWhere()` / `orWhere()` / `orderBy()` / `addOrderBy()` |
| `\InvalidArgumentException` | A placeholder has no value. The name or operator of a standard field is not supported | Execution methods / `toArray()` |
| `\ValueError` | The sort direction string is not `ASC` or `DESC` | `orderBy()` / `addOrderBy()` |

## When to use this component

**Best suited for:**
- Complex post queries with several conditions
- Testable query building with DI
- Projects with many custom post types
- Finding posts, users, and terms through one interface

**Consider something else for:**
- Simple queries where a basic `WP_Query` is enough
- Queries on custom tables (→ use the Database component)
- Fetching and saving posts by ID (→ `PostRepository` in the PostType component)

## Dependencies

### Required
- PHP 8.2 or later
- WordPress 7.2 or later (`wordpress/core-implementation: ^7.2`)

### Recommended
- **Hook Component** — Named Hook attributes
