# Database

English | [日本語](../../ja/components/database/README.md)

Runs SQL and manages custom tables. The component provides two features, which can be used separately.

- **`DatabaseManager`**: a type-safe API on top of `$wpdb` that reports errors as exceptions
- **The `db.php` drop-in**: runs WordPress on databases other than MySQL, such as SQLite, PostgreSQL and Aurora DSQL

To search posts, users and terms, use the [Query component](../query/README.md).

## Where to start

| Goal | Page |
|---|---|
| Run SQL; insert, update and delete rows | [Running queries](queries.md) |
| Create custom tables | [Creating tables](schema.md) |
| Run WordPress on SQLite, PostgreSQL, Aurora and others | [Database engines](engines/README.md) |
| Check how `$wpdb` behaves for existing plugins | [Replacing `$wpdb`](wpdb.md) |
| Configure logging, slow queries, read replicas and reconnection | [Operations](operations.md) |
| Use `Connection` or `Driver` directly | [Reference](reference.md) |
| Look up how MySQL statements are translated | [Query translation](translation/README.md) |
| See which WordPress plugins were tested | [Tested plugins](tested-plugins.md) |
| Compare with existing SQLite and PostgreSQL plugins | [Plugin comparison](plugin-comparison.md) |

## Installation

```bash
composer require wppack/database
```

## Basic usage

`DatabaseManager` uses the database WordPress is connected to. It needs no configuration.

```php
use WPPack\Component\Database\DatabaseManager;

$db = new DatabaseManager();

// Insert a row (the table prefix is added automatically)
$db->insert('analytics', ['url' => '/about', 'status' => 'active']);

// Fetch rows
$rows = $db->fetchAllAssociative(
    "SELECT * FROM {$db->prefix()}analytics WHERE status = %s",
    ['active'],
);
```

The main differences from `$wpdb`:

| | `$wpdb` | `DatabaseManager` |
|---|---|---|
| On failure | Returns `false` or `null` | Throws a `QueryException` |
| Values | Embedded in the SQL by `prepare()` | Passed separately from the SQL (prepared statements) |
| Fetching | An argument selects the format | A method for each format |

## Requirements

- PHP 8.2 or higher, WordPress 7.2 or higher
- For engines other than MySQL / MariaDB, the [package of the engine](engines/README.md#supported-engines)

## Related pages

- [Registering the database hooks with attributes](../hook/database.md)
- [Exporting a database](../database-export/README.md)
