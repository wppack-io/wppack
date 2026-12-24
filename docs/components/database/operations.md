# Operations

English | [日本語](../../ja/components/database/operations.md)

This page describes logging, read replicas and reconnection with the [`db.php` drop-in](engines/README.md#setup).

## Settings

Constants, defined in `wp-config.php`. They cannot be set as environment variables.

| Constant | Default | Description |
|---|---|---|
| `DATABASE_DSN` | From the `DB_*` constants | The connection |
| `DATABASE_READER_DSN` | None | The connection for reading |
| `DATABASE_DRIVER_ENABLED` | `true` | `false` disables the drop-in |

Environment variables:

| Variable | Default | Description |
|---|---|---|
| `WPPACK_DB_SLOW_QUERY_MS` | None | The time in milliseconds from which a query is recorded as slow |
| `WPPACK_DB_QUERIES_MAX` | `10000` | The maximum number of queries recorded with `SAVEQUERIES`. `0` means no limit |
| `WPPACK_DB_LOG_VALUES` | `0` | `1` writes values to the log. **Do not use it in production** |

## Logging queries

Set a PSR-3 logger.

```php
if ($wpdb instanceof \WPPack\Component\Database\WPPackWpdb) {
    $wpdb->setLogger($logger);
}
```

| Level | What is recorded |
|---|---|
| `debug` | Every successful query |
| `warning` | Slow queries, and `BEGIN` inside a transaction |
| `error` | Queries that failed or could not be translated |

Only the type and length of values are recorded, such as `string(21)`. [Values that stay in the SQL](wpdb.md#taking-out-values), such as numbers and function arguments, are recorded as part of the SQL.

### Recording slow queries

```bash
WPPACK_DB_SLOW_QUERY_MS=500
```

Queries that take 500 milliseconds or longer are recorded as `warning`.

### Connecting monitoring tools

With a PSR-14 event dispatcher passed to its constructor, `WPPackWpdb` dispatches an event for each query. This is not available for the `$wpdb` created by the drop-in.

```php
use WPPack\Component\Database\WPPackWpdb;

$wpdb = new WPPackWpdb(
    writer: $driver,
    translator: $driver->getQueryTranslator(),
    dbname: 'mydb',
    eventDispatcher: $dispatcher,
);
```

| Event | Dispatched when | Main properties |
|---|---|---|
| `Event\DatabaseQueryCompletedEvent` | A query succeeded | `sql`, `paramsSummary`, `driverName` (`writer` or `reader`), `elapsedMs`, `rowCount` |
| `Event\DatabaseQueryFailedEvent` | A query failed or could not be translated | `sql`, `paramsSummary`, `driverName`, `errorMessage` |

## Reading from a replica

```php
define('DATABASE_DSN', 'mysql://user:pass@primary:3306/mydb');
define('DATABASE_READER_DSN', 'mysql://user:pass@replica:3306/mydb');
```

| Query | Connection |
|---|---|
| `SELECT`, `SHOW`, `DESCRIBE`, `EXPLAIN` | Replica |
| Others | Primary |
| `SELECT` after a write or transaction in the same request | Primary |

Reads after a write use the primary, because replication lag could return old data.

| Situation | Required action |
|---|---|
| Reading with `$wpdb` after writing directly with `getConnection()` or a driver | Call `$wpdb->stickToWriter()` |
| Returning to the replica between units of work in a long process, such as WP-CLI | Call `$wpdb->resetReaderStickiness()` |

`DatabaseManager` always uses the primary.

## Lost connections

On MySQL and PostgreSQL, a lost connection is detected and re-established **with the next query**. The failed query is not run again: part of a write may have been applied, so the caller decides whether to retry.

## Checking the state of transactions

`$wpdb->getTransactionDepth()` returns the depth of the transactions started with `$wpdb->query()`. Running `BEGIN` inside a transaction makes MySQL commit the outer transaction implicitly. A `warning` is recorded in this case.
