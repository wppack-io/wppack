# Query named hook attributes

English | [日本語](../../ja/components/hook/query.md)

> Recommended location for subscribers that use named hooks: `src/Query/Subscriber/`

The Hook component provides named hook attributes for the WordPress query features. All named hook attributes accept an optional `priority` parameter (default: `10`).

## Query modification hooks

### #[PreGetPostsAction(priority?: int = 10)]

**WordPress hook:** `pre_get_posts`
Changes the query parameters before the query runs.

```php
use WPPack\Component\Hook\Attribute\Query\Action\PreGetPostsAction;

class QueryManager
{
    #[PreGetPostsAction(priority: 10)]
    public function modifyMainQuery(\WP_Query $query): void
    {
        if (!$query->is_main_query()) {
            return;
        }

        if ($query->is_home()) {
            $query->set('post_type', ['post', 'product', 'event']);
        }
    }
}
```

### #[PostsWhereFilter(priority?: int = 10)]

**WordPress hook:** `posts_where`
Changes the WHERE clause of the query.

```php
use WPPack\Component\Hook\Attribute\Query\Filter\PostsWhereFilter;

class QueryWhereModifier
{
    #[PostsWhereFilter(priority: 10)]
    public function customizeWhereClause(string $where, \WP_Query $query): string
    {
        // Add a custom WHERE clause
        return $where;
    }
}
```

## Quick reference

All attributes accept the `priority?: int = 10` parameter.

```php
// Query setup
#[ParseQueryAction(priority?: int = 10)]              // After the query is parsed
#[PreGetPostsAction(priority?: int = 10)]             // Before the query runs

// Query modification
#[PostsWhereFilter(priority?: int = 10)]              // WHERE clause
#[PostsJoinFilter(priority?: int = 10)]               // JOIN clause
#[PostsOrderbyFilter(priority?: int = 10)]            // ORDER BY clause
#[PostsFieldsFilter(priority?: int = 10)]             // SELECT fields
#[PostsGroupbyFilter(priority?: int = 10)]            // GROUP BY clause
#[PostsDistinctFilter(priority?: int = 10)]           // DISTINCT clause

// Query results
#[ThePostsFilter(priority?: int = 10)]                // Change the post objects
#[PostsResultsFilter(priority?: int = 10)]            // Raw database results
#[FoundPostsFilter(priority?: int = 10)]              // Total number of posts found
#[FoundPostsQueryFilter(priority?: int = 10)]         // Count SQL query

// Query SQL
#[PostsRequestFilter(priority?: int = 10)]            // Final SQL query
#[PostsClausesFilter(priority?: int = 10)]            // All SQL clauses
#[PostsWherePagedFilter(priority?: int = 10)]         // WHERE with paging

// Search and filtering
#[PostsSearchFilter(priority?: int = 10)]             // Search SQL
#[PostsSearchOrderbyFilter(priority?: int = 10)]      // Search order
#[PostsSearchColumnsFilter(priority?: int = 10)]      // Search columns (not fired by core)

// Performance and cache
#[UpdatePostMetaCacheFilter(priority?: int = 10)]     // Meta cache update (not fired by core)
#[UpdatePostTermCacheFilter(priority?: int = 10)]     // Term cache update (not fired by core)
#[PostsCacheResultsFilter(priority?: int = 10)]       // Cached results (not fired by core)
```

> [!NOTE]
> WordPress core does not fire `posts_search_columns`, `update_post_meta_cache`, `update_post_term_cache`, or `posts_cache_results`. Methods with the corresponding attributes run only if other code fires these hooks. The core hook that changes the search columns is `post_search_columns`. Register it with the generic `#[Filter('post_search_columns')]`.
