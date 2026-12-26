# DatabaseExport

English | [日本語](../../ja/components/database-export/README.md)

Exports a WordPress database as SQL, JSON or CSV. It reads from MySQL, MariaDB, SQLite, PostgreSQL and Aurora DSQL. Whatever database it reads from, the SQL is in MySQL format and can be used in the `.wpress` archives of All-in-One WP Migration.

```mermaid
flowchart LR
    mysql[("MySQL / MariaDB")] --> exporter["DatabaseExporter"]
    sqlite[("SQLite")] --> exporter
    pgsql[("PostgreSQL / Aurora DSQL")] --> exporter
    exporter --> sql["SQL (MySQL format)"]
    exporter --> json["JSON"]
    exporter --> csv["CSV"]
```

## Where to start

| Goal | Page |
|---|---|
| Export the database as SQL | [Export as SQL](#export-as-sql) on this page |
| Read from SQLite, PostgreSQL or Aurora DSQL | [Choose the SchemaReader for the database](#choose-the-schemareader-for-the-database) on this page |
| Export as JSON or CSV | [Choose the output format](#choose-the-output-format) on this page |
| Limit the tables or sites | [Limit what is exported](#limit-what-is-exported) on this page |
| Check which data is left out or reset | [Data left out or reset](#data-left-out-or-reset) on this page |
| Look up settings, type conversions and classes | [Reference](reference.md) |
| Create a `.wpress` archive | [Wpress](../wpress/README.md) |

## Installation

```bash
composer require wppack/database-export
```

To read from SQLite, PostgreSQL or Aurora DSQL, one of these packages is needed as well.

| Database | Package |
|---|---|
| SQLite | `wppack/sqlite-database` |
| PostgreSQL, Aurora DSQL | `wppack/postgresql-database` |

## Export as SQL

```php
use WPPack\Component\Database\DatabaseManager;
use WPPack\Component\Database\SchemaReader\MySQLSchemaReader;
use WPPack\Component\DatabaseExport\DatabaseExporter;
use WPPack\Component\DatabaseExport\ExportConfiguration;
use WPPack\Component\DatabaseExport\RowTransformer\WpOptionsTransformer;
use WPPack\Component\DatabaseExport\RowTransformer\WpUserMetaTransformer;
use WPPack\Component\DatabaseExport\TableFilter\PrefixTableFilter;
use WPPack\Component\DatabaseExport\Writer\WpressSqlWriter;

$db = new DatabaseManager();
$config = new ExportConfiguration(dbPrefix: $db->basePrefix());

$exporter = new DatabaseExporter(
    db: $db,
    schemaReader: new MySQLSchemaReader(),
    writer: new WpressSqlWriter(),
    tableFilter: new PrefixTableFilter($config),
    rowTransformers: [
        new WpOptionsTransformer($config),
        new WpUserMetaTransformer($config),
    ],
);

$outputStream = fopen('/path/to/database.sql', 'wb');
$exporter->export($outputStream, $config);
fclose($outputStream);
```

To get a string instead, use `exportToString()`.

```php
$sql = $exporter->exportToString($config);
```

If there is no table to export, a `WPPack\Component\DatabaseExport\Exception\ExportException` is thrown.

The prefix of the table names is replaced with the placeholder `WPPACK_PREFIX_` in the output. For import with All-in-One WP Migration, set `SERVMASK_PREFIX_`.

```php
$config = new ExportConfiguration(
    dbPrefix: $db->basePrefix(),
    tablePrefix: 'SERVMASK_PREFIX_',
);
```

## Choose the SchemaReader for the database

Pass the class for the database you read from as `schemaReader` of `DatabaseExporter`. The rest of the example above stays the same, with the `db.php` drop-in as well.

| Database | Class | Namespace |
|---|---|---|
| MySQL, MariaDB | `MySQLSchemaReader` | `WPPack\Component\Database\SchemaReader` |
| MariaDB (treats the `VECTOR` type as binary) | `MariadbSchemaReader` | `WPPack\Component\Database\SchemaReader` |
| SQLite | `SqliteSchemaReader` | `WPPack\Component\Database\Bridge\Sqlite\SchemaReader` |
| PostgreSQL, Aurora DSQL | `PostgreSQLSchemaReader` | `WPPack\Component\Database\Bridge\PostgreSQL\SchemaReader` |

## Choose the output format

Pass one of these as `writer` of `DatabaseExporter`. The namespace is `WPPack\Component\DatabaseExport\Writer`. All of them work with every database.

| Class | Format | Binary data |
|---|---|---|
| `WpressSqlWriter` | MySQL SQL | `0x...` hex literals |
| `JsonWriter` | JSON | Base64 |
| `CsvWriter` | CSV (RFC 4180) | Base64 |

For examples of the output, see the [reference](reference.md#output-formats).

## Limit what is exported

`PrefixTableFilter` selects the tables from the settings of `ExportConfiguration`.

```php
$config = new ExportConfiguration(
    dbPrefix: $db->basePrefix(),
    excludeTables: ['actionscheduler_logs'], // Names without the prefix
    blogIds: [2],
);
```

On a multisite, `blogIds` selects the sites.

| `blogIds` | Exported |
|---|---|
| `[]` (default) | The whole network |
| `[1]` | The main site only |
| `[2]` | Subsite 2 only |

Tables shared by the network, such as `users`, `usermeta` and `site`, are exported whatever `blogIds` is.

## Data left out or reset

With `WpOptionsTransformer` and `WpUserMetaTransformer`, rows are converted as follows by default. Without them, rows are written as they are.

| Data | Behavior |
|---|---|
| Transients (`_transient_*`, `_site_transient_*`) | Left out |
| WooCommerce sessions (`_wc_session_*`) | Left out |
| Session tokens of logins (`session_tokens`) | Left out |
| Active plugins (`active_plugins`) | Reset to an empty array (`a:0:{}`) |
| Theme (`template`, `stylesheet`) | Reset to an empty string |

You can change this with [ExportConfiguration](reference.md#exportconfiguration).
