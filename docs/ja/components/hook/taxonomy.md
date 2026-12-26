# Taxonomy Named Hook アトリビュート

[English](../../../components/hook/taxonomy.md) | 日本語

タクソノミーとタームのフックに対応するアトリビュートです。名前空間は `WPPack\Component\Hook\Attribute\Taxonomy\Action` と `WPPack\Component\Hook\Attribute\Taxonomy\Filter` です。使い方は [Hook](README.md) を参照してください。

## アクション

| アトリビュート | WordPress フック | 説明 |
|---|---|---|
| `#[RegisteredTaxonomyAction]` | `registered_taxonomy` | タクソノミーの登録後に処理を実行する |
| `#[CreateTermAction(string $taxonomy)]` | `create_{taxonomy}` | タームの作成後に処理を実行する |
| `#[EditTermAction(string $taxonomy)]` | `edit_{taxonomy}` | タームの更新後に処理を実行する |
| `#[DeleteTermAction(string $taxonomy)]` | `delete_{taxonomy}` | タームの削除後に処理を実行する |
| `#[PreGetTermsAction]` | `pre_get_terms` | タームのクエリの実行前にパラメータを変更する |

## フィルター

| アトリビュート | WordPress フック | 説明 |
|---|---|---|
| `#[TermsClausesFilter]` | `terms_clauses` | タームのクエリの SQL 句を変更する |
| `#[TermLinkFilter]` | `term_link` | タームのパーマリンクを変更する |
| `#[GetTermsFilter]` | `get_terms` | 取得したタームの一覧を変更する |

## 使用上の補足

`taxonomy` にはタクソノミー名を指定します。

- タクソノミーを登録するには、[ライフサイクルのアトリビュート](README.md#ライフサイクル)の `#[InitAction]` を使用します。
- `delete_{taxonomy}` の発火時点で、タームとタームメタは削除済みです。タームメタを参照する処理には、削除前に発火する `pre_delete_term` を `#[Action('pre_delete_term')]` で使用します。

## 例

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

    // タームメタ menu_order の順に並べる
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
