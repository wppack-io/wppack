# Query

English | [日本語](../../ja/components/query/README.md)

Finds posts, users and terms. It builds the arguments of `WP_Query`, `WP_User_Query` and `WP_Term_Query` from methods and expressions. Conditions on standard fields, metadata and taxonomies are written in the same way.

To query custom tables, use [Database](../database/README.md).

## Where to start

| Goal | Page |
|---|---|
| Learn the basics | [Run your first query](#run-your-first-query) on this page |
| Look up how to write expressions, combine AND and OR | [Conditions](conditions.md) |
| Set the order, the number of results, dates and so on; get the results | [Building and running queries](queries.md) |
| See examples for a blog, products, authors and categories | [Examples](examples.md) |
| Look up the grammar, enums and exceptions | [Reference](reference.md) |
| Use hooks such as `pre_get_posts` | [Query named hook attributes](../hook/query.md) |
| Get and save posts by ID | `PostRepository` of [PostType](../post-type/README.md) |

## Installation

```bash
composer require wppack/query
```

## Run your first query

This example gets 10 published products that cost 100 or less and are in the `electronics` category, cheapest first.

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
    echo $post->post_title; // $post is a WP_Post
}
```

The letter at the start of an expression says what the condition applies to.

| Expression | Applies to |
|---|---|
| `p.status` | A standard field of the post |
| `m.price` | Metadata (`meta_query`) |
| `t.product_category` | A taxonomy (`tax_query`) |

Names such as `:price` are placeholders. `setParameter()` sets their values.

## Inject QueryFactory

With a DI container, receive `QueryFactory` in the constructor.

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

## Choose what to search

| Method | Finds | Class used |
|---|---|---|
| `posts('product')` | Posts. The argument is the post type | `WP_Query` |
| `users()` | Users | `WP_User_Query` |
| `terms('category')` | Terms. The argument is the taxonomy | `WP_Term_Query` |

`posts()` and `terms()` also take an array such as `['post', 'page']`. The argument can be omitted.

## Requirements

PHP 8.2 or later, WordPress 7.2 or later
