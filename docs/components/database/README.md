# Database component

English | [日本語](../../ja/components/database/README.md)

**Package:** `wppack/database`
**Namespace:** `WPPack\Component\Database\`
**Category:** Data

A component that wraps WordPress's `$wpdb` in a type-safe API, with exception-based error handling and schema management for custom tables through `dbDelta()`.

## Database and Query compared

| | Database component | Query component |
|---|---|---|
| Works on | Custom tables / raw SQL | WordPress's own data |
| Built on | A wrapper of `$wpdb` | Wrappers of `WP_Query` / `WP_User_Query` / `WP_Term_Query` |
| Main uses | CRUD and schema management of custom tables | Finding and fetching posts, users and terms |

## Installation

```bash
composer require wppack/database
```

## Basic concept

### Before (plain WordPress)

```php
global $wpdb;

// Depends on a global variable, and errors are silent
$results = $wpdb->get_results($wpdb->prepare(
    "SELECT * FROM {$wpdb->prefix}custom_table WHERE status = %s",
    'active',
));

// You do not notice an error even when $results is null
$wpdb->insert("{$wpdb->prefix}custom_table", [
    'name' => 'test',
    'status' => 'active',
]);

// It is easy to forget to check for false
```

### After (WPPack)

```php
use WPPack\Component\Database\DatabaseManager;
use WPPack\Component\Database\Exception\QueryException;

// Injected through DI, with exception-based error handling
try {
    $results = $this->db->fetchAllAssociative(
        "SELECT * FROM {$this->db->prefix()}custom_table WHERE status = %s",
        ['active'],
    );
} catch (QueryException $e) {
    // An error is always detected
    $this->logger->error($e->getMessage());
}

// A failure throws a QueryException automatically
$this->db->insert('custom_table', [
    'name' => 'test',
    'status' => 'active',
]);
```

## DatabaseManager

A service class that wraps `$wpdb` in a type-safe API. It removes direct access to the global variable `$wpdb` and can be injected through the DI container. Every method that runs a query throws a `QueryException` when the database fails (or a [`TranslationException`](#exception-hierarchy) when the SQL cannot be translated).

### Real prepared statements

Queries with parameters run as native prepared statements on every database engine. Parameters are not concatenated into the SQL string but passed to the database engine separately, which prevents SQL injection by design.

#### Through a Connection

`executeQuery()` / `executeStatement()` / `fetch*()` run through a `Connection`. It is created from `$wpdb` automatically (see [Integration with DatabaseManager](#integration-with-databasemanager)). Both the `?` placeholder and the standard WordPress `%s/%d/%f` placeholders are supported and converted internally. Mixing the two in one query throws an `InvalidArgumentException`.

```php
use WPPack\Component\Database\DatabaseManager;

$db = new DatabaseManager();

// ? placeholders (DBAL style)
$rows = $db->fetchAllAssociative(
    "SELECT * FROM {$db->prefix()}orders WHERE status = ? AND total > ?",
    ['shipped', 100.0],
);

// %s/%d/%f placeholders (WordPress style) are converted and run as ? too
$rows = $db->fetchAllAssociative(
    "SELECT * FROM {$db->prefix()}orders WHERE status = %s AND total > %f",
    ['shipped', 100.0],
);
```

Values are bound with their PHP type. A string given for `%d` is not converted to an integer.

#### Prepared statements on each engine

| Engine | Driver | Implementation | Parameter form |
|---------|--------|---------|-------------|
| MySQL | MySQLDriver | `mysqli::prepare()` + `bind_param()` | `?`, native |
| MariaDB | MySQLDriver | `mysqli::prepare()` + `bind_param()` | `?`, native |
| SQLite | SqliteDriver | `PDO::prepare()` + `execute()` | `?`, native |
| PostgreSQL | PostgreSQLDriver | `pg_query_params()` / `pg_prepare()` + `pg_execute()` | `?` → `$1, $2, ...`, converted automatically |
| Aurora MySQL Data API | MySQLDataApiDriver | `parameters` field of the HTTP API | `?` → `:param1, :param2, ...`, converted automatically |
| Aurora PostgreSQL Data API | PostgreSQLDataApiDriver | `parameters` field of the HTTP API | `?` → `:param1, :param2, ...`, converted automatically |
| Aurora DSQL | AuroraDSQLDriver | Inherited from PostgreSQLDriver | `?` → `$1, $2, ...`, converted automatically |

With every driver, parameters reach the database engine separately from the SQL string. These are not emulated prepared statements that rely on concatenation or escaping.

#### The `%i` identifier placeholder

The `%i` (identifier) placeholder added in WordPress 6.2 works in `$wpdb->prepare()` and `DatabaseManager::prepare()`. WordPress's own `prepare()` expands it in backticks, and on engines other than MySQL the translator turns those into double quotes.

```php
$wpdb->prepare('SELECT * FROM %i WHERE id = %d', 'my_table', 1);
// Result of prepare(): SELECT * FROM `my_table` WHERE id = 1
// Run on SQLite:       SELECT * FROM "my_table" WHERE id = 1
```

`%i` does not work in queries given to `executeQuery()` and `fetch*()`. Use `quoteIdentifier()` there.

#### Prepared statements through the db.php drop-in (WPPackWpdb)

`WPPackWpdb` replaces WordPress's `wpdb`. `prepare()` is WordPress's own and returns the same string (the WordPress API can only return a string). When `query()` runs that SQL, it takes the values out of the SQL, puts `?` in their place, and runs it as a prepared statement of the database.

```
$wpdb->query($wpdb->prepare("UPDATE t SET name = %s WHERE id = %d", "O'Brien", 1))

prepare() → UPDATE t SET name = 'O\'Brien' WHERE id = 1      … the same string as core
query()   → LiteralBinder::bind()
           → UPDATE t SET name = ? WHERE id = 1  +  ["O'Brien"]
           → run as a native prepared statement
```

- **Values that become `?`**: strings on the right of a comparison (`=`, `LIKE` and so on), in `IN (...)`, in `VALUES (...)` and in `SET`. The same goes for values in SQL written without `prepare()`.
- **Values left in the SQL**: numbers, empty strings, function arguments, both ends of `BETWEEN`, columns of a SELECT, everything from `GROUP BY` on, and parts of an expression (such as `'2020-01-01' - INTERVAL 1 DAY`). These are places where the translator looks at the value to rewrite the SQL, or where it becomes the name of a column. Core's `prepare()` has escaped them or made them numbers.
- A query with a `?` written directly in the SQL, or one that uses a user variable (`@n`), runs without taking the values out.
- This applies to `SELECT` / `INSERT` / `REPLACE` / `UPDATE` / `DELETE`. Other statements run as they are. If more than 30,000 values would be taken out, they are left in the SQL as well.
- Values are not stored anywhere. Joining the result of `prepare()` to other SQL, passing it to another `prepare()`, running it many times or using it as a cache key all work as they do with core.
- **`$wpdb->last_query`** holds the SQL with its values, as in core. `$wpdb->last_params` holds the values that were actually bound. `SAVEQUERIES`, the logger and events receive the SQL with `?` (values left in the SQL are visible). A `SAVEQUERIES` entry also carries the values and the SQL with the values filled in (`params` and `interpolated_sql` in `$wpdb->queries[n][4]`).
- Values in results are strings or `NULL`, as in core.
- On failure it returns `false` and puts the message in `$wpdb->last_error`, as core does. When the SQL could not be translated, the message starts with `[Translation]`.
- **SQL_CALC_FOUND_ROWS**: on MySQL the server is asked with `SELECT FOUND_ROWS()`. On other engines the SQL without its trailing LIMIT is counted with COUNT(\*).

`insert()` / `update()` / `delete()` / `replace()` do not go through `prepare()` + `query()`; they pass their parameters separately, straight to the Driver. The `query` filter therefore does not fire, and `$wpdb->last_query` holds the SQL with `?`.

#### The table name contract of insert/update/delete/replace

`WPPackWpdb::insert()` / `update()` / `delete()` / `replace()` have **the same contract as the standard `wpdb`** and take the full table name, prefix included. WPPackWpdb does not add the prefix.

```php
// Correct: $wpdb->posts is a full name such as "wp_posts"
$wpdb->insert($wpdb->posts, ['post_title' => 'Hello']);

// Correct: the prefix is given explicitly
$wpdb->insert($wpdb->prefix . 'analytics', ['name' => 'test']);

// Wrong: looks for a table named "analytics" and fails
$wpdb->insert('analytics', ['name' => 'test']);
```

On top of this, the `DatabaseManager` layer offers an API that **takes the bare table name and adds the prefix itself**:

```php
$db = new DatabaseManager();
$db->insert('analytics', ['name' => 'test']);  // Calls $wpdb->insert($wpdb->prefix . 'analytics', ...) internally
```

`wpdb`'s own MySQL connection is never opened. Every query goes through a WPPack Driver.

#### Checking the engine

Check the engine with the string in the `$engine` property (see [Engine identifiers](#engine-identifiers) for the values):

```php
if (in_array($db->engine, ['mysql', 'mariadb'], true)) {
    // Something specific to MySQL / MariaDB
}
```

**WordPress hook compatibility:** `executeQuery()` / `executeStatement()` / `fetch*()` of `DatabaseManager` do not fire the `query` filter. They are recorded in `$wpdb->queries` when `SAVEQUERIES` is enabled.

### Running queries (executeQuery / executeStatement)

There are separate methods for SELECT and for INSERT/UPDATE/DELETE.

| Method | Use | Returns |
|---------|------|--------|
| `executeQuery(string $query, array $params = []): Result` | Run a SELECT | A `Result` object (read it with `fetchAllAssociative()` / `fetchAssociative()` / `fetchOne()` / `fetchFirstColumn()`) |
| `executeStatement(string $query, array $params = []): int` | Run an INSERT/UPDATE/DELETE | The number of affected rows |

### Fetch methods

Rows are returned as associative arrays. With a `$params` array, a prepared statement is run automatically.

| Method | Description |
|---------|------|
| `fetchAllAssociative(string $query, array $params = []): list<array<string, mixed>>` | Fetch several rows as a list of associative arrays |
| `fetchAssociative(string $query, array $params = []): array<string, mixed>\|null` | Fetch one row as an associative array (`null` if there is none) |
| `fetchOne(string $query, array $params = []): mixed` | Fetch a single value (`null` if there is no row) |
| `fetchFirstColumn(string $query, array $params = []): list<mixed>` | Fetch one column as an array |

### Table helpers

The prefix is added to the table name automatically. A failure throws a `QueryException`. These call the `$wpdb` methods of the same name, not the `Connection`.

| Method | Description |
|---------|------|
| `insert(string $table, array $data, array\|string\|null $format = null): int` | Insert a row (1 on success) |
| `update(string $table, array $data, array $where, array\|string\|null $format = null, array\|string\|null $whereFormat = null): int` | Update rows (number of affected rows) |
| `delete(string $table, array $where, array\|string\|null $whereFormat = null): int` | Delete rows (number of affected rows) |

### Transactions

| Method | Description |
|---------|------|
| `beginTransaction(): void` | Begin a transaction |
| `commit(): void` | Commit |
| `rollBack(): void` | Roll back |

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

### Utilities

| Method | Description |
|---------|------|
| `prepare(string $query, mixed ...$args): string` | Return the SQL with the values filled in (a wrapper of `$wpdb->prepare()`; throws an `InvalidArgumentException` if that returns `null`) |
| `quoteIdentifier(string $identifier): string` | Escape an identifier with the quotes of the engine |
| `prefix(): string` | Get the table prefix (per site on multisite) |
| `basePrefix(): string` | Get the table prefix shared by the whole network |
| `charsetCollate(): string` | Get the character set and collation |
| `lastInsertId(): int` | Get the ID of the last row inserted with `insert()` (`$wpdb->insert_id`). For an `INSERT` run with `executeStatement()`, use `getConnection()->lastInsertId()` |
| `lastError(): string` | Get the last error message (`$wpdb->last_error`) |
| `wpdb(): \wpdb` | Escape hatch (returns the `$wpdb` instance itself) |
| `getConnection(): Connection` | Get the underlying `Connection` (for `transactional()` and so on) |

### Core table name properties

The full names of the WordPress core tables, prefix included, are available as properties. They are equivalent to `$wpdb->posts` and so on.

#### Blog-specific tables (multisite aware)

These properties are implemented with the magic method `__get()` and read the current value from `$wpdb` on each access. After `switch_to_blog()` on a multisite network they return the table names of the right blog.

| Property | `$wpdb` property | Example value |
|-----------|-------------------|--------|
| `$db->posts` | `$wpdb->posts` | `wp_posts` |
| `$db->postmeta` | `$wpdb->postmeta` | `wp_postmeta` |
| `$db->comments` | `$wpdb->comments` | `wp_comments` |
| `$db->commentmeta` | `$wpdb->commentmeta` | `wp_commentmeta` |
| `$db->options` | `$wpdb->options` | `wp_options` |
| `$db->terms` | `$wpdb->terms` | `wp_terms` |
| `$db->termmeta` | `$wpdb->termmeta` | `wp_termmeta` |
| `$db->termTaxonomy` | `$wpdb->term_taxonomy` | `wp_term_taxonomy` |
| `$db->termRelationships` | `$wpdb->term_relationships` | `wp_term_relationships` |

#### Global tables

These properties are `readonly` and are not affected by `switch_to_blog()` (as in WordPress).

| Property | `$wpdb` property | Example value |
|-----------|-------------------|--------|
| `$db->users` | `$wpdb->users` | `wp_users` |
| `$db->usermeta` | `$wpdb->usermeta` | `wp_usermeta` |

#### Example on multisite

```php
// Fetch the posts of site 2
switch_to_blog(2);

// $db->posts returns wp_2_posts automatically
$posts = $db->fetchAllAssociative(
    "SELECT * FROM {$db->posts} WHERE post_status = %s",
    ['publish'],
);

restore_current_blog();
// $db->posts is wp_posts again
```

### Engine identifiers

The `$db->engine` property gives the current engine as a string. Each Platform defines its own engine name.

| Engine | Value | Platform | Drivers |
|---------|---|----------|---------|
| MySQL | `'mysql'` | MySQLPlatform | MySQLDriver, MySQLDataApiDriver |
| MariaDB | `'mariadb'` | MariadbPlatform | MySQLDriver (detected automatically) |
| SQLite | `'sqlite'` | SqlitePlatform | SqliteDriver |
| PostgreSQL | `'pgsql'` | PostgreSQLPlatform | PostgreSQLDriver, PostgreSQLDataApiDriver |
| Aurora DSQL | `'dsql'` | DSQLPlatform | AuroraDSQLDriver |

### Example

```php
use WPPack\Component\Database\DatabaseManager;
use WPPack\Component\Database\Exception\QueryException;

class AnalyticsRepository
{
    public function __construct(
        private readonly DatabaseManager $db,
    ) {}

    public function findActive(): array
    {
        return $this->db->fetchAllAssociative(
            "SELECT * FROM {$this->db->prefix()}analytics WHERE status = %s ORDER BY created_at DESC",
            ['active'],
        );
    }

    public function findById(int $id): ?array
    {
        return $this->db->fetchAssociative(
            "SELECT * FROM {$this->db->prefix()}analytics WHERE id = %d",
            [$id],
        );
    }

    public function countByStatus(string $status): int
    {
        return (int) $this->db->fetchOne(
            "SELECT COUNT(*) FROM {$this->db->prefix()}analytics WHERE status = %s",
            [$status],
        );
    }

    public function create(string $url, string $status): void
    {
        $this->db->insert('analytics', [
            'url' => $url,
            'status' => $status,
            'created_at' => current_time('mysql'),
        ]);
    }

    public function updateStatus(int $id, string $status): void
    {
        $this->db->update(
            'analytics',
            ['status' => $status, 'updated_at' => current_time('mysql')],
            ['id' => $id],
        );
    }

    public function remove(int $id): void
    {
        $this->db->delete('analytics', ['id' => $id]);
    }
}
```

## Exception handling

Every method that runs a query throws a `QueryException` when the database fails. The exception carries the query string and the database's error message.

```php
use WPPack\Component\Database\Exception\QueryException;
use WPPack\Component\Database\Exception\ExceptionInterface;

try {
    $db->fetchAllAssociative('SELECT * FROM non_existent_table');
} catch (QueryException $e) {
    echo $e->query;    // The query that was run
    echo $e->dbError;  // The error message of the database
    echo $e->getMessage(); // "Database query failed: {dbError} [Query: {query}]" (the first 200 characters of the query)
}

// Catch every exception of the component
try {
    $db->insert('table', ['col' => 'value']);
} catch (ExceptionInterface $e) {
    // Catches all exceptions of the Database component
}
```

### Exception hierarchy

These exception types implement `ExceptionInterface`. They let you decide whether to retry or to surface the error.

| Exception | Raised by | Retry? |
|--------|--------|--------------|
| `QueryException` | A failed query of `DatabaseManager` / `Connection` | Depends on the data error |
| `TranslationException` | A translator that cannot convert MySQL to another engine | No (always fails the same way) |
| `ParserFailureException` (TranslationException) | phpmyadmin/sql-parser failing to parse the SQL | No |
| `UnsupportedFeatureException` (TranslationException) | SQL whose meaning cannot be converted (FULLTEXT, spatial functions and so on) | No — use another feature |
| `DriverException` | A failed query or connection in the Driver layer (carries `driverErrno`) | Depends on the case |
| `DriverThrottledException` (DriverException) | 429 / ThrottlingException of the RDS Data API | Yes, with backoff |
| `DriverTimeoutException` (DriverException) | 504 / timeout of the RDS Data API | Yes, if the query is idempotent |
| `CredentialsExpiredException` (DriverException) | An expired IAM token or rotated secret on the RDS Data API | After refreshing the credentials |
| `ConnectionException` (DriverException) | A connection that cannot be made, or an incomplete DSN | Usually not (a configuration error) |
| `UnsupportedSchemeException` | `Driver::fromDsn()` when it does not support the scheme of the DSN, or when the Bridge package or PHP extension is missing | No (a configuration error) |

`Connection` wraps the exceptions of a Driver in a `QueryException`. Get the original one with `getPrevious()`. A `TranslationException` is thrown as it is, without wrapping. `insert()` / `update()` / `delete()` go through `$wpdb`, so their exceptions carry no original one.

```php
use WPPack\Component\Database\Exception\CredentialsExpiredException;
use WPPack\Component\Database\Exception\DriverException;
use WPPack\Component\Database\Exception\DriverThrottledException;
use WPPack\Component\Database\Exception\QueryException;

$sql = "INSERT INTO {$db->prefix()}orders (total) VALUES (%d)";

try {
    $db->executeStatement($sql, [100]);
} catch (QueryException $e) {
    $cause = $e->getPrevious();

    if ($cause instanceof DriverThrottledException) {
        // RDS Data API rate limit — retry with exponential backoff
        sleep(1);
        $db->executeStatement($sql, [100]);
    } elseif ($cause instanceof CredentialsExpiredException) {
        // Refresh the credentials, then retry
        $tokenRefresher->refresh();
        $db->executeStatement($sql, [100]);
    } else {
        // Any other driver failure
        $this->logger->error($e->getMessage(), [
            'errno' => $cause instanceof DriverException ? $cause->driverErrno : null,
        ]);
    }
}
```

## Defining schemas with TableInterface and #[Table]

Define the schema of a custom table declaratively with the `#[Table]` attribute and `TableInterface`. WordPress's `dbDelta()` function creates and updates the tables.

```php
use WPPack\Component\Database\Attribute\Table;
use WPPack\Component\Database\DatabaseManager;
use WPPack\Component\Database\TableInterface;

#[Table('analytics')]
class AnalyticsTable implements TableInterface
{
    public function schema(DatabaseManager $db): string
    {
        $tableName = $db->prefix() . 'analytics';
        $charsetCollate = $db->charsetCollate();

        return "CREATE TABLE {$tableName} (
            id bigint(20) NOT NULL AUTO_INCREMENT,
            url varchar(255) NOT NULL,
            view_count bigint(20) DEFAULT 0,
            status varchar(20) DEFAULT 'active',
            created_at datetime DEFAULT CURRENT_TIMESTAMP,
            updated_at datetime DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            KEY status (status),
            KEY created_at (created_at)
        ) {$charsetCollate};";
    }
}
```

`SchemaManager` calls `schema(DatabaseManager)`, so `global $wpdb` is not needed. The name in `#[Table]` is a marker that `SchemaManager` does not read. The SQL that `schema()` returns decides the name of the table.

## SchemaManager

`SchemaManager` manages a set of table definitions that implement `TableInterface`, and creates and updates their schemas with `dbDelta()`.

```php
use WPPack\Component\Database\DatabaseManager;
use WPPack\Component\Database\SchemaManager;

$db = new DatabaseManager();
$analyticsTable = new AnalyticsTable();

// Pass the table definitions (they are not collected automatically)
$schemaManager = new SchemaManager($db, [$analyticsTable]);

// Update the schemas of all tables
$results = $schemaManager->updateSchema();

// Update a single table
$results = $schemaManager->updateTable($analyticsTable);

// For debugging: get the SQL of all schemas
$schemas = $schemaManager->getSchemas();
```

### Methods

| Method | Description |
|---------|------|
| `updateSchema(): array` | Run `dbDelta()` for every registered table |
| `updateTable(TableInterface $table): array` | Run `dbDelta()` for a single table |
| `getSchemas(): list<string>` | Get the SQL of every table (for debugging) |

## Named Hook attributes

→ See the [Hook component documentation](../hook/database.md).

## The Driver / Platform / Connection abstraction

The Database component offers the same abstraction pattern as the Cache component (Driver / Platform / Factory / Bridge). It supports database engines other than MySQL (SQLite, PostgreSQL, RDS Data API, Aurora DSQL).

### Architecture

```
DatabaseManager (wrapper of WordPress's $wpdb, backward compatible)
    │
Connection (DBAL-style API)
    │
DriverInterface (SPI)
    ├── MySQLDriver (core)
    ├── SqliteDriver (Bridge/Sqlite)
    ├── PostgreSQLDriver (Bridge/PostgreSQL)
    ├── MySQLDataApiDriver (Bridge/MySQLDataApi)
    ├── PostgreSQLDataApiDriver (Bridge/PostgreSQLDataApi)
    └── AuroraDSQLDriver (Bridge/AuroraDSQL) ← extends PostgreSQLDriver
```

### Connection

`Connection` offers one engine-independent API on top of `DriverInterface`. It runs queries as native prepared statements with `?` placeholders.

#### Using a Connection directly

```php
use WPPack\Component\Database\Connection;
use WPPack\Component\Database\Driver\Driver;

$driver = Driver::fromDsn('mysql://user:pass@localhost:3306/mydb');
$connection = new Connection($driver);

// ? placeholders → run as a native prepared statement of the engine
$rows = $connection->fetchAllAssociative('SELECT * FROM posts WHERE status = ?', ['publish']);
$connection->transactional(function (Connection $conn) {
    $conn->executeStatement('INSERT INTO logs (message) VALUES (?)', ['Hello']);
});
```

Besides `fetch*()` / `executeQuery()` / `executeStatement()`, `Connection` has `prepare()` (returns a `Statement` to run repeatedly; its SQL is not translated and takes only `?` placeholders), `lastInsertId()`, `beginTransaction()` / `commit()` / `rollBack()` / `inTransaction()`, `transactional()`, `quoteIdentifier()`, `getDriver()` and `getPlatform()`.

The constructor is `new Connection($driver, $logger, $queryLogger, $translator)`. Everything after the first argument is optional. Without `$translator`, the SQL reaches the engine as it is, untranslated. To use SQLite or PostgreSQL with MySQL syntax, pass `$driver->getQueryTranslator()`. The `$logger` (PSR-3) also receives the bound values as they are.

On Aurora DSQL, `transactional()` runs the callback again after a conflict with another transaction. Do anything outside the database, such as sending mail, outside the callback.

When `transactional()` is called inside a transaction, the callback runs as part of that transaction, and no `BEGIN` / `COMMIT` / `ROLLBACK` is sent. The caller that began the outer transaction commits it or rolls it back (a nested `BEGIN` implicitly commits the outer transaction on MySQL, and leaves it behind on the Data API).

Whether `inTransaction()` counts a transaction begun by SQL, such as `$wpdb->query('START TRANSACTION')`, depends on the driver.

| Driver | How a transaction begun by SQL is detected |
|---|---|
| PostgreSQL / Aurora DSQL | Reads the state of the server (`pg_transaction_status()`) |
| SQLite | Follows the `BEGIN` / `COMMIT` / `ROLLBACK` statements |
| MySQL | Not followed. Only transactions begun with `beginTransaction()` count (mysqli does not report the state of the server) |
| Data API (MySQL / PostgreSQL) | Each call runs in a session of its own, so SQL `START TRANSACTION` / `BEGIN`, `COMMIT` and `ROLLBACK`, run as statements of their own, are replaced with the transaction API |

#### Integration with DatabaseManager

Without a constructor argument, `DatabaseManager` creates a Connection from `$wpdb`.

- With `WPPackWpdb` (the db.php drop-in), it reuses its writer Driver. It does not use the reader.
- With a plain `wpdb`, it wraps the existing `mysqli` connection. If there is none, it creates a MySQLDriver from the `DB_*` constants.

In both cases the Connection gets the driver's query translator. Queries and DDL in the MySQL dialect, such as `$db->executeStatement('CREATE TABLE ... AUTO_INCREMENT')`, are therefore translated and run correctly on SQLite / PostgreSQL / Aurora DSQL.

```php
use WPPack\Component\Database\DatabaseManager;

$db = new DatabaseManager();

// WordPress style — converted from %s to ? internally and run as a native prepared statement
$db->fetchAllAssociative(
    "SELECT * FROM {$db->posts} WHERE post_status = %s",
    ['publish'],
);

// DBAL style — run with ? as it is
$db->fetchAllAssociative(
    "SELECT * FROM {$db->posts} WHERE post_status = ?",
    ['publish'],
);
```

To connect to another database, pass a Connection to the constructor.

```php
use WPPack\Component\Database\Connection;
use WPPack\Component\Database\DatabaseManager;
use WPPack\Component\Database\Driver\Driver;

$driver = Driver::fromDsn('mysql://user:pass@localhost:3306/mydb');
$db = new DatabaseManager(new Connection($driver, translator: $driver->getQueryTranslator()));
```

The Connection you pass is used for running queries, fetching, transactions, `quoteIdentifier()` and `$engine`. `insert()` / `update()` / `delete()`, `prepare()`, `lastInsertId()`, the table names and the prefixes use `$wpdb` even then.

### DSN format

`Driver::fromDsn()` creates the driver from a DSN string. URL-encode the user name and password if they contain symbols.

| Scheme | Driver | Example |
|---------|--------|-----|
| `mysql://` (`mysqli://`) | MySQLDriver | `mysql://user:pass@host:3306/dbname` |
| `mariadb://` | MySQLDriver | `mariadb://user:pass@host:3306/dbname` |
| `sqlite://` (`sqlite3://`) | SqliteDriver | `sqlite:///path/to/db.sqlite` |
| `pgsql://` (`postgresql://`, `postgres://`) | PostgreSQLDriver | `pgsql://user:pass@host:5432/dbname` |
| `mysql+dataapi://` | MySQLDataApiDriver | `mysql+dataapi://cluster-arn/dbname?secret_arn=...` |
| `pgsql+dataapi://` | PostgreSQLDataApiDriver | `pgsql+dataapi://cluster-arn/dbname?secret_arn=...` |
| `dsql://` | AuroraDSQLDriver | `dsql://admin@id.dsql.us-east-1.on.aws/postgres?occMaxRetries=3` |

`mysql://` also takes `?charset=` (default `utf8mb4`) and `?socket=`.

`wpdb://default` is only for the db.php drop-in and keeps WordPress's default `$wpdb` (see [Opting out](#opting-out)). Passed to `Driver::fromDsn()`, it throws an `UnsupportedSchemeException`.

### Platform

Abstracts the engine name (`getEngine()`) and the quoting of identifiers (`quoteIdentifier()`). The QueryTranslator converts the other differences between SQL dialects.

| Platform | Engine | Identifier quote |
|---------|--------|------------|
| `MySQLPlatform` | MySQL | `` ` `` |
| `MariadbPlatform` | MariaDB | `` ` `` |
| `SqlitePlatform` | SQLite | `"` |
| `PostgreSQLPlatform` | PostgreSQL | `"` |
| `DSQLPlatform` | Aurora DSQL | `"` |

### QueryTranslator

WordPress generates MySQL SQL, so queries have to be translated for other engines. Each driver returns the right translator from `getQueryTranslator()`.

The translators parse the MySQL SQL completely into an AST with `phpmyadmin/sql-parser` and convert it to the SQL of the target engine. For the design decisions and the full list of conversions, see [Query Translation Architecture](./query-translation.md).

| Driver | Translator | What it does |
|---------|-----------|------|
| MySQLDriver | NullQueryTranslator | Passes the SQL through |
| SqliteDriver | SqliteQueryTranslator | Translates MySQL to SQLite (AST-based) |
| PostgreSQLDriver | PostgreSQLQueryTranslator | Translates MySQL to PostgreSQL (AST-based) |
| MySQLDataApiDriver | NullQueryTranslator | Passes the SQL through (Aurora MySQL compatible) |
| PostgreSQLDataApiDriver | PostgreSQLQueryTranslator | Translates MySQL to PostgreSQL (AST-based) |
| AuroraDSQLDriver | AuroraDSQLQueryTranslator | Its own translation for schema statements, that of PostgreSQL for everything else |

#### Supported conversions

**Supported conversions:**

- **Date / time functions:** `NOW`, `CURDATE`, `CURTIME`, `UNIX_TIMESTAMP`, `UTC_TIMESTAMP`, `UTC_DATE`, `UTC_TIME`, `DATE_ADD`, `DATE_SUB`, `DATE_FORMAT`, `STR_TO_DATE`, `FROM_UNIXTIME`, `DATEDIFF`, `MONTH`, `YEAR`, `DAY`, `DAYOFMONTH`, `DAYOFWEEK`, `DAYOFYEAR`, `WEEK`, `WEEKDAY`, `HOUR`, `MINUTE`, `SECOND`, `QUARTER`, `DAYNAME`, `MONTHNAME`, `LAST_DAY`, `MAKEDATE`, `PERIOD_ADD`, `PERIOD_DIFF`, `TIME_TO_SEC`, `SEC_TO_TIME`
- **String functions:** `CONCAT`, `CONCAT_WS`, `LEFT`, `RIGHT`, `SUBSTRING` / `SUBSTR` / `MID`, `CHAR_LENGTH` / `CHARACTER_LENGTH`, `LCASE` / `UCASE`, `LOCATE`, `FIELD`, `SUBSTRING_INDEX`, `FIND_IN_SET`, `SPACE`, `LPAD`, `RPAD`, `CONVERT` (both forms: the `(x, type)` cast and the `(x USING charset)` character set conversion)
- **Control flow / numbers:** `IF`, `IFNULL`, `ISNULL`, `RAND`, `LOG`, `GREATEST`, `LEAST`
- **Binary / encoding:** `UNHEX`, `TO_BASE64`, `FROM_BASE64`, `INET_ATON`, `INET_NTOA`
- **Locks:** `GET_LOCK`, `RELEASE_LOCK`, `IS_FREE_LOCK`, `IS_USED_LOCK` (not available on Aurora DSQL)
- **JSON:** `JSON_EXTRACT` (converted to the form `col::jsonb #> '{path}'` on PostgreSQL, passed through to json1 on SQLite)
- **Aggregates:** `GROUP_CONCAT` (with DISTINCT / ORDER BY / SEPARATOR, whitespace preserved)
- **Statements:** `INSERT IGNORE`, `REPLACE INTO`, `ON DUPLICATE KEY UPDATE` with `VALUES(col)` references, `LIMIT`, `FOR UPDATE`, `TRUNCATE`, `UPDATE` / `DELETE ... JOIN` (LEFT/INNER/USING, nested AND/OR preserved)
- **DDL:** types in `CREATE TABLE`, `AUTO_INCREMENT`, removal of ENGINE/CHARSET, `KEY` split into `CREATE INDEX`, `ALTER TABLE` (CHANGE/MODIFY/ADD COLUMN/RENAME)
- **SHOW:** TABLES, COLUMNS, CREATE TABLE, INDEX, VARIABLES, DATABASES, DESCRIBE
- **Compatibility:** escapes in string literals and `LIKE`, conversion between numbers and conditions (PostgreSQL), columns not in `GROUP BY` (PostgreSQL), identifier case (PostgreSQL), zero dates

**Features that are refused explicitly** (an `UnsupportedFeatureException` is thrown):

- `FULLTEXT MATCH (col) AGAINST (…)` — needs preparation at schema level: an FTS5 virtual table on SQLite, a `tsvector` column on PostgreSQL
- Spatial functions on SQLite, such as `ST_*` / `GeomFromText` / `GeomFromWKB` / `AsText` / `AsBinary` — need the SpatiaLite extension. On PostgreSQL they are passed through on the assumption that PostGIS is present
- Temporary tables, `GET_LOCK()` and others on Aurora DSQL ([list](./query-translation.md))

Statements that cannot be parsed are not passed through. To avoid failures in production such as "zero results" or a silent syntax error, input that cannot be converted fails explicitly with a `TranslationException` (subtypes `UnsupportedFeatureException` / `ParserFailureException`).

For the full list of conversions and the design decisions, see [Query Translation Architecture](./query-translation.md). For a comparison with existing plugins, see [Plugin comparison](./plugin-comparison.md).

#### Notes for each engine

**SQLite:**
- `CHANGE COLUMN` (rename) → `ALTER TABLE RENAME COLUMN` (SQLite 3.25.0+). A type change under the same name only rewrites the recorded MySQL type (the column stays as it is, because SQLite is dynamically typed)
- `DROP COLUMN` → passed through (native in SQLite 3.35.0+)
- `PRAGMA` statements → passed through
- Functions with no counterpart in SQLite, such as `REGEXP`, `CONCAT_WS`, `DATE_FORMAT`, `DATEDIFF`, `WEEK` and `LOCATE`, are registered automatically as PHP user-defined functions ([list](./sqlite-database.md#user-defined-functions))
- CREATE TABLE is built directly from the AST's `CreateDefinition[]`. `PRIMARY KEY` + `AUTOINCREMENT` are merged automatically
- An inline `KEY name (col)` is split into a `CREATE INDEX` statement automatically (SQLite does not support KEY inside CREATE TABLE)
- `ESCAPE` is added to `LIKE` clauses automatically (compatible with MySQL's default escaping)
- String columns (`CHAR`, `VARCHAR`, the `TEXT` types, `ENUM`, `SET`) are created with `COLLATE NOCASE`. As with the `_ci` collations of the WordPress tables, `=`, unique keys and sorting are case-insensitive. Columns with `BINARY` or a `_bin` collation are case-sensitive. In queries, `= BINARY 'x'` and `COLLATE *_bin` / `*_cs` become `COLLATE BINARY`, and `COLLATE *_ci` becomes `COLLATE NOCASE`. NOCASE only treats ASCII letters as equal, and existing tables do not change until they are created again

**PostgreSQL:**
- `AUTO_INCREMENT` → `GENERATED BY DEFAULT AS IDENTITY`
- The format string of `DATE_FORMAT()` is converted with a MySQL → PostgreSQL map (`%Y→YYYY`, `%m→MM` and so on)
- Unquoted identifiers that contain upper case letters get double quotes. PostgreSQL folds unquoted identifiers to lower case, so WordPress's `WHERE ID = ?` would not match the `"ID"` column otherwise
- `DEFAULT '0000-00-00 00:00:00'` in DDL becomes `'0001-01-01 00:00:00'` (it is not valid for a PostgreSQL TIMESTAMP)
- An inline `KEY name (col)` is split into a `CREATE INDEX` statement automatically
- `LIKE` → `::text ILIKE` (case-insensitive)
- `=`, sorting and unique keys are case-sensitive. For other differences, see [Query Translation Architecture](./query-translation.md)
- `TRUNCATE TABLE` is native
- CREATE TABLE is built directly from the AST. The parameters of `VARCHAR(N)` and `DECIMAL(N,M)` are kept
- `SHOW TABLES` lists `current_schema()`, that is, the first schema of the `search_path`, not `public` (so after switching to a tenant schema in a multi-tenant environment, you see that schema). Those that name a table, such as `SHOW COLUMNS`, look for it in the whole `search_path`, as a query does

**PostgreSQL — schema / search_path:**

`PostgreSQLDriver` has an option to send `SET search_path TO ...` right after connecting. Use it to separate schemas per tenant or per blog.

| How to set it | Example |
|---------|-----|
| DSN `search_path` (ordered list) | `pgsql://.../mydb?search_path=tenant_42,public` |
| DSN `schema` (alias for a single schema) | `pgsql://.../mydb?schema=tenant_42` |
| Constructor argument | `new PostgreSQLDriver(..., searchPath: ['tenant_42', 'public'])` |

- Each schema name is put in double quotes (upper case letters, reserved words and non-ASCII characters work)
- A schema name that contains NUL / newline / CR throws a `ConnectionException` at once (it prevents truncation as a C string in libpq)
- With `searchPath = null` (not set), the server's default `"$user", public` applies
- It is applied again on reconnection after a gone-away, so a transparent reconnection after `wait_timeout` does not lose the search_path
- Aurora DSQL extends `PostgreSQLDriver`, so the same DSN options work there. They are applied again on every reconnection
- **Not supported on the Aurora PostgreSQL Data API**: it is stateless HTTP with no connection scope, so `SET search_path` does not carry over to the next request. The workaround is to send `SET LOCAL search_path TO ...` straight to the driver inside a transaction ([example](./postgresql-data-api-database.md#notes-on-search_path))

**Aurora DSQL:**
- A PostgreSQL-compatible engine. Schema statements get a translation of their own for DSQL ([list](./query-translation.md)), and everything else uses PostgreSQLQueryTranslator
- **IAM token authentication:** generated automatically with the SigV4 presigning of `async-aws/core`. The user `admin` gets the `DbConnectAdmin` action, all others `DbConnect`
- **Token lifetime:** 900 seconds (15 minutes) by default. It is only checked on connecting. The driver reconnects after 55 minutes, before DSQL ends the session at 60 minutes (for long-running processes such as WP-CLI)
- **SSL verify-full:** required. `AuroraDSQLDriver` enforces it in the connection string and verifies with the root certificates of the OS (libpq 16+)
- **OCC retry:** optimistic concurrency control. On SQLSTATE `40001` / `OC000` / `OC001`, exponential backoff + decorrelated jitter (starts at 100 ms, doubles, 5 s at most; the jitter is `random_int(waitMs/2, waitMs)`). Set it with `occMaxRetries` (default 3)
- **search_path / schema:** inherited from `PostgreSQLDriver`. With `?search_path=tenant_42,public` or `?schema=myschema` in the DSN, it is applied again automatically on reconnection
- **DSN parameters:** `dsql://admin@cluster.dsql.us-east-1.on.aws/postgres?occMaxRetries=5&tokenDurationSecs=600&region=us-east-1&search_path=tenant_42,public`

### Bridge packages

Engine-specific implementations are separate Bridge packages. Install only the ones you need.

| Package | Description | Requires |
|----------|------|------|
| `wppack/sqlite-database` | SQLite driver | ext-pdo_sqlite |
| `wppack/postgresql-database` | PostgreSQL driver | ext-pgsql |
| `wppack/mysql-data-api-database` | Aurora MySQL Data API driver | async-aws/rds-data-service |
| `wppack/postgresql-data-api-database` | Aurora PostgreSQL Data API driver | wppack/postgresql-database, async-aws/rds-data-service |
| `wppack/aurora-dsql-database` | Aurora DSQL driver | wppack/postgresql-database, ext-pgsql (async-aws/core too, to generate IAM tokens automatically) |

### The db.php drop-in

Symlink or copy the package's `drop-in/db.php` to `wp-content/db.php` to replace WordPress's database layer completely with `WPPackWpdb`. Real prepared statements are then used on every engine, MySQL/MariaDB included.

The drop-in looks for the Composer autoloader in `vendor/autoload.php` below `ABSPATH`, then its parent, then the parent of that. If there is none, or if no driver can be created from the DSN, it raises an `E_USER_WARNING` and leaves the work to WordPress's standard `$wpdb`.

When the database cannot be reached, WordPress shows its own error page (`wp-content/db-error.php` if you have one). The reason is written to the PHP error log.

**Defining `DATABASE_DSN` is all it takes to run WordPress on any supported database engine.** The `DB_*` constants such as `DB_HOST` / `DB_USER` / `DB_PASSWORD` / `DB_NAME` are not needed.

```php
// wp-config.php — WordPress runs with DATABASE_DSN alone
define('DATABASE_DSN', 'mysql://user:pass@host:3306/mydb?charset=utf8mb4&collate=utf8mb4_general_ci');
```

#### Supported engines and example DSNs

| Engine | Example DSN | Required package |
|---------|--------|---------------|
| MySQL / MariaDB | `mysql://user:pass@host:3306/mydb` | (core) |
| SQLite | `sqlite:///path/to/database.db` | wppack/sqlite-database |
| SQLite (in memory) | `sqlite:///:memory:` | wppack/sqlite-database |
| PostgreSQL | `pgsql://user:pass@host:5432/mydb` | wppack/postgresql-database |
| Aurora DSQL | `dsql://admin@cluster-endpoint/postgres` | wppack/aurora-dsql-database |
| Aurora MySQL Data API | `mysql+dataapi://cluster-arn/mydb?secret_arn=...&region=...` | wppack/mysql-data-api-database |
| Aurora PostgreSQL Data API | `pgsql+dataapi://cluster-arn/mydb?secret_arn=...&region=...` | wppack/postgresql-data-api-database |

#### Building the DSN from the DB_* constants (fallback)

When `DATABASE_DSN` is not defined, a MySQL DSN is built from the standard WordPress constants `DB_HOST` / `DB_USER` / `DB_PASSWORD` / `DB_NAME` (ports, sockets and IPv6 addresses in `DB_HOST` are supported). An existing `wp-config.php` therefore works as it is.

#### Setting charset / collate

The charset and collation are resolved in this order:

1. **DSN parameters** (highest priority): `?charset=utf8mb4&collate=utf8mb4_general_ci`
2. **The DB_CHARSET / DB_COLLATE constants** (fallback)
3. **Defaults**: charset=`utf8mb4`, collate=`''` (empty string)

When collate is an empty string, WordPress's `get_charset_collate()` outputs no COLLATE clause.

```php
// Set charset/collate in the DSN (recommended)
define('DATABASE_DSN', 'mysql://user:pass@host:3306/mydb?charset=utf8mb4&collate=utf8mb4_general_ci');

// Or with the DB_* constants (fallback)
define('DB_CHARSET', 'utf8mb4');
define('DB_COLLATE', 'utf8mb4_general_ci');
```

These are the values of `$wpdb->charset` / `$wpdb->collate` (the character set and collation added to `CREATE TABLE`). The character set of the connection is as in the table below; a MySQL connection from `DATABASE_DSN` does not look at `DB_CHARSET`.

> **Note for sites in Japanese:** `utf8mb4_unicode_ci` / `utf8mb4_unicode_520_ci` treat voiced and semi-voiced kana as equal to the plain ones ("papa" equals "haha" when written in hiragana). `utf8mb4_general_ci` is recommended for Japanese.

Each driver sets the character set through its connection API (it does not rely on the SQL statement `SET NAMES`).

| Engine | Method | Value |
|---------|------|--------|
| MySQL | `mysqli::set_charset()` | DSN `?charset=` → `utf8mb4`. When the DSN is built from the `DB_*` constants: `DB_CHARSET` → `utf8mb4` |
| PostgreSQL | `client_encoding` of `pg_connect()` | `UTF8` (fixed) |
| SQLite | UTF-8 internally | Nothing to set |
| RDS Data API | Settings of the Aurora instance | Controlled on the server |

WordPress's `$wpdb->set_charset()` is a no-op. The driver has already set the character set on connecting, so it does not have to be set again in SQL.

#### Reader/writer split

```php
define('DATABASE_DSN', 'mysql://user:pass@primary:3306/mydb');
define('DATABASE_READER_DSN', 'mysql://user:pass@replica:3306/mydb');
```

With a reader DSN, SELECT/SHOW/DESCRIBE/EXPLAIN run on the reader driver, and INSERT/UPDATE/DELETE/CREATE and so on run on the writer driver. For a SELECT after a write, see [Reader/writer separation](#readerwriter-separation).

#### Opting out

With `wpdb://default` the db.php drop-in does nothing, and WordPress's standard `$wpdb` (a direct mysqli connection) is used as it is. WPPack's driver abstraction and query translation do not apply. `define('DATABASE_DRIVER_ENABLED', false)` does the same.

## Running in production

### Observability

#### PSR-3 logger

Inject a `LoggerInterface` into `WPPackWpdb` to log successful, failed and slow queries.

```php
use WPPack\Component\Database\WPPackWpdb;

$wpdb = new WPPackWpdb(
    writer: $driver,
    translator: $driver->getQueryTranslator(),
    dbname: 'mydb',
    logger: $psrLogger,
);
```

Pass a logger to the `$wpdb` that the db.php drop-in created with `$wpdb->setLogger($psrLogger)`.

| Level | Logged when | Default context |
|--------|----------|--------------------|
| `debug` | Any query succeeds | `sql`, `params` (type summary), `time_ms`, `driver` |
| `warning` | A query reaches the slow query threshold | That of `debug` + `slow_threshold_ms` |
| `warning` | A `BEGIN` inside a transaction | `sql`, `previous_depth` |
| `error` | A query or its translation fails | `sql`, `params` (type summary), `error` |

`SqliteQueryTranslator` and `PostgreSQLQueryTranslator` also take a `logger` in their constructors, and log parser warnings and unknown statements as `warning`.

**PII protection**: `params` holds a **summary of type and length**, in the form `['#0' => 'string(21)', '#1' => 'int']`, so bound values (password hashes, session tokens, email addresses) do not leak. `sql` still shows the values that do not become `?` (numbers, and strings in function arguments).

The environment variable `WPPACK_DB_LOG_VALUES=1` adds the raw values and the interpolated SQL as `raw_params` / `interpolated_sql` (for local debugging; do not set it in production).

#### PSR-14 event dispatcher

PSR-14 events are dispatched for APM integration (OpenTelemetry spans, X-Ray subsegments, New Relic segments). The dispatcher can only be passed to the constructor, so it is not available with the `$wpdb` that the db.php drop-in creates. `DatabaseQueryFailedEvent` fires when a query or its translation fails, and has `errorMessage` in place of `elapsedMs` and `rowCount`.

```php
use Psr\EventDispatcher\EventDispatcherInterface;
use WPPack\Component\Database\Event\DatabaseQueryCompletedEvent;
use WPPack\Component\Database\Event\DatabaseQueryFailedEvent;

$wpdb = new WPPackWpdb(
    writer: $driver,
    translator: $driver->getQueryTranslator(),
    dbname: 'mydb',
    eventDispatcher: $dispatcher,
);

// Example listener (creates an OpenTelemetry span)
$listener = function (DatabaseQueryCompletedEvent $e) use ($tracer): void {
    $span = $tracer->spanBuilder('db.query')
        ->setAttribute('db.statement', $e->sql)
        ->setAttribute('db.role', $e->driverName) // 'writer' or 'reader'
        ->startSpan();
    $span->setAttribute('db.rows_returned', $e->rowCount);
    $span->end(); // The span duration stands in for elapsedMs
};
```

The payload follows the same policy (`paramsSummary`).

#### Detecting slow queries

Set the environment variable `WPPACK_DB_SLOW_QUERY_MS` to a positive number, and queries that take at least that long (in ms) are logged at the **warning** level. APM tools pick that level up by default, so it can go straight into a production log pipeline.

```bash
WPPACK_DB_SLOW_QUERY_MS=500   # Raise queries of 500 ms or more to warning
```

Unset, 0 or a non-number keeps the default behavior (every query at `debug`).

#### The limit of SAVEQUERIES

With `define('SAVEQUERIES', true)`, the environment variable `WPPACK_DB_QUERIES_MAX` sets how many entries `$wpdb->queries[]` keeps (default 10000, `0` for no limit). It prevents long-running processes such as WP-CLI from running out of memory.

### Connection resilience

#### Detecting MySQL's `server has gone away`

`MySQLDriver` detects the mysqli errnos `2006` (server has gone away) and `2013` (lost connection during query), drops the connection handle and sets `$this->connection` back to `null`. `ensureConnected()` reconnects automatically on the next query, so a WP-CLI worker recovers even after `wait_timeout`. To avoid applying part of a write twice, it does not retry by itself (the error is returned in `last_error`); the caller has to decide.

#### Detecting PostgreSQL's gone-away

`PostgreSQLDriver` works the same way. It detects fatal disconnect errors such as `server closed the connection`, `terminating connection due to administrator command` and `SSL SYSCALL error`, as well as `pg_connection_status !== CONNECTION_OK`, and drops the handle. It also reconnects transparently after an Aurora DSQL/RDS failover or `pg_terminate_backend()`.

#### Persistent connections

Where the TCP handshake dominates the cost, as in WP-CLI or queue workers, opt in to persistent connections with the `persistent: true` constructor argument of both drivers. The DSN has no option for it.

```php
use WPPack\Component\Database\Bridge\PostgreSQL\PostgreSQLDriver;
use WPPack\Component\Database\Driver\MySQLDriver;

// Converted to 'p:localhost' automatically
new MySQLDriver(host: 'localhost', username: 'user', password: 'pass', database: 'mydb', persistent: true);

// Uses pg_pconnect
new PostgreSQLDriver(host: 'localhost', username: 'user', password: 'pass', database: 'mydb', persistent: true);
```

The default is `false` (one connection per request, as in the standard wpdb). `MySQLDriver` sets `sql_mode` on every connect, so a handle taken from the pool has the same setting.

### Reader/writer separation

Name a reader replica in `DATABASE_READER_DSN`, and SELECT/SHOW/DESCRIBE/EXPLAIN/PRAGMA are routed to the reader driver and writes to the writer.

**Read your own writes**: once INSERT/UPDATE/DELETE/DDL/BEGIN/SAVEPOINT has run in a request, later SELECTs stay on the writer too. This sticky state lasts until the end of the request, so that a read right after a write does not return old data because of replication lag.

Writes and `beginTransaction()` of `DatabaseManager` count as well. Queries that you run on `getConnection()` or on a driver directly go to the writer but do not make it sticky; a read with `$wpdb` right after them may reach the reader. In that case, call `$wpdb->stickToWriter()`.

To separate units of work in a long-running WP-CLI worker, call `$wpdb->resetReaderStickiness()` explicitly.

### Tracking transaction depth

The transaction depth is tracked internally: 1 after `BEGIN` / `START TRANSACTION`, +1 for each open `SAVEPOINT`, 0 after `COMMIT` / `ROLLBACK`. Another `BEGIN` while the depth is above 0 makes MySQL silently commit the outer transaction, so a warning is logged. `$wpdb->getTransactionDepth()` returns the current depth. Only statements that go through `$wpdb->query()` are counted.

### Constants and environment variables

Constants to `define()` in `wp-config.php` (read by the db.php drop-in, which does not read environment variables):

| Constant | Default | Use |
|------|--------|------|
| `DATABASE_DSN` | - | DSN of the writer driver. Built from the `DB_*` constants when omitted |
| `DATABASE_READER_DSN` | - | DSN of the reader driver. Writer only when omitted |
| `DATABASE_DRIVER_ENABLED` | `true` | `false` disables the drop-in |

Environment variables:

| Variable | Default | Use |
|------|--------|------|
| `WPPACK_DB_LOG_VALUES` | `0` | `1`/`true` sends raw parameters + interpolated SQL to the logger (**development only**) |
| `WPPACK_DB_SLOW_QUERY_MS` | - | Raises queries that take at least this many ms to warning |
| `WPPACK_DB_QUERIES_MAX` | `10000` | How many entries `$wpdb->queries[]` keeps under SAVEQUERIES. `0` for no limit |
| `WPPACK_TEST_DB_PORT` | `3307` | Port of the MySQL for tests (`3306` in CI) |
| `WPPACK_TEST_DB_HOST` | `127.0.0.1:` + the port above | `host:port` of the MySQL for tests. Takes precedence over `WPPACK_TEST_DB_PORT`. `bin/test-services env` prints the IP of the container |

### Operating Aurora DSQL

- **IAM token:** generated with the SigV4 presigning of `async-aws/core` when the driver is created, and again on connecting when it has less than 2 minutes left. It is only checked on connecting.
- **Reconnection:** DSQL ends sessions after 60 minutes, so after 55 minutes the driver reconnects outside transactions. It does not disconnect during a transaction.
- **Transaction limits:** one transaction can change 3,000 rows and 10 MiB in total, and last 5 minutes. Split large updates and deletes.
- **Other limits:** for the limits on tables (1,000), the size of values and rows, indexes and so on, and for the differences from MySQL, see [Limitations of Aurora DSQL](./aurora-dsql-database.md#limitations).
- **OCC retry:** detects SQLSTATE `40001` / `OC000` / `OC001` and retries with exponential backoff + decorrelated jitter (`random_int(waitMs/2, waitMs)`). `waitMs` starts at 100 ms, doubles, and stops at 5 s. `occMaxRetries` (a DSN parameter, default 3) sets the total number of retries.

### Constraints of the RDS Data API

- **Response size:** the Data API has a fixed limit of ~1 MB per API call. There is no paging API, so bound large SELECTs beforehand with SQL `LIMIT` / keyset pagination.
- **Error classification:** exceptions from AWS (Throttling / Timeout / ExpiredToken / InvalidSignature and so on) are thrown as `DriverThrottledException` / `DriverTimeoutException` / `CredentialsExpiredException` (through a `Connection`, in `QueryException::getPrevious()`). The caller can tell apart what is safe to retry, what needs new credentials and what is fatal.
- **`lastInsertId()`:** outside a transaction, every Data API call runs in a session of its own. MySQLDataApiDriver returns the `generatedFields` in the response to the INSERT. The response of Aurora PostgreSQL has none, so the driver returns the value of the `RETURNING` clause that the translator adds to the `INSERT`. For an `INSERT` that did not go through the translator it is 0.

### Translator cache

`CachedQueryTranslator` memoizes any translator with an LRU cache. It cuts the cost of parsing with `phpmyadmin/sql-parser` where the same SQL runs many times, as on high-traffic sites or in WP-CLI workers.

```php
use WPPack\Component\Database\Translator\CachedQueryTranslator;
use WPPack\Component\Database\Bridge\PostgreSQL\Translator\PostgreSQLQueryTranslator;
use WPPack\Component\Database\Connection;

$translator = new CachedQueryTranslator(
    new PostgreSQLQueryTranslator($driver),
    capacity: 256,
);
$connection = new Connection($driver, translator: $translator);
```

Thrown exceptions are cached as well, so the parser does not run again and again for the same parse failure. DDL (`CREATE` / `ALTER` / `DROP` / `RENAME` / `TRUNCATE`) is not cached and empties the cache each time it passes through. When another process has changed the schema, call `$translator->clear()`. The drivers and the db.php drop-in do not use it by themselves; pass it as the `translator` of a `Connection` or `WPPackWpdb`.

## Dependencies

### Required
- `wppack/dsn` — DSN parser
- `psr/log` — logger interface
- `psr/event-dispatcher` — interface of the event dispatcher
- WordPress 7.2+

### Recommended
- **Hook component** — attribute-based hook registration
