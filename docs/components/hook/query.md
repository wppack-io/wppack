# Query named hook attributes

English | [日本語](../../ja/components/hook/query.md)

Attributes for the hooks of post queries (`WP_Query`). The namespaces are `WPPack\Component\Hook\Attribute\Query\Action` and `WPPack\Component\Hook\Attribute\Query\Filter`. For usage, see [Hook](README.md).

## Actions

| Attribute | WordPress hook | Description |
|---|---|---|
| `#[ParseQueryAction]` | `parse_query` | Run after the query variables are parsed |
| `#[PreGetPostsAction]` | `pre_get_posts` | Change the query parameters before the query runs |

## Filters

| Attribute | WordPress hook | Description |
|---|---|---|
| `#[PostsWhereFilter]` | `posts_where` | Change the WHERE clause |
| `#[PostsJoinFilter]` | `posts_join` | Change the JOIN clause |
| `#[PostsOrderbyFilter]` | `posts_orderby` | Change the ORDER BY clause |
| `#[PostsFieldsFilter]` | `posts_fields` | Change the selected fields |
| `#[PostsGroupbyFilter]` | `posts_groupby` | Change the GROUP BY clause |
| `#[PostsDistinctFilter]` | `posts_distinct` | Change the DISTINCT clause |
| `#[PostsWherePagedFilter]` | `posts_where_paged` | Change the WHERE clause after paging is handled |
| `#[PostsClausesFilter]` | `posts_clauses` | Change all SQL clauses at once |
| `#[PostsRequestFilter]` | `posts_request` | Change the complete SQL query |
| `#[PostsResultsFilter]` | `posts_results` | Change the raw results from the database |
| `#[ThePostsFilter]` | `the_posts` | Change the array of retrieved posts |
| `#[FoundPostsFilter]` | `found_posts` | Change the total number of posts found |
| `#[FoundPostsQueryFilter]` | `found_posts_query` | Change the SQL query that counts the posts |
| `#[PostsSearchFilter]` | `posts_search` | Change the search SQL |
| `#[PostsSearchOrderbyFilter]` | `posts_search_orderby` | Change the order of the search results |
| `#[PostsSearchColumnsFilter]` | `post_search_columns` | Change the columns to search |

## Example

```php
use WPPack\Component\Hook\Attribute\Query\Action\PreGetPostsAction;
use WPPack\Component\Hook\Attribute\Query\Filter\PostsWhereFilter;

final class QuerySubscriber
{
    #[PreGetPostsAction]
    public function addPostTypesToHome(\WP_Query $query): void
    {
        if ($query->is_main_query() && $query->is_home()) {
            $query->set('post_type', ['post', 'product', 'event']);
        }
    }

    #[PostsWhereFilter]
    public function limitToFeatured(string $where, \WP_Query $query): string
    {
        global $wpdb;

        if ($query->get('featured_only')) {
            $where .= $wpdb->prepare(
                " AND {$wpdb->posts}.ID IN (
                    SELECT post_id FROM {$wpdb->postmeta}
                    WHERE meta_key = 'featured' AND meta_value = %s
                )",
                '1',
            );
        }

        return $where;
    }
}
```
