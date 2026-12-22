# Taxonomy component

English | [日本語](../../ja/components/taxonomy/README.md)

**Package:** `wppack/taxonomy`
**Namespace:** `WPPack\Component\Taxonomy\`
**Category:** Content

A component that provides a repository for WordPress terms, their metadata, and their relationships with objects. It converts the `WP_Error` that WordPress functions return to an exception.

> [!NOTE]
> The component has no feature to register taxonomies. Use `register_taxonomy()` of WordPress to register them.

## Installation

```bash
composer require wppack/taxonomy
```

To use the hook attributes, you also need `wppack/hook`.

## Basic concepts

### Before (traditional WordPress)

```php
// Traditional WordPress - procedural taxonomy registration
add_action('init', function() {
    register_taxonomy('product_category', 'product', [
        'labels' => [
            'name' => 'Product Categories',
            'singular_name' => 'Product Category',
        ],
        'hierarchical' => true,
        'public' => true,
        'show_in_rest' => true,
    ]);
});

add_action('create_product_category', function($term_id) {
    add_term_meta($term_id, 'brand_logo', '', true);
});

add_action('pre_get_terms', function($query) {
    if (in_array('product_category', (array) $query->query_vars['taxonomy'], true)) {
        $query->query_vars['orderby'] = 'name';
    }
});
```

### After (WPPack)

```php
use WPPack\Component\Hook\Attribute\Action\InitAction;
use WPPack\Component\Hook\Attribute\AsHookSubscriber;
use WPPack\Component\Hook\Attribute\Taxonomy\Action\CreateTermAction;
use WPPack\Component\Hook\Attribute\Taxonomy\Action\PreGetTermsAction;
use WPPack\Component\Taxonomy\TermRepositoryInterface;

#[AsHookSubscriber]
class ProductTaxonomy
{
    public function __construct(
        private readonly TermRepositoryInterface $terms,
    ) {}

    #[InitAction]
    public function register(): void
    {
        register_taxonomy('product_category', ['product'], [
            'labels' => [
                'name' => __('Product Categories', 'my-plugin'),
                'singular_name' => __('Product Category', 'my-plugin'),
            ],
            'hierarchical' => true,
            'public' => true,
            'show_in_rest' => true,
        ]);
    }

    #[CreateTermAction(taxonomy: 'product_category')]
    public function setupCategory(int $termId): void
    {
        $this->terms->addMeta($termId, 'brand_logo', '', unique: true);
    }

    #[PreGetTermsAction]
    public function orderCategories(\WP_Term_Query $query): void
    {
        if (in_array('product_category', (array) $query->query_vars['taxonomy'], true)) {
            $query->query_vars['orderby'] = 'name';
        }
    }
}
```

## Hook attributes

→ See [Hook component — Taxonomy](../hook/taxonomy.md) for details.

## Repository

`TermRepositoryInterface` / `TermRepository` provide CRUD operations for WordPress terms, metadata operations, and operations on the relationships between objects and terms.

```php
use WPPack\Component\Taxonomy\TermRepository;
use WPPack\Component\Taxonomy\TermRepositoryInterface;

$repository = new TermRepository();

// Get terms
$terms = $repository->findAll(['taxonomy' => 'category']);  // list<WP_Term>
$term = $repository->find($termId, 'category');   // WP_Term|null
$term = $repository->findBySlug('my-term', 'category');
$term = $repository->findByName('My Term', 'category');
$termId = $repository->exists('My Term', 'category');  // int|null

// Create, update, and delete terms
$result = $repository->insert('New Category', 'category', ['slug' => 'new-cat']);  // ['term_id' => ..., 'term_taxonomy_id' => ...]
$repository->update($termId, 'category', ['name' => 'Updated Name']);
$repository->delete($termId, 'category');  // bool

// Metadata
$repository->addMeta($termId, 'custom_key', 'value');
$value = $repository->getMeta($termId, 'custom_key', single: true);
$repository->updateMeta($termId, 'custom_key', 'new_value');
$repository->deleteMeta($termId, 'custom_key');

// Relationships between objects and terms
$repository->setObjectTerms($postId, [$termId1, $termId2], 'category');
$repository->addObjectTerms($postId, [$termId3], 'category');
$repository->removeObjectTerms($postId, [$termId1], 'category');
$terms = $repository->getObjectTerms($postId, 'category');  // list<WP_Term>
```

- Pass a taxonomy name to `exists()`. Without it, the method returns `null` even when the term exists.
- `findAll()` and `getObjectTerms()` return only `WP_Term` objects. Options such as `'fields' => 'ids'` give an empty array.
- `setObjectTerms()` and `addObjectTerms()` return a list of term taxonomy IDs.

### Exceptions

`findAll()`, `insert()`, `update()`, `addMeta()`, `updateMeta()`, and the operations on object-term relationships throw `TermException` when WordPress returns a `WP_Error`. `find()`, `findBySlug()`, and `findByName()` return `null`, and `delete()` returns `false`.

`TermException` extends `RuntimeException` and implements `WPPack\Component\Taxonomy\Exception\ExceptionInterface`. `getWpErrorCodes()` and `getWpErrorMessages()` return the codes and messages of the original `WP_Error`.

## Dependencies

### Required
- None (works with the WordPress term API only)

### Recommended
- **Hook component** - for the Named Hook attributes
