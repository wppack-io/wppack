# Running queries

English | [日本語](../../ja/components/database/queries.md)

This page describes how to run SQL with `DatabaseManager`.

```php
use WPPack\Component\Database\DatabaseManager;

$db = new DatabaseManager();
```

## Fetching rows

| Method | Returns | Without rows |
|---|---|---|
| `fetchAllAssociative($sql, $params)` | All rows, as a list of associative arrays | `[]` |
| `fetchAssociative($sql, $params)` | The first row, as an associative array | `null` |
| `fetchOne($sql, $params)` | A single value | `null` |
| `fetchFirstColumn($sql, $params)` | The values of the first column, as a list | `[]` |

```php
$row = $db->fetchAssociative(
    "SELECT * FROM {$db->prefix()}analytics WHERE id = %d",
    [$id],
);

$count = (int) $db->fetchOne(
    "SELECT COUNT(*) FROM {$db->prefix()}analytics WHERE status = %s",
    ['active'],
);
```

`executeQuery()` returns a `Result` object, which has the same methods.

## Inserting, updating and deleting rows

```php
$db->insert('analytics', ['url' => '/about', 'status' => 'active']);
$id = $db->lastInsertId();

$db->update('analytics', ['status' => 'archived'], ['id' => $id]);
$db->delete('analytics', ['id' => $id]);
```

- Specify the table name without the prefix. The prefix is added automatically.
- The methods return the number of affected rows.

For complex conditions, run SQL with `executeStatement()`.

```php
$affected = $db->executeStatement(
    "UPDATE {$db->prefix()}analytics SET view_count = view_count + 1 WHERE url = %s",
    ['/about'],
);
```

To get the ID of a row inserted with `executeStatement()`, use `$db->getConnection()->lastInsertId()`. `$db->lastInsertId()` covers only `insert()`.

## Passing values

Pass values as the second argument instead of concatenating them. They are sent to the database separately from the SQL, which prevents SQL injection.

```php
// WordPress style
$db->fetchAllAssociative("SELECT * FROM {$db->posts} WHERE post_status = %s", ['publish']);

// With ?
$db->fetchAllAssociative("SELECT * FROM {$db->posts} WHERE post_status = ?", ['publish']);
```

- Mixing `%s` and the like with `?` in one query throws an `InvalidArgumentException`.
- Values keep their PHP type. A string passed for `%d` is not converted to an integer.
- Table and column names cannot be passed as values. Use `quoteIdentifier()`. `%i` works only in `prepare()`.

```php
$column = $db->quoteIdentifier($columnName);
$db->fetchFirstColumn("SELECT {$column} FROM {$db->prefix()}analytics");
```

## Table names

| Table | How to get the name | Example |
|---|---|---|
| Custom table | `$db->prefix() . 'analytics'` | `wp_analytics` |
| Custom table shared by the network | `$db->basePrefix() . 'analytics'` | `wp_analytics` |
| WordPress table | `$db->posts`, `$db->postmeta`, `$db->options` and so on | `wp_posts` |

The properties for the WordPress tables are the same as on `$wpdb`, except for these two.

| `$wpdb` | `DatabaseManager` |
|---|---|
| `$wpdb->term_taxonomy` | `$db->termTaxonomy` |
| `$wpdb->term_relationships` | `$db->termRelationships` |

On a multisite, the names are those of the site selected with `switch_to_blog()`. `$db->users` and `$db->usermeta` are always the tables shared by the network.

```php
switch_to_blog(2);
$db->posts; // wp_2_posts
restore_current_blog();
$db->posts; // wp_posts
```

## Transactions

```php
$db->beginTransaction();

try {
    $db->insert('orders', ['product_id' => 1, 'quantity' => 3]);
    $db->executeStatement(
        "UPDATE {$db->prefix()}inventory SET stock = stock - %d WHERE product_id = %d",
        [3, 1],
    );
    $db->commit();
} catch (\Throwable $e) {
    $db->rollBack();
    throw $e;
}
```

`transactional()` commits and rolls back automatically.

```php
use WPPack\Component\Database\Connection;

$db->getConnection()->transactional(function (Connection $connection) use ($db): void {
    $connection->executeStatement("INSERT INTO {$db->prefix()}orders (product_id) VALUES (?)", [1]);
});
```

> [!IMPORTANT]
> On Aurora DSQL, `transactional()` runs the callback again when the transaction conflicts with another one. Keep anything that is not a database operation, such as sending email, outside the callback.

If `transactional()` is called inside a transaction, the callback runs as part of the outer transaction. The outer caller commits or rolls back.

## Handling errors

A failed query throws a `QueryException`.

```php
use WPPack\Component\Database\Exception\QueryException;

try {
    $db->fetchAllAssociative('SELECT * FROM no_such_table');
} catch (QueryException $e) {
    $e->query;   // the query
    $e->dbError; // the error message of the database
}
```

To handle every exception of the component, catch `ExceptionInterface`. The exceptions are in the namespace `WPPack\Component\Database\Exception\`.

| Exception | Cause | Retry |
|---|---|---|
| `QueryException` | A query failed | Depends on the cause |
| `TranslationException` | The SQL cannot be translated for the engine | No |
| `ParserFailureException` | The SQL cannot be parsed (a `TranslationException`) | No |
| `UnsupportedFeatureException` | The engine does not support the feature (a `TranslationException`) | No |
| `ConnectionException` | The connection failed or the DSN is incomplete | Usually not |
| `UnsupportedSchemeException` | The package or PHP extension for the DSN scheme is missing | No |

`getPrevious()` of a `QueryException` returns the original exception. With the Data API, these tell whether to retry.

| Original exception | Cause | Action |
|---|---|---|
| `DriverThrottledException` | Too many API calls | Wait, then retry |
| `DriverTimeoutException` | Timeout | Retry if the query is idempotent |
| `CredentialsExpiredException` | Expired credentials | Refresh the credentials, then retry |
| `DriverException` | Any other failure. `driverErrno` holds the error number | Depends on the cause |

`insert()`, `update()` and `delete()` use `$wpdb`, so their exceptions have no original exception.

## Using `$wpdb`

| Method | Description |
|---|---|
| `$db->wpdb()` | Returns `$wpdb` |
| `$db->prepare($sql, ...$args)` | Returns the SQL with the values embedded, like `$wpdb->prepare()` |
| `$db->charsetCollate()` | Returns the character set and collation for creating tables |
| `$db->lastError()` | Returns the last error message |

`executeQuery()`, `executeStatement()` and `fetch*()` do not apply the `query` filter of WordPress. With `SAVEQUERIES` on, the queries are recorded in `$wpdb->queries`.

## Detecting the engine

```php
if (in_array($db->engine, ['mysql', 'mariadb'], true)) {
    // Only for MySQL / MariaDB
}
```

The value is `mysql`, `mariadb`, `sqlite`, `pgsql` or `dsql`.
