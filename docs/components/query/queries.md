# Building and running queries

English | [日本語](../../ja/components/query/queries.md)

How to set everything other than the conditions, run a query and use the result. In the examples, `$query` is a `QueryFactory`. For conditions, see [Conditions](conditions.md).

## Set the number and offset

```php
// Get results 21 to 30
$query->posts('product')
    ->setMaxResults(10)
    ->setFirstResult(20)
    ->get();
```

| Method | Description | Argument for posts | Argument for users and terms |
|---|---|---|---|
| `setMaxResults(int $limit)` | Maximum number of results | `posts_per_page` | `number` |
| `setFirstResult(int $offset)` | Number of results to skip | `offset` | `offset` |

To fetch by page number, use `arg('paged', 2)`.

## Sort

```php
use WPPack\Component\Query\Enum\Order;

$query->posts('product')
    ->orderBy('m.price:numeric', Order::Asc)
    ->addOrderBy('date', Order::Desc)
    ->get();
```

- `orderBy()` replaces the sort conditions, and `addOrderBy()` adds one.
- To sort by a metadata value, use `m.` and a hint as in expressions.
- The direction is an `Order` or an uppercase string (`'ASC'`, `'DESC'`). Any other string throws a `\ValueError`.
- Without a direction, posts are sorted in descending order, users and terms in ascending order.

In a post query, you can also pass an array for `orderby` of `WP_Query`.

```php
$query->posts('product')
    ->orderBy(['date' => 'DESC', 'title' => 'ASC'])
    ->get();
```

## Methods for each kind of query

### Posts

| Method | Description |
|---|---|
| `search('keyword')` | Search by keyword (`s`) |
| `after('2024-01-01')` | After the date (`date_query`) |
| `before('2024-12-31')` | Before the date (`date_query`) |
| `date(['year' => 2024])` | Add a condition of `date_query` as an array |
| `noMetaCache()` | Do not load the metadata in advance (`update_post_meta_cache`) |
| `noTermCache()` | Do not load the terms in advance (`update_post_term_cache`) |
| `withoutCount()` | Do not count all results (`no_found_rows`). `total` and `totalPages` of the result are `0` |

### Users

| Method | Description |
|---|---|
| `search('tanaka')` | Search for a partial match (`*tanaka*` as `search`) |
| `hasPublishedPosts()` | Only users with published posts. Takes a post type, as in `hasPublishedPosts('product')` |

### Terms

| Method | Description |
|---|---|
| `search('news')` | Search the terms (`search`) |
| `hideEmpty()` | Leave out terms without posts (`hide_empty`) |
| `childOf(10)` | Only descendants of the term (`child_of`) |

### Other arguments

For an argument without a method, `arg()` passes it directly to the WordPress query.

```php
$query->posts('product')
    ->arg('ignore_sticky_posts', true)
    ->get();
```

## Run a query

| Method | Returns |
|---|---|
| `get()` | [Result object](#use-the-result) |
| `first()` | The first result (`WP_Post`, `WP_User` or `WP_Term`), or `null` |
| `getIds()` | List of IDs |
| `count()` | Number of results. No post objects are created |
| `exists()` | Whether there is at least one result |
| `toArray()` | The arguments for the WordPress query as an array, without running it (for debugging) |

> [!NOTE]
> Create a new query for each execution. `first()`, `getIds()`, `count()` and `exists()` change arguments such as the number of results. When the same object is run again, `getIds()` after `first()`, for example, returns only one ID.

## Use the result

You can loop over the object returned by `get()` with `foreach`.

```php
$result = $query->posts('product')->setMaxResults(10)->get();

foreach ($result as $post) {
    echo $post->post_title;
}

echo $result->total;
```

| Method or property | Description | Posts, users | Terms |
|---|---|---|---|
| `all()` | List of the results | Yes | Yes |
| `first()` | The first result, or `null` | Yes | Yes |
| `ids()` | List of IDs | Yes | Yes |
| `isEmpty()` | Whether the result is empty | Yes | Yes |
| `count()` | Number of results fetched | Yes | Yes |
| `total` | Number of all matching results | Yes | Yes |
| `totalPages` | Number of pages | Yes | — |
| `currentPage` | Current page number (the `paged` argument). Not changed by `setFirstResult()` | Yes | — |
| `hasNextPage()` | Whether there is a next page | Yes | — |

The underlying WordPress query is available from `wpQuery()` (posts), `wpUserQuery()` (users) and `wpTermQuery()` (terms).
