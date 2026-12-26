# Query Named Hook アトリビュート

[English](../../../components/hook/query.md) | 日本語

投稿のクエリ（`WP_Query`）のフックに対応するアトリビュートです。名前空間は `WPPack\Component\Hook\Attribute\Query\Action` と `WPPack\Component\Hook\Attribute\Query\Filter` です。使い方は [Hook](README.md) を参照してください。

## アクション

| アトリビュート | WordPress フック | 説明 |
|---|---|---|
| `#[ParseQueryAction]` | `parse_query` | クエリ変数の解析後に処理を実行する |
| `#[PreGetPostsAction]` | `pre_get_posts` | クエリの実行前にパラメータを変更する |

## フィルター

| アトリビュート | WordPress フック | 説明 |
|---|---|---|
| `#[PostsWhereFilter]` | `posts_where` | WHERE 句を変更する |
| `#[PostsJoinFilter]` | `posts_join` | JOIN 句を変更する |
| `#[PostsOrderbyFilter]` | `posts_orderby` | ORDER BY 句を変更する |
| `#[PostsFieldsFilter]` | `posts_fields` | SELECT するフィールドを変更する |
| `#[PostsGroupbyFilter]` | `posts_groupby` | GROUP BY 句を変更する |
| `#[PostsDistinctFilter]` | `posts_distinct` | DISTINCT 句を変更する |
| `#[PostsWherePagedFilter]` | `posts_where_paged` | ページングを処理した後の WHERE 句を変更する |
| `#[PostsClausesFilter]` | `posts_clauses` | すべての SQL 句をまとめて変更する |
| `#[PostsRequestFilter]` | `posts_request` | 完成した SQL クエリを変更する |
| `#[PostsResultsFilter]` | `posts_results` | データベースから取得した結果を変更する |
| `#[ThePostsFilter]` | `the_posts` | 取得した投稿の配列を変更する |
| `#[FoundPostsFilter]` | `found_posts` | 見つかった投稿の総数を変更する |
| `#[FoundPostsQueryFilter]` | `found_posts_query` | 総数を取得する SQL クエリを変更する |
| `#[PostsSearchFilter]` | `posts_search` | 検索の SQL を変更する |
| `#[PostsSearchOrderbyFilter]` | `posts_search_orderby` | 検索結果の並び順を変更する |
| `#[PostsSearchColumnsFilter]` | `post_search_columns` | 検索対象のカラムを変更する |

## 例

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
