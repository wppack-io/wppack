# Database named hook attributes

English | [日本語](../../ja/components/hook/database.md)

## Named hook attributes

> Recommended location for subscribers that use named hooks: `src/Database/Subscriber/`

### Query hooks

#### `#[QueryFilter]`

**WordPress Hook:** `query`

Changes an SQL query before it is executed.

```php
use WPPack\Component\Hook\Attribute\Database\Filter\QueryFilter;

class DatabaseQueryManager
{
    #[QueryFilter(priority: 10)]
    public function addQueryComment(string $query): string
    {
        if (stripos($query, 'SELECT') === 0) {
            return "/* wppack */ " . $query;
        }

        return $query;
    }
}
```

#### `#[DbprepareFilter]`

**WordPress Hook:** `dbprepare`

Registers a callback on the `dbprepare` filter. WordPress core does not fire this hook. To filter all queries, use `#[QueryFilter]`.

```php
use WPPack\Component\Hook\Attribute\Database\Filter\DbprepareFilter;

class DatabasePrepareManager
{
    #[DbprepareFilter(priority: 10)]
    public function filterPreparedQueries(string $query): string
    {
        return $query;
    }
}
```

### Schema hooks

#### `#[WpUpgradeAction]`

**WordPress Hook:** `wp_upgrade`

Updates the database schema when WordPress is upgraded.

```php
use WPPack\Component\Hook\Attribute\Database\Action\WpUpgradeAction;

class DatabaseSchemaManager
{
    #[WpUpgradeAction(priority: 10)]
    public function upgradeDatabaseSchema(int $wpDbVersion, int $wpCurrentDbVersion): void
    {
        $this->runDbDeltaUpdates();
    }
}
```

#### `#[DbDeltaQueriesFilter]`

**WordPress Hook:** `dbdelta_queries`

Changes the queries before `dbDelta()` runs.

```php
use WPPack\Component\Hook\Attribute\Database\Filter\DbDeltaQueriesFilter;

class DatabaseTableManager
{
    #[DbDeltaQueriesFilter(priority: 10)]
    public function modifyDbDeltaQueries(array $queries): array
    {
        return $queries;
    }
}
```

## Quick reference

| Attribute | WordPress Hook | Description |
|-----------|---------------|------|
| `#[QueryFilter(priority: 10)]` | `query` | Filter SQL queries |
| `#[DbprepareFilter(priority: 10)]` | `dbprepare` | Filter prepared queries (not fired by WordPress core) |
| `#[WpUpgradeAction(priority: 10)]` | `wp_upgrade` | Database upgrade |
| `#[DbDeltaQueriesFilter(priority: 10)]` | `dbdelta_queries` | dbDelta queries |
| `#[DbDeltaCreateQueriesFilter(priority: 10)]` | `dbdelta_create_queries` | CREATE TABLE queries |
| `#[DbDeltaInsertQueriesFilter(priority: 10)]` | `dbdelta_insert_queries` | INSERT queries |
