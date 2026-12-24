# Creating tables

English | [日本語](../../ja/components/database/schema.md)

Custom tables are defined in classes and created or updated with `dbDelta()` of WordPress.

## Defining a table

```php
use WPPack\Component\Database\Attribute\Table;
use WPPack\Component\Database\DatabaseManager;
use WPPack\Component\Database\TableInterface;

#[Table('analytics')]
final class AnalyticsTable implements TableInterface
{
    public function schema(DatabaseManager $db): string
    {
        return "CREATE TABLE {$db->prefix()}analytics (
            id bigint(20) NOT NULL AUTO_INCREMENT,
            url varchar(255) NOT NULL,
            view_count bigint(20) DEFAULT 0,
            status varchar(20) DEFAULT 'active',
            created_at datetime DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY  (id),
            KEY status (status)
        ) {$db->charsetCollate()};";
    }
}
```

Write the SQL in MySQL syntax. It is translated automatically for other engines. Follow the [formatting rules of `dbDelta()`](https://developer.wordpress.org/plugins/creating-tables-with-plugins/).

The SQL returned by `schema()` determines the table name. The name in `#[Table]` is only a marker and is not used to create the table.

## Creating the tables

Definitions are not collected automatically. Pass them to `SchemaManager` and run it when the plugin is activated or updated.

```php
use WPPack\Component\Database\DatabaseManager;
use WPPack\Component\Database\SchemaManager;

$schemaManager = new SchemaManager(new DatabaseManager(), [new AnalyticsTable()]);

$schemaManager->updateSchema();
```

| Method | Description |
|---|---|
| `updateSchema()` | Runs `dbDelta()` for all tables and returns the results |
| `updateTable($table)` | Runs `dbDelta()` for one table and returns the result |
| `getSchemas()` | Returns the SQL of all tables, for inspection |

## Notes on engines

Aurora DSQL does not allow some changes after a table is created, such as changing the type of a column. See [Aurora DSQL](engines/aurora-dsql.md#differences-from-mysql).
