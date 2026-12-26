# Conditions

English | [日本語](../../ja/components/query/conditions.md)

How to write the expressions passed to `where()`, `andWhere()` and `orWhere()`. In the examples, `$query` is a `QueryFactory`.

## Expressions

```text
<prefix>.<key>[:<hint>] <operator> [:<placeholder>]
```

| Part | Description | Example |
|---|---|---|
| `prefix` | What the condition applies to | `p`, `m`, `t` |
| `key` | Field name, meta key or taxonomy name | `status`, `price`, `category` |
| `hint` | For metadata, the type of the value. For a taxonomy, how the terms are given | `m.price:numeric`, `t.category:slug` |
| `operator` | Operator | `=`, `<=`, `IN` |
| `placeholder` | Name of a value set by `setParameter()` | `:price` |

### Prefixes

The available prefixes depend on the kind of query.

| Applies to | Posts | Users | Terms |
|---|---|---|---|
| Standard fields | `p`, `post` | `u`, `user` | `t`, `term` |
| Metadata | `m`, `meta` | `m`, `meta` | `m`, `meta` |
| Taxonomies | `t`, `tax`, `taxonomy` | — | — |

`t` means a taxonomy in a post query, and a standard field in a term query.

## Set the values

Set the values of the placeholders one at a time with `setParameter()`, or together with `setParameters()`.

```php
$query->posts('product')
    ->where('m.price:numeric BETWEEN :range')
    ->andWhere('p.status = :status')
    ->setParameters([
        'range' => [100, 500],
        'status' => 'publish',
    ])
    ->get();
```

`EXISTS` and `NOT EXISTS` take no placeholder.

```php
$query->posts('product')
    ->where('m.thumbnail EXISTS')
    ->andWhere('m.deleted_at NOT EXISTS')
    ->get();
```

## Standard fields

Conditions on standard fields are converted to the query arguments of WordPress. With a field or operator that is not in the tables, an `\InvalidArgumentException` is thrown when the query runs.

### Posts

| Field | Operators | WordPress argument |
|---|---|---|
| `p.type` | `=`, `IN` | `post_type` |
| `p.status` | `=`, `IN` | `post_status` |
| `p.author` | `=`, `IN`, `NOT IN` | `author`, `author__in`, `author__not_in` |
| `p.id` | `=`, `IN`, `NOT IN` | `p`, `post__in`, `post__not_in` |
| `p.parent` | `=`, `IN` | `post_parent`, `post_parent__in` |

```php
$query->posts('product')
    ->where('p.status IN :statuses')
    ->andWhere('p.author IN :authors')
    ->andWhere('p.id NOT IN :excluded')
    ->setParameter('statuses', ['publish', 'draft'])
    ->setParameter('authors', [5, 10])
    ->setParameter('excluded', [99])
    ->get();
```

### Users

| Field | Operators | WordPress argument |
|---|---|---|
| `u.role` | `=`, `IN`, `NOT IN` | `role`, `role__in`, `role__not_in` |
| `u.id` | `=`, `IN`, `NOT IN` | `include` (`=`, `IN`), `exclude` |

### Terms

| Field | Operators | WordPress argument |
|---|---|---|
| `t.taxonomy` | `=`, `IN` | `taxonomy` |
| `t.id` | `=`, `IN`, `NOT IN` | `include` (`=`, `IN`), `exclude` |
| `t.slug` | `=`, `IN` | `slug` |
| `t.parent` | `=` | `parent` |

## Metadata

Write the meta key after `m.`. The hint is the type used to compare the values, such as `numeric` or `date`. Without it, WordPress compares them as `CHAR`, its default.

```php
$query->posts('product')
    ->where('m.featured = :featured')
    ->andWhere('m.price:numeric <= :price')
    ->setParameter('featured', true)
    ->setParameter('price', 100)
    ->get();
```

The operators are `=`, `!=`, `>`, `>=`, `<`, `<=`, `LIKE`, `NOT LIKE`, `IN`, `NOT IN`, `BETWEEN`, `NOT BETWEEN`, `EXISTS`, `NOT EXISTS`, `REGEXP` and `NOT REGEXP`.

## Taxonomies

In a post query, write the taxonomy name after `t.`. The hint says how the terms are given: `term_id`, `slug`, `name` or `term_taxonomy_id`. The default is `term_id`.

```php
$query->posts('product')
    ->where('t.category IN :categories')
    ->andWhere('t.post_tag:slug IN :tags')
    ->setParameter('categories', [1, 2])
    ->setParameter('tags', ['sale'])
    ->get();
```

The operators are `IN`, `NOT IN`, `AND`, `EXISTS` and `NOT EXISTS`. Use `IN` instead of `=` even for a single term. Other operators cause no error and are passed to WordPress as they are, but WordPress does not understand them.

## Combine conditions

### AND

All conditions added with `where()` and `andWhere()` are joined with AND. Calling `where()` again does not replace the earlier conditions.

### OR

The conditions added with `orWhere()` are joined with OR among themselves. They are joined with AND to the conditions added with `where()` and `andWhere()`.

```php
// status = 'active' AND (featured = 1 OR on_sale = 1)
$query->posts('product')
    ->where('m.status = :status')
    ->orWhere('m.featured = :featured')
    ->orWhere('m.on_sale = :on_sale')
    ->setParameters(['status' => 'active', 'featured' => true, 'on_sale' => true])
    ->get();
```

### Several conditions in one expression

An expression can use `AND`, `OR` and parentheses. `AND` takes precedence over `OR`.

```php
$query->posts('product')
    ->where('m.status = :status AND (m.featured = :featured OR m.on_sale = :on_sale)')
    ->setParameters(['status' => 'active', 'featured' => true, 'on_sale' => true])
    ->get();
```

### Groups with a closure

`andWhere()` and `orWhere()` also accept a closure. To create an OR group, add every condition in the closure with `orWhere()`.

```php
use WPPack\Component\Query\Condition\ConditionGroup;

// category = 1 AND (post_tag = 'sale' OR post_tag = 'clearance')
$query->posts('product')
    ->where('t.category IN :categories')
    ->andWhere(function (ConditionGroup $group): void {
        $group->orWhere('t.post_tag:slug IN :sale')
              ->orWhere('t.post_tag:slug IN :clearance');
    })
    ->setParameter('categories', [1])
    ->setParameter('sale', ['sale'])
    ->setParameter('clearance', ['clearance'])
    ->get();
```

### Conditions that OR cannot join

The query arguments of WordPress cannot express the following, so OR cannot join them.

| Conditions | Result |
|---|---|
| Standard fields (`p.`, `u.`, and `t.` of term queries) | An `\InvalidArgumentException` is thrown |
| Metadata and a taxonomy in one expression (`m.a = :a OR t.b IN :b`) | An `\InvalidArgumentException` is thrown |
| Metadata and a taxonomy added with separate `orWhere()` calls | The metadata conditions and the taxonomy conditions are joined with AND |
