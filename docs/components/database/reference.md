# Database reference

English | [日本語](../../ja/components/database/reference.md)

This page describes the classes beneath `DatabaseManager` and the extension points. It is not needed for normal use.

The namespace is `WPPack\Component\Database\`.

## Structure

```mermaid
flowchart TB
    wpdb["WPPackWpdb<br/>(db.php drop-in)"] --> driver
    manager["DatabaseManager"] --> connection["Connection"] --> driver["Driver"]
    connection --> translator["QueryTranslator<br/>(translates MySQL statements)"]
    wpdb --> translator
    driver --> db[("Database")]
```

| Engine | Driver | QueryTranslator | `$db->engine` |
|---|---|---|---|
| MySQL | `Driver\MySQLDriver` | `NullQueryTranslator` (no translation) | `mysql` |
| MariaDB | `Driver\MySQLDriver` (detected) | `NullQueryTranslator` | `mariadb` |
| SQLite | `Bridge\Sqlite\SqliteDriver` | `SqliteQueryTranslator` | `sqlite` |
| PostgreSQL | `Bridge\PostgreSQL\PostgreSQLDriver` | `PostgreSQLQueryTranslator` | `pgsql` |
| Aurora DSQL | `Bridge\AuroraDSQL\AuroraDSQLDriver` | `AuroraDSQLQueryTranslator` | `dsql` |
| Aurora MySQL (Data API) | `Bridge\MySQLDataApi\MySQLDataApiDriver` | `NullQueryTranslator` | `mysql` |
| Aurora PostgreSQL (Data API) | `Bridge\PostgreSQLDataApi\PostgreSQLDataApiDriver` | `PostgreSQLQueryTranslator` | `pgsql` |

All drivers send values separately from the SQL, as prepared statements.

## Connecting to another database

```php
use WPPack\Component\Database\Connection;
use WPPack\Component\Database\DatabaseManager;
use WPPack\Component\Database\Driver\Driver;

$driver = Driver::fromDsn('pgsql://user:pass@localhost:5432/other');
$connection = new Connection($driver, translator: $driver->getQueryTranslator());

$connection->fetchAllAssociative('SELECT * FROM logs WHERE level = ?', ['error']);
```

Without `translator`, SQL runs without translation. For the DSN formats, see [Database engines](engines/README.md#2-configure-the-connection). For MySQL, `?socket=` specifies a socket.

A `Connection` can also be passed to `DatabaseManager`.

```php
$db = new DatabaseManager($connection);
```

> [!IMPORTANT]
> The `Connection` you pass is used only by `executeQuery()`, `executeStatement()`, `fetch*()`, transactions, `quoteIdentifier()` and `$engine`. `insert()`, `update()`, `delete()`, `prepare()`, `lastInsertId()` and the table names use `$wpdb`.

## Connection

| Method | Description |
|---|---|
| `executeQuery()`, `executeStatement()`, `fetch*()` | As in [Running queries](queries.md), with `?` as the placeholder |
| `prepare($sql)` | Returns a `Statement` that can run repeatedly. The SQL is not translated |
| `beginTransaction()`, `commit()`, `rollBack()`, `transactional()` | Transactions |
| `inTransaction()` | Whether a transaction is open |
| `lastInsertId()` | The ID of the last inserted row |
| `quoteIdentifier()` | Quotes an identifier |
| `getDriver()`, `getPlatform()` | Return the driver and the platform |

The constructor takes `driver`, `logger`, `queryLogger` and `translator`, in this order. The `logger` receives the values as they are.

### Detecting transactions started with SQL

Whether `inTransaction()` detects a transaction started with SQL, such as `$wpdb->query('START TRANSACTION')`, depends on the driver.

| Driver | Detected |
|---|---|
| PostgreSQL, Aurora DSQL | Yes, from the state of the server |
| SQLite | Yes, by following the statements |
| Data API | Yes, because they are converted to transactions of the Data API |
| MySQL | No. Only transactions started with `beginTransaction()` |

## Persistent connections

Use these to reduce the number of connections, for example with WP-CLI or queue workers. The DSN has no option for it.

```php
use WPPack\Component\Database\Bridge\PostgreSQL\PostgreSQLDriver;
use WPPack\Component\Database\Driver\MySQLDriver;

new MySQLDriver(host: 'localhost', username: 'user', password: 'pass', database: 'mydb', persistent: true);
new PostgreSQLDriver(host: 'localhost', username: 'user', password: 'pass', database: 'mydb', persistent: true);
```

## Caching translations

Where the same SQL runs many times, `CachedQueryTranslator` reduces the cost of parsing it. The drop-in does not use it automatically.

```php
use WPPack\Component\Database\Translator\CachedQueryTranslator;

$translator = new CachedQueryTranslator($driver->getQueryTranslator(), capacity: 256);
$connection = new Connection($driver, translator: $translator);
```

- `CREATE`, `ALTER`, `DROP`, `RENAME` and `TRUNCATE` clear the cache.
- If another process changes the schema, call `$translator->clear()`.

## Driver options

The second argument of `Driver::fromDsn()` sets, for Aurora DSQL, `credentialProvider` (how AWS credentials are obtained), `logger` and `region`.
