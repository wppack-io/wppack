# Database named hook attributes

English | [日本語](../../ja/components/hook/database.md)

Attributes for the hooks of the database (queries and schema updates). The namespaces are `WPPack\Component\Hook\Attribute\Database\Action` and `WPPack\Component\Hook\Attribute\Database\Filter`. For usage, see [Hook](README.md).

## Actions

| Attribute | WordPress hook | Description |
|---|---|---|
| `#[WpUpgradeAction]` | `wp_upgrade` | Update the database schema when WordPress is upgraded |

## Filters

| Attribute | WordPress hook | Description |
|---|---|---|
| `#[QueryFilter]` | `query` | Change an SQL query before it is executed |
| `#[DbDeltaQueriesFilter]` | `dbdelta_queries` | Change the queries that `dbDelta()` processes |
| `#[DbDeltaCreateQueriesFilter]` | `dbdelta_create_queries` | Change the table creation queries of `dbDelta()` |
| `#[DbDeltaInsertQueriesFilter]` | `dbdelta_insert_queries` | Change the INSERT and UPDATE queries of `dbDelta()` |

## Example

```php
use WPPack\Component\Hook\Attribute\Database\Action\WpUpgradeAction;
use WPPack\Component\Hook\Attribute\Database\Filter\DbDeltaQueriesFilter;
use WPPack\Component\Hook\Attribute\Database\Filter\QueryFilter;

final class DatabaseSubscriber
{
    #[QueryFilter]
    public function addQueryComment(string $query): string
    {
        return stripos($query, 'SELECT') === 0 ? '/* my-plugin */ ' . $query : $query;
    }

    #[WpUpgradeAction]
    public function upgradeSchema(int $wpDbVersion, int $wpCurrentDbVersion): void
    {
        // Update your own tables with dbDelta()
    }

    #[DbDeltaQueriesFilter]
    public function modifyDbDeltaQueries(array $queries): array
    {
        return $queries;
    }
}
```
