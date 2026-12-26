# Taxonomy

English | [日本語](../../ja/components/taxonomy/README.md)

Provides a repository for WordPress terms, their metadata and their relationships with objects such as posts. It converts the `WP_Error` that WordPress functions return to an exception.

> [!NOTE]
> The component cannot register taxonomies. Use `register_taxonomy()` of WordPress.

## Where to start

| Goal | Page |
|---|---|
| Create a term and assign it to a post | [Creating your first term](#creating-your-first-term) on this page |
| Search, update and delete terms | [Working with terms](#working-with-terms) on this page |
| Work with the metadata of terms | [Working with metadata](#working-with-metadata) on this page |
| Add terms to a post or remove them | [Working with object relationships](#working-with-object-relationships) on this page |
| Handle failures | [Handling exceptions](#handling-exceptions) on this page |
| Use the hooks for term creation and queries | [Taxonomy named hook attributes](../hook/taxonomy.md) |

## Installation

```bash
composer require wppack/taxonomy
```

## Creating your first term

This example creates a category, saves metadata and assigns the category to a post.

```php
use WPPack\Component\Taxonomy\TermRepository;

$repository = new TermRepository();

$result = $repository->insert('New Category', 'category', ['slug' => 'new-cat']);
$termId = $result['term_id'];

$repository->addMeta($termId, 'brand_logo', '', unique: true);
$repository->setObjectTerms($postId, [$termId], 'category');
```

With a DI container, use `TermRepositoryInterface` in type declarations.

## Working with terms

```php
// Get
$terms = $repository->findAll(['taxonomy' => 'category']);  // list<WP_Term>
$term = $repository->find($termId, 'category');             // WP_Term|null
$term = $repository->findBySlug('my-term', 'category');
$term = $repository->findByName('My Term', 'category');
$termId = $repository->exists('My Term', 'category');       // int|null

// Create, update, delete
$result = $repository->insert('New Category', 'category');  // ['term_id' => ..., 'term_taxonomy_id' => ...]
$repository->update($termId, 'category', ['name' => 'Updated Name']);
$repository->delete($termId, 'category');                   // bool
```

- Without a taxonomy name, `exists()` searches for the term in all taxonomies.
- `findAll()` returns only `WP_Term` objects. Arguments such as `'fields' => 'ids'` give an empty array.

## Working with metadata

```php
$repository->addMeta($termId, 'custom_key', 'value');
$value = $repository->getMeta($termId, 'custom_key', single: true);
$repository->updateMeta($termId, 'custom_key', 'new_value');
$repository->deleteMeta($termId, 'custom_key');
```

## Working with object relationships

```php
$repository->setObjectTerms($postId, [$termId1, $termId2], 'category');
$repository->addObjectTerms($postId, [$termId3], 'category');
$repository->removeObjectTerms($postId, [$termId1], 'category');
$terms = $repository->getObjectTerms($postId, 'category');  // list<WP_Term>
```

- `setObjectTerms()` and `addObjectTerms()` return a list of term taxonomy IDs.
- `getObjectTerms()` returns only `WP_Term` objects. Arguments such as `'fields' => 'ids'` give an empty array.

## Handling exceptions

What happens when WordPress returns a `WP_Error` depends on the method.

| Method | Behavior |
|---|---|
| `findAll()`, `insert()`, `update()`, `addMeta()`, `updateMeta()`, `setObjectTerms()`, `addObjectTerms()`, `removeObjectTerms()`, `getObjectTerms()` | Throws a `TermException` |
| `find()`, `findBySlug()`, `findByName()` | Returns `null` |
| `delete()` | Returns `false` |

`TermException` extends `RuntimeException` and implements `WPPack\Component\Taxonomy\Exception\ExceptionInterface`. `getWpErrorCodes()` and `getWpErrorMessages()` return the codes and messages of the original `WP_Error`.
