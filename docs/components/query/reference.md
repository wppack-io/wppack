# Query reference

English | [日本語](../../ja/components/query/reference.md)

The grammar, the result of the conversion, the enums and the exceptions. For how to use them, see [Query](README.md).

## Classes

The methods of `QueryFactory` return these classes.

| Method | Builder | Return value of `get()` |
|---|---|---|
| `posts()` | `Builder\PostQueryBuilder` | `Result\PostQueryResult` |
| `users()` | `Builder\UserQueryBuilder` | `Result\UserQueryResult` |
| `terms()` | `Builder\TermQueryBuilder` | `Result\TermQueryResult` |

## Grammar

```text
expression = or_expr
or_expr    = and_expr ( 'OR' and_expr )*
and_expr   = primary ( 'AND' primary )*
primary    = '(' expression ')' | condition
condition  = <prefix>.<key>[:<hint>] <operator> [:<placeholder>]
```

## Conversion to WordPress arguments

Conditions become separate arguments, depending on what they apply to. WordPress joins `meta_query` and `tax_query` with AND.

```php
$query->posts('product')
    ->where('p.status = :status')
    ->andWhere('m.price:numeric <= :price')
    ->orWhere('m.featured = :featured')
    ->orWhere('m.on_sale = :on_sale')
    ->setParameters(['status' => 'publish', 'price' => 100, 'featured' => true, 'on_sale' => true])
    ->toArray();

// [
//     'post_type' => 'product',
//     'post_status' => 'publish',
//     'meta_query' => [
//         'relation' => 'AND',
//         ['key' => 'price', 'value' => 100, 'compare' => '<=', 'type' => 'NUMERIC'],
//         [
//             'relation' => 'OR',
//             ['key' => 'featured', 'value' => true, 'compare' => '='],
//             ['key' => 'on_sale', 'value' => true, 'compare' => '='],
//         ],
//     ],
// ]
```

## Enum

The namespace is `WPPack\Component\Query\Enum`. `Order` can be passed directly to `orderBy()` and `addOrderBy()`. For the others, use the string from `->value`.

| Enum | Values |
|---|---|
| `Order` | `ASC`, `DESC` |
| `PostStatus` | `publish`, `draft`, `pending`, `private`, `trash`, `auto-draft`, `inherit`, `future`, `any` |
| `MetaCompare` | [Operators for metadata](conditions.md#metadata) |
| `MetaType` | `NUMERIC`, `BINARY`, `CHAR`, `DATE`, `DATETIME`, `DECIMAL`, `SIGNED`, `TIME`, `UNSIGNED` |
| `TaxField` | `term_id`, `name`, `slug`, `term_taxonomy_id` |
| `TaxOperator` | `IN`, `NOT IN`, `AND`, `EXISTS`, `NOT EXISTS` |

```php
use WPPack\Component\Query\Enum\PostStatus;

$query->posts('product')
    ->where('p.status = :status')
    ->setParameter('status', PostStatus::Publish->value)
    ->get();
```

## Exceptions

| Exception | Cause | Thrown by |
|---|---|---|
| `\InvalidArgumentException` | Wrong syntax, prefix or operator in an expression, or a standard field joined with OR | `where()`, `andWhere()`, `orWhere()`, `orderBy()`, `addOrderBy()` |
| `\InvalidArgumentException` | A placeholder has no value, or the name or operator of a standard field is not supported | The methods that run the query, `toArray()` |
| `\ValueError` | The sort direction is not `ASC` or `DESC` | `orderBy()`, `addOrderBy()` |
