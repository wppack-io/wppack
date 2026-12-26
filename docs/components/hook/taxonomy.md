# Taxonomy named hook attributes

English | [日本語](../../ja/components/hook/taxonomy.md)

Attributes for the hooks of taxonomies and terms. The namespaces are `WPPack\Component\Hook\Attribute\Taxonomy\Action` and `WPPack\Component\Hook\Attribute\Taxonomy\Filter`. For usage, see [Hook](README.md).

## Actions

| Attribute | WordPress hook | Description |
|---|---|---|
| `#[RegisteredTaxonomyAction]` | `registered_taxonomy` | Run after a taxonomy is registered |
| `#[CreateTermAction(string $taxonomy)]` | `create_{taxonomy}` | Run after a term is created |
| `#[EditTermAction(string $taxonomy)]` | `edit_{taxonomy}` | Run after a term is updated |
| `#[DeleteTermAction(string $taxonomy)]` | `delete_{taxonomy}` | Run after a term is deleted |
| `#[PreGetTermsAction]` | `pre_get_terms` | Change the parameters of a term query before it runs |

## Filters

| Attribute | WordPress hook | Description |
|---|---|---|
| `#[TermsClausesFilter]` | `terms_clauses` | Change the SQL clauses of a term query |
| `#[TermLinkFilter]` | `term_link` | Change the permalink of a term |
| `#[GetTermsFilter]` | `get_terms` | Change the list of retrieved terms |

## Notes

`taxonomy` is the name of the taxonomy.

- To register taxonomies, use `#[InitAction]`, one of the [lifecycle attributes](README.md#lifecycle).
- When `delete_{taxonomy}` fires, the term and its term meta are already deleted. For code that reads the term meta, use `pre_delete_term`, which fires before the deletion, with `#[Action('pre_delete_term')]`.

## Example

```php
use WPPack\Component\Database\DatabaseManager;
use WPPack\Component\Hook\Attribute\Taxonomy\Action\CreateTermAction;
use WPPack\Component\Hook\Attribute\Taxonomy\Action\DeleteTermAction;
use WPPack\Component\Hook\Attribute\Taxonomy\Action\EditTermAction;
use WPPack\Component\Hook\Attribute\Taxonomy\Action\PreGetTermsAction;
use WPPack\Component\Hook\Attribute\Taxonomy\Action\RegisteredTaxonomyAction;
use WPPack\Component\Hook\Attribute\Taxonomy\Filter\GetTermsFilter;
use WPPack\Component\Hook\Attribute\Taxonomy\Filter\TermLinkFilter;
use WPPack\Component\Hook\Attribute\Taxonomy\Filter\TermsClausesFilter;

final class TermSubscriber
{
    public function __construct(
        private readonly DatabaseManager $db,
    ) {}

    #[RegisteredTaxonomyAction]
    public function onRegistered(string $taxonomy, array|string $objectType, array $args): void
    {
        if (!empty($args['show_in_rest'])) {
            register_rest_field($taxonomy, 'featured_image', [
                'get_callback' => static fn(array $term): int
                    => (int) get_term_meta($term['id'], 'featured_image', true),
                'schema' => ['type' => 'integer', 'description' => __('Featured image ID', 'my-plugin')],
            ]);
        }
    }

    #[CreateTermAction('product_category')]
    public function onCreated(int $termId, int $ttId): void
    {
        add_term_meta($termId, 'display_type', 'default', true);
    }

    #[EditTermAction('product_category')]
    public function onEdited(int $termId, int $ttId): void
    {
        wp_cache_delete("category_{$termId}", 'my-plugin');
    }

    #[DeleteTermAction('product_category')]
    public function onDeleted(int $termId, int $ttId, \WP_Term $deletedTerm): void
    {
        wp_cache_delete("category_{$termId}", 'my-plugin');
    }

    #[PreGetTermsAction]
    public function sortBrands(\WP_Term_Query $query): void
    {
        if (in_array('brand', (array) $query->query_vars['taxonomy'], true)) {
            $query->query_vars['orderby'] = 'name';
            $query->query_vars['order'] = 'ASC';
        }
    }

    // Sort by the term meta menu_order
    #[TermsClausesFilter]
    public function orderByMenuOrder(array $clauses, array $taxonomies, array $args): array
    {
        if (!empty($args['orderby_menu_order'])) {
            $clauses['join'] .= " LEFT JOIN {$this->db->termmeta} AS tm_order
                ON (t.term_id = tm_order.term_id AND tm_order.meta_key = 'menu_order')";
            $clauses['orderby'] = str_replace(
                'ORDER BY ',
                'ORDER BY CAST(tm_order.meta_value AS SIGNED) ASC, ',
                $clauses['orderby'],
            );
        }

        return $clauses;
    }

    #[TermLinkFilter]
    public function customizeLink(string $termlink, \WP_Term $term, string $taxonomy): string
    {
        return $taxonomy === 'product_category'
            ? home_url("/products/category/{$term->slug}/")
            : $termlink;
    }

    #[GetTermsFilter]
    public function addThumbnailUrl(array $terms, ?array $taxonomies, array $args, \WP_Term_Query $query): array
    {
        foreach ($terms as $term) {
            if ($term instanceof \WP_Term) {
                $term->thumbnail_url = wp_get_attachment_url(get_term_meta($term->term_id, 'thumbnail_id', true)) ?: '';
            }
        }

        return $terms;
    }
}
```
