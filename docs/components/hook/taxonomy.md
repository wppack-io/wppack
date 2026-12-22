# Taxonomy named hook attributes

English | [日本語](../../ja/components/hook/taxonomy.md)

> Recommended location for subscribers that use named hooks: `src/Taxonomy/Subscriber/`

## Taxonomy registration hooks

To register taxonomies, use the `#[InitAction]` attribute of the Hook component.

## #[RegisteredTaxonomyAction]

**WordPress hook:** `registered_taxonomy`
**When to use:** to run an action after a taxonomy is registered.

```php
use WPPack\Component\Hook\Attribute\Taxonomy\Action\RegisteredTaxonomyAction;

class TaxonomySetup
{
    #[RegisteredTaxonomyAction]
    public function onTaxonomyRegistered(string $taxonomy, array|string $object_type, array $args): void
    {
        if (!empty($args['show_in_rest'])) {
            register_rest_field($taxonomy, 'featured_image', [
                'get_callback' => [$this, 'getTermFeaturedImage'],
                'schema' => [
                    'type' => 'integer',
                    'description' => __('Featured image ID', 'wppack'),
                ],
            ]);
        }
    }
}
```

## #[CreateTermAction]

**WordPress hook:** `create_{$taxonomy}`
**When to use:** to run an action when a term is created.

```php
use WPPack\Component\Hook\Attribute\Taxonomy\Action\CreateTermAction;

class TermManager
{
    #[CreateTermAction(taxonomy: 'product_category')]
    public function onCategoryCreated(int $term_id, int $tt_id): void
    {
        add_term_meta($term_id, 'display_type', 'default', true);
        add_term_meta($term_id, 'thumbnail_id', 0, true);

        wp_cache_delete('product_categories', 'wppack');
    }

    #[CreateTermAction(taxonomy: 'brand')]
    public function onBrandCreated(int $term_id, int $tt_id): void
    {
        add_term_meta($term_id, 'brand_logo', '', true);
    }
}
```

## #[EditTermAction]

**WordPress hook:** `edit_{$taxonomy}`
**When to use:** to run an action when a term is updated.

```php
use WPPack\Component\Hook\Attribute\Taxonomy\Action\EditTermAction;

class TermUpdateHandler
{
    #[EditTermAction(taxonomy: 'product_category')]
    public function onCategoryUpdated(int $term_id, int $tt_id): void
    {
        wp_cache_delete("category_{$term_id}", 'wppack');
        wp_cache_delete('product_categories', 'wppack');
    }

    #[EditTermAction(taxonomy: 'product_tag')]
    public function onTagUpdated(int $term_id): void
    {
        wp_cache_delete("tag_{$term_id}", 'wppack');
    }
}
```

## #[DeleteTermAction]

**WordPress hook:** `delete_{$taxonomy}`
**When to use:** to clean up when a term is deleted. The term and its term meta are already deleted when this hook fires. For code that reads the term meta, use `pre_delete_term`, which fires before the deletion, with the generic `#[Action('pre_delete_term')]`.

```php
use WPPack\Component\Hook\Attribute\Taxonomy\Action\DeleteTermAction;

class TermDeletionHandler
{
    #[DeleteTermAction(taxonomy: 'product_category')]
    public function onCategoryDeleted(int $term_id, int $tt_id, \WP_Term $deleted_term): void
    {
        wp_cache_delete("category_{$term_id}", 'wppack');
        wp_cache_delete('product_categories', 'wppack');
    }
}
```

## #[PreGetTermsAction]

**WordPress hook:** `pre_get_terms`
**When to use:** to change a term query before it runs.

```php
use WPPack\Component\Hook\Attribute\Taxonomy\Action\PreGetTermsAction;

class TermQueryModifier
{
    #[PreGetTermsAction]
    public function modifyTermQueries(\WP_Term_Query $query): void
    {
        if (!is_admin() && in_array('product_category', (array) $query->query_vars['taxonomy'])) {
            $query->query_vars['hide_empty'] = true;
        }

        if (in_array('brand', (array) $query->query_vars['taxonomy'])) {
            $query->query_vars['orderby'] = 'name';
            $query->query_vars['order'] = 'ASC';
        }
    }
}
```

## #[TermsClausesFilter]

**WordPress hook:** `terms_clauses`
**When to use:** to change the SQL clauses of a term query.

```php
use WPPack\Component\Database\DatabaseManager;
use WPPack\Component\Hook\Attribute\Taxonomy\Filter\TermsClausesFilter;

class TermQueryOptimizer
{
    public function __construct(
        private readonly DatabaseManager $db,
    ) {}

    #[TermsClausesFilter]
    public function optimizeTermQueries(array $clauses, array $taxonomies, array $args): array
    {
        if (!empty($args['orderby_menu_order'])) {
            $clauses['join'] .= " LEFT JOIN {$this->db->termmeta} AS tm_order
                                  ON (t.term_id = tm_order.term_id
                                  AND tm_order.meta_key = 'menu_order')";
            $clauses['orderby'] = str_replace(
                'ORDER BY ',
                'ORDER BY CAST(tm_order.meta_value AS SIGNED) ASC, ',
                $clauses['orderby']
            );
        }

        return $clauses;
    }
}
```

## #[TermLinkFilter]

**WordPress hook:** `term_link`
**When to use:** to change the permalink of a term.

```php
use WPPack\Component\Hook\Attribute\Taxonomy\Filter\TermLinkFilter;

class TermLinkCustomizer
{
    #[TermLinkFilter]
    public function customizeTermLinks(string $termlink, \WP_Term $term, string $taxonomy): string
    {
        if ($taxonomy === 'product_category' && $term->parent) {
            $ancestors = array_reverse(get_ancestors($term->term_id, $taxonomy, 'taxonomy'));
            $slugs = array_map(fn($id) => get_term($id, $taxonomy)->slug, $ancestors);
            $slugs[] = $term->slug;
            $termlink = home_url('/products/category/' . implode('/', $slugs) . '/');
        }

        return $termlink;
    }
}
```

## #[GetTermsFilter]

**WordPress hook:** `get_terms`
**When to use:** to filter the list of retrieved terms.

```php
use WPPack\Component\Hook\Attribute\Taxonomy\Filter\GetTermsFilter;

class TermFilterHandler
{
    #[GetTermsFilter]
    public function filterTermResults(array $terms, ?array $taxonomies, array $args, \WP_Term_Query $term_query): array
    {
        foreach ($terms as $term) {
            if ($term instanceof \WP_Term) {
                $term->thumbnail_url = wp_get_attachment_url(
                    get_term_meta($term->term_id, 'thumbnail_id', true)
                ) ?: '';
            }
        }

        return $terms;
    }
}
```

## Quick reference

```php
// Registration
#[RegisteredTaxonomyAction(priority?: int = 10)]      // After a taxonomy is registered

// Term management
#[CreateTermAction(taxonomy: string, priority?: int = 10)]   // When a term is created
#[EditTermAction(taxonomy: string, priority?: int = 10)]     // When a term is edited
#[DeleteTermAction(taxonomy: string, priority?: int = 10)]   // When a term is deleted

// Term queries
#[PreGetTermsAction(priority?: int = 10)]             // Before a term query runs
#[TermsClausesFilter(priority?: int = 10)]            // Change the term query SQL
#[GetTermsFilter(priority?: int = 10)]                // Filter the retrieved terms

// Term display
#[TermLinkFilter(priority?: int = 10)]                // Change the term permalink
```
